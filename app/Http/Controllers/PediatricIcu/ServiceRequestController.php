<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\PediatricNutritionDraft;
use App\Models\ProviderRequest;
use App\Services\PediatricIcu\OrderBoard;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServiceRequestController extends Controller
{
    public function __construct(private PediatricWorkspace $workspace, private PlatformAuditService $audit) {}

    private function context(Request $request, bool $write = false): array
    {
        $context = $this->workspace->context($request, $write);
        $unit = $context['unit'];
        $service = $request->query('service');
        abort_unless($unit && $request->query('unit') === (string) $unit->id, 403);
        abort_unless(is_string($service) && $service !== 'npt' && isset(OrderBoard::SERVICES[$service]), 404);

        return $context + ['section' => 'dashboard', 'service' => $service];
    }

    public function create(Request $request): View
    {
        $context = $this->context($request, true);
        $unit = $context['unit'];
        $request->validate(['draft' => 'nullable|integer', 'local_draft' => 'nullable|boolean', 'patient' => 'nullable|integer']);
        $draft = $request->filled('draft') ? PediatricNutritionDraft::pendingFor($unit, $request->user())
            ->where('mode', $context['service'])->findOrFail($request->integer('draft')) : null;
        $patients = $this->workspace->patients($unit)->when($draft, fn ($query) => $query->whereKey($draft->patient_id))
            ->orderBy('full_name')->get(['id', 'full_name', 'birth_date', 'platform_number']);

        return view('pediatric-icu.service-create', $context + compact('draft', 'patients'));
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request, true);
        $unit = $context['unit'];
        $service = $context['service'];
        $saveDraft = $request->boolean('save_draft');
        $data = $request->validate([
            'patient_id' => 'required|integer',
            'reason' => [$saveDraft ? 'nullable' : 'required', 'string', 'max:1000'],
            'delivery_at' => $saveDraft ? 'nullable|date_format:Y-m-d\TH:i' : 'required|date_format:Y-m-d\TH:i|after:now',
            'save_draft' => 'sometimes|accepted',
            'draft' => 'nullable|integer',
            'version' => 'required_with:draft|integer|min:1',
        ], [
            'reason.required' => 'Describe el motivo de la solicitud.',
            'delivery_at.after' => 'Selecciona una fecha y hora posteriores a la actual.',
        ]);

        $record = DB::transaction(function () use ($request, $unit, $service, $saveDraft, $data) {
            $patient = $this->workspace->patients($unit)->findOrFail($data['patient_id']);
            $scope = ['medical_unit_id' => $unit->id, 'patient_id' => $patient->id];
            $audit = ['medical_unit_id' => $unit->id, 'service' => $service];
            $draft = isset($data['draft']) ? PediatricNutritionDraft::pendingFor($unit, $request->user())
                ->where('mode', $service)->where('patient_id', $patient->id)->lockForUpdate()->findOrFail($data['draft']) : null;
            if ($draft && (int) $draft->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['draft' => 'El borrador cambió. Vuelve a abrirlo antes de continuar.']);
            }
            if ($saveDraft) {
                $draft ??= new PediatricNutritionDraft($scope + ['user_id' => $request->user()->id, 'mode' => $service]);
                $draft->payload = ['reason' => $data['reason'] ?? null, 'delivery_at' => $data['delivery_at'] ?? null];
                $draft->version = (int) $draft->version + 1;
                $draft->save();
                $this->audit->record($request, 'pediatric_icu.draft.saved', $draft, 'pediatric_icu', $audit);

                return $draft;
            }

            $order = ProviderRequest::create($scope + [
                'external_id' => Str::upper($service).'-'.Str::ulid(),
                'request_type' => $service, 'status' => 'requested',
                'requested_at' => now(), 'required_at' => $data['delivery_at'],
                'payload' => [
                    'source' => 'pediatric_icu', 'user_id' => $request->user()->id,
                    'service' => OrderBoard::SERVICES[$service], 'reason' => $data['reason'],
                ],
            ]);
            $order->statusEvents()->create([
                'actor' => $request->user()->name, 'status' => 'requested', 'occurred_at' => now(),
                'metadata' => ['source' => 'pediatric_icu', 'service' => $service],
            ]);
            $draft?->update(['submitted_at' => now()]);
            $this->audit->record($request, 'pediatric_icu.order.created', $order, 'pediatric_icu', $audit);

            return $order;
        });

        $params = ['unit' => $unit->id, 'service' => $service];
        if ($record instanceof PediatricNutritionDraft) {
            return redirect()->route('pediatric-icu.dashboard', $params)->with('success', 'Borrador privado guardado.');
        }

        return redirect()->route('pediatric-icu.service.show', $params + ['order' => $record->id])
            ->with('success', 'Solicitud registrada en el hospital. No se envió a proveedores externos.');
    }

    public function show(Request $request, int $order): View
    {
        $context = $this->context($request);
        $record = $this->workspace->orders($context['unit'], $context['service'])
            ->with('patient:id,full_name,platform_number')->findOrFail($order);

        return view('pediatric-icu.service-show', $context + ['order' => $record]);
    }
}
