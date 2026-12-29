<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Services\Platform\AgentConfiguration;
use App\Services\Platform\PlatformAuditService;
use App\Support\InstitutionAgentCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AgentCenterController extends Controller
{
    public function run(Request $request, string $agent): JsonResponse
    {
        $institution = InstitutionAgentCenter::resolve($request);
        $reports = config('institution_agents.reports');
        abort_unless(isset($reports[$agent]), 404);

        $handler = app($reports[$agent]['handler']);
        $report = $handler->{$agent}($institution);

        return response()->json([
            'agent' => $agent,
            'ran_at' => now()->toISOString(),
            ...$report,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PlatformAuditService $audit): JsonResponse
    {
        return $this->save($request, $audit);
    }

    public function update(Request $request, PlatformAuditService $audit, string $agent): JsonResponse
    {
        return $this->save($request, $audit, $agent);
    }

    public function status(Request $request, AgentConfiguration $configuration, string $agent): JsonResponse
    {
        $institution = InstitutionAgentCenter::resolve($request);

        return response()->json(['agent' => $configuration->updateStatus($request, $institution, $agent)]);
    }

    private function save(Request $request, PlatformAuditService $audit, ?string $id = null): JsonResponse
    {
        $institution = InstitutionAgentCenter::resolve($request);
        abort_unless($institution, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'objective' => ['required', 'string', 'max:500'],
            'instructions' => ['required', 'string', 'max:10000'],
            'sources' => ['required', 'array', 'min:1', 'max:24'],
            'sources.*' => ['required', 'string', 'distinct', Rule::in(array_keys(config('institution_agents.sources')))],
            'response_format' => ['required', 'string', 'max:200'],
            'report_columns' => ['required', 'string', 'max:500'],
            'version' => [$id ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);

        $saved = DB::transaction(function () use ($request, $audit, $institution, $id, $data): array {
            $locked = Institution::query()->lockForUpdate()->findOrFail($institution->id);
            $agents = InstitutionAgentCenter::agents($locked);
            $previous = $id ? $agents->firstWhere('id', $id) : null;
            abort_if($id && !$previous, 404);
            abort_if($previous && $previous['version'] !== (int) $data['version'], 409, 'Las instrucciones cambiaron en otra sesión. Cierra el formulario y actualiza la página antes de guardar.');
            abort_if(!$previous && $agents->count() >= 100, 422, 'La institución puede configurar hasta 100 agentes.');
            $saved = array_merge($data, [
                'id' => $id ?? (string) Str::uuid(), 'status' => $previous['status'] ?? 'inactive',
                'version' => ($previous['version'] ?? 0) + 1,
                'updated_at' => now()->toISOString(), 'updated_by' => $request->user()->id,
            ]);
            $metadata = $locked->metadata ?? [];
            $metadata['agent_center'][$saved['id']] = $saved;
            $locked->update(['metadata' => $metadata]);
            $audit->record($request, $previous ? 'institution.agent.updated' : 'institution.agent.created', $locked, 'institution', [
                'agent_id' => $saved['id'], 'version' => $saved['version'],
            ]);
            return $saved;
        });

        return response()->json(['message' => 'Guardado correctamente', 'agent' => $saved], $id ? 200 : 201);
    }
}
