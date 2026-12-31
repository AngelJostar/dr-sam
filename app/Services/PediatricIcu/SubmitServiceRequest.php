<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\PediatricNutritionDraft;
use App\Models\ProviderRequest;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubmitServiceRequest
{
    public function __construct(private PediatricWorkspace $workspace, private PlatformAuditService $audit) {}

    public function submit(Request $request, MedicalUnit $unit, string $service): ProviderRequest|PediatricNutritionDraft
    {
        abort_unless($service !== 'npt' && isset(OrderBoard::SERVICES[$service]), 404);
        $mobile = $request->attributes->get('mobile_icu_capture');
        $saveDraft = ! $mobile && $request->boolean('save_draft');
        $data = $request->validate([
            'patient_id' => 'required|integer',
            'reason' => [$saveDraft ? 'nullable' : 'required', 'string', 'max:1000'],
            'delivery_at' => $saveDraft ? 'nullable|date_format:Y-m-d\TH:i' : 'required|date_format:Y-m-d\TH:i|after:now',
            'save_draft' => $mobile ? 'prohibited' : 'sometimes|accepted',
            'draft' => $mobile ? 'prohibited' : 'nullable|integer',
            'version' => 'required_with:draft|integer|min:1',
        ], [
            'reason.required' => 'Describe el motivo de la solicitud.',
            'delivery_at.after' => 'Selecciona una fecha y hora posteriores a la actual.',
        ]);

        return DB::transaction(function () use ($request, $unit, $service, $saveDraft, $data, $mobile) {
            if ($mobile) {
                $currentUnit = MedicalUnit::query()->where('status', 'active')->lockForUpdate()->findOrFail($unit->id);
                if ($existing = MobileIcuCapture::existing($currentUnit, $mobile)) {
                    return $existing;
                }
            }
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
                ] + ($mobile ?? []),
            ]);
            $order->statusEvents()->create([
                'actor' => $request->user()->name, 'status' => 'requested', 'occurred_at' => now(),
                'metadata' => ['source' => 'pediatric_icu', 'service' => $service],
            ]);
            $draft?->update(['submitted_at' => now()]);
            $this->audit->record($request, 'pediatric_icu.order.created', $order, 'pediatric_icu', $audit);

            return $order;
        });
    }
}
