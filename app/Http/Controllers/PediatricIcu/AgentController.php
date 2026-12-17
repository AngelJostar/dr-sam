<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\MedicalUnit;
use App\Models\PediatricAgentRun;
use App\Services\PediatricIcu\PediatricAgents;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\Platform\PlatformAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AgentController extends Controller
{
    public function __construct(
        private PediatricWorkspace $workspace,
        private PediatricAgents $agents,
        private PlatformAuditService $audit,
    ) {}

    public function index(Request $request): Response
    {
        $context = $this->workspace->context($request) + [
            'section' => 'agents',
            'canConfigure' => $request->user()->role === 'superadmin',
        ];
        $unit = $context['unit'];
        if ($unit) {
            $data = $request->validate([
                'agent' => ['nullable', 'string', Rule::in(array_keys(PediatricAgents::CHECKS))],
                'run' => ['nullable', 'integer', 'min:1'],
                'page' => ['nullable', 'integer', 'min:1'],
            ]);
            $agent = $data['agent'] ?? 'validations';
            $history = PediatricAgentRun::query()->where('medical_unit_id', $unit->id)
                ->where('agent_key', $agent)->latest('id');
            $runs = (clone $history)->with('user:id,name')->limit(10)->get([
                'id', 'user_id', 'period_start', 'period_end', 'orders_count', 'findings_count', 'created_at',
            ]);
            $selected = isset($data['run']) ? $history->findOrFail($data['run']) : $history->first();
            $results = collect($selected?->findings);
            $page = $data['page'] ?? 1;
            $findings = new LengthAwarePaginator($results->forPage($page, 20), $results->count(), 20, $page, [
                'path' => $request->url(),
                'query' => ['unit' => $unit->id, 'agent' => $agent, 'run' => $selected?->id],
            ]);
            $orders = $this->workspace->orders($unit)->whereKey($findings->pluck('order_id')->all())
                ->get(['id', 'external_id'])->keyBy('id');
            $context += compact('agent', 'runs', 'selected', 'findings', 'orders') + [
                'catalog' => $this->agents->catalog($unit),
                'options' => PediatricAgents::CHECKS,
            ];
        }

        return response()->view('pediatric-icu.agents', $context)->header('Cache-Control', 'private, no-store');
    }

    public function run(Request $request): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $data = $request->validate([
            'agent' => ['required', 'string', Rule::in(array_keys(PediatricAgents::CHECKS))],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.']);
        $run = $this->agents->analyze($unit, $data['agent'], CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']));
        $record = DB::transaction(function () use ($request, $run) {
            $record = PediatricAgentRun::create($run + ['user_id' => $request->user()->id]);
            $this->audit->record($request, 'pediatric_icu.agent.run', $record, 'pediatric_icu',
                $record->only('medical_unit_id', 'agent_key', 'orders_count', 'findings_count'));

            return $record;
        });

        return to_route('pediatric-icu.agents', ['unit' => $unit->id, 'agent' => $data['agent'], 'run' => $record->id])
            ->with('success', 'Revisión finalizada. Consulta los hallazgos del periodo.');
    }

    public function configure(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $unit = $this->workspace->context($request, true)['unit'];
        $agent = $request->validate([
            'agent' => ['required', 'string', Rule::in(array_keys(PediatricAgents::CHECKS))],
        ])['agent'];
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'checks' => ['required', 'array', 'list', 'min:1'],
            'checks.*' => ['required', 'string', 'distinct', Rule::in(array_keys(PediatricAgents::CHECKS[$agent]))],
        ], ['checks.required' => 'Selecciona al menos una regla para el agente.']);

        DB::transaction(function () use ($request, $unit, $agent, $data) {
            $locked = MedicalUnit::query()->where('status', 'active')->lockForUpdate()->findOrFail($unit->id);
            $current = $this->agents->catalog($locked)[$agent];
            if ($current['version'] !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'Las reglas cambiaron en otra sesión. Revisa la nueva configuración.']);
            }
            $metadata = $locked->metadata ?? [];
            $metadata['pediatric_icu_agents'][$agent] = ['checks' => $data['checks'], 'version' => $current['version'] + 1];
            $locked->update(['metadata' => $metadata]);
            $this->audit->record($request, 'pediatric_icu.agent.configured', $locked, 'pediatric_icu', [
                'agent_key' => $agent, 'checks' => $data['checks'], 'version' => $current['version'] + 1,
            ]);
        }, 3);

        return to_route('pediatric-icu.agents', ['unit' => $unit->id, 'agent' => $agent])
            ->with('success', 'Reglas del hospital actualizadas para las próximas revisiones.');
    }
}
