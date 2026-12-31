<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\MedicalUnit;
use App\Models\MobileIcuDraft;
use App\Models\PlatformModule;
use App\Models\ProviderRequest;
use App\Services\Integrations\Cbta\MixtureIntegrationSyncService;
use App\Services\PediatricIcu\MobileIcuCapture;
use App\Services\PediatricIcu\NutritionCatalog;
use App\Services\PediatricIcu\OrderBoard;
use App\Services\PediatricIcu\PediatricIcuAccessService;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\PediatricIcu\RegisterUnitPatient;
use App\Services\PediatricIcu\SubmitNutrition;
use App\Services\PediatricIcu\SubmitServiceRequest;
use App\Support\MobileApiResponse;
use App\Support\OncologyMixtureBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PediatricIcuController extends Controller
{
    public function __construct(private PediatricWorkspace $workspace, private PediatricIcuAccessService $access) {}

    public function hospitals(Request $request): JsonResponse
    {
        $doctor = $this->doctor($request);
        $units = MobileIcuCapture::assignedUnits($doctor)->with('institution:id,name')->orderBy('name')->get();
        $readable = $this->access->units($request->user())->whereKey($units->modelKeys())->pluck('id')->all();
        $writable = $this->access->units($request->user(), true)->whereKey($units->modelKeys())->pluck('id')->all();

        return $this->respond(['hospitals' => $units->map(fn (MedicalUnit $unit) => [
            'id' => $unit->id, 'name' => $unit->name, 'institution' => $unit->institution?->name,
            'npt_linked' => (bool) ($unit->nptLinkId() && $unit->nptExternalCode()),
            'can_read' => in_array($unit->id, $readable, true),
            'can_request' => in_array($unit->id, $writable, true),
        ])->values(), 'services' => OrderBoard::SERVICES]);
    }

    public function patients(Request $request, int $unit, string $service): JsonResponse
    {
        $doctor = $this->doctor($request);
        $hospital = $this->hospital($request, $doctor, $unit, write: true);
        $this->service($service);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1']);
        $patients = $service === 'npt' ? $this->workspace->nutritionPatients($hospital) : $this->workspace->patients($hospital);
        $rows = $patients->when($data['q'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $match) => $match
            ->where('full_name', 'like', '%'.$term.'%')->orWhere('platform_number', 'like', '%'.$term.'%')))
            ->orderBy('full_name')->orderBy('id')->simplePaginate(25, ['id', 'full_name', 'platform_number', 'birth_date', 'sex']);

        return $this->respond(['patients' => $rows->getCollection()->map(fn ($patient) => [
            'id' => $patient->id, 'full_name' => $patient->full_name, 'platform_number' => $patient->platform_number,
            'birth_date' => $patient->birth_date?->toDateString(), 'sex' => $patient->sex,
        ])->values(), 'next_page' => $rows->hasMorePages() ? $rows->currentPage() + 1 : null]);
    }

    public function storePatient(Request $request, int $unit, string $service, RegisterUnitPatient $registration): JsonResponse
    {
        $doctor = $this->doctor($request);
        $hospital = $this->hospital($request, $doctor, $unit, write: true);
        $this->service($service);
        $patient = $registration->register($request, $hospital, reuse: true);

        return $this->respond(['patient' => [
            'id' => $patient->id, 'full_name' => $patient->full_name, 'platform_number' => $patient->platform_number,
            'birth_date' => $patient->birth_date?->toDateString(), 'sex' => $patient->sex,
        ]], $patient->wasRecentlyCreated ? 201 : 200);
    }

    public function drafts(Request $request, int $unit): JsonResponse
    {
        $hospital = $this->hospital($request, $this->doctor($request), $unit, write: true);

        return $this->respond(['drafts' => $this->ownDrafts($request, $hospital)->latest('updated_at')->latest('id')->limit(50)->get()
            ->map(fn (MobileIcuDraft $draft) => $this->presentDraft($draft))->values()]);
    }

    public function saveDraft(Request $request, int $unit, ?int $draft = null): JsonResponse
    {
        $hospital = $this->hospital($request, $this->doctor($request), $unit, write: true);
        $text = 'nullable|string|max:500';
        $data = $request->validate([
            'capture' => 'required|array:patient,fields,components,mode,step',
            'capture.patient' => 'required|array:id,first_name,last_name,birth_date,sex',
            'capture.patient.id' => 'nullable|integer',
            'capture.patient.first_name' => $text, 'capture.patient.last_name' => $text,
            'capture.patient.birth_date' => $text, 'capture.patient.sex' => $text,
            'capture.fields' => 'present|array|max:20', 'capture.fields.*' => $text,
            'capture.components' => 'present|array|max:100',
            'capture.components.*' => 'array:quantity,unit', 'capture.components.*.*' => 'nullable|string|max:32',
            'capture.mode' => 'required|in:INF,ADULT',
            'capture.step' => 'required|integer|min:0|max:6',
        ]);
        $record = $draft === null
            ? new MobileIcuDraft(['medical_unit_id' => $hospital->id, 'user_id' => $request->user()->id])
            : $this->ownDrafts($request, $hospital)->findOrFail($draft);
        $record->payload = $data['capture'];
        $record->updated_at = now();
        $record->save();

        return $this->respond(['draft' => $this->presentDraft($record)], $draft === null ? 201 : 200);
    }

    public function deleteDraft(Request $request, int $unit, int $draft): JsonResponse
    {
        $hospital = $this->hospital($request, $this->doctor($request), $unit, write: true);
        $this->ownDrafts($request, $hospital)->findOrFail($draft)->delete();

        return $this->respond(['deleted' => true]);
    }

    public function catalog(Request $request, int $unit, NutritionCatalog $catalog): JsonResponse
    {
        $doctor = $this->doctor($request);
        $hospital = $this->hospital($request, $doctor, $unit, write: true);
        $this->requireLink($hospital);
        $catalog = $catalog->forUnit($hospital);
        if (! $catalog['items']) {
            return MobileApiResponse::error('catalog_unavailable', 'MezclasPro no devolvió un catálogo vigente para este hospital.', 503);
        }

        return $this->respond([
            'hospital' => ['id' => $hospital->id, 'name' => $hospital->name],
            'doctor' => ['name' => $doctor->full_name, 'professional_license' => $doctor->professional_license],
            'version' => $catalog['version'], 'modes' => NutritionCatalog::MODES,
            'items' => collect($catalog['items'])->map(fn (array $item, string $key) => [
                'key' => $key, 'name' => $item['name'], 'group' => $item['group'], 'capture_units' => $item['capture_units'],
            ])->values(),
        ]);
    }

    public function index(Request $request, int $unit, string $service): JsonResponse
    {
        $doctor = $this->doctor($request);
        $hospital = $this->hospital($request, $doctor, $unit);
        $this->service($service);
        $request->validate(['page' => 'nullable|integer|min:1']);
        $orders = $this->ownOrders($hospital, $doctor, $service)->with(['patient:id,full_name', 'mixtureIntegration'])
            ->latest('id')->simplePaginate(25);

        return $this->respond(['requests' => $orders->getCollection()->map(fn ($order) => $this->present($order, $hospital))->values(),
            'next_page' => $orders->hasMorePages() ? $orders->currentPage() + 1 : null]);
    }

    public function show(Request $request, int $unit, string $service, int $order): JsonResponse
    {
        $doctor = $this->doctor($request);
        $hospital = $this->hospital($request, $doctor, $unit);
        $this->service($service);
        $record = $this->ownOrders($hospital, $doctor, $service)->findOrFail($order);

        return $this->respond(['request' => $this->present($record, $hospital, detail: true)]);
    }

    public function store(Request $request, int $unit, string $service, SubmitNutrition $nutrition, SubmitServiceRequest $local): JsonResponse
    {
        $doctor = $this->doctor($request);
        $hospital = $this->hospital($request, $doctor, $unit, write: true);
        $this->service($service);
        abort_unless($request->isJson(), 415);
        $identity = MobileIcuCapture::identity($request, $doctor, $service);
        if ($existing = MobileIcuCapture::existing($hospital, $identity)) {
            return $this->respond(['request' => $this->present($existing, $hospital, detail: true)]);
        }
        $request->attributes->set('mobile_icu_capture', $identity);
        if ($service !== 'npt') {
            $record = $local->submit($request, $hospital, $service);

            return $this->respond(['request' => $this->present($record, $hospital, detail: true)], 201);
        }

        $this->requireLink($hospital);
        $request->validate(['quote' => 'prohibited', 'draft' => 'prohibited', 'save_draft' => 'prohibited', 'preview_review' => 'prohibited']);
        $request->merge(['mode' => 'order', 'doctor_name' => $doctor->full_name, 'professional_license' => $doctor->professional_license]);
        $record = $nutrition->submit($request, $hospital);
        if (is_array($record)) {
            return $this->respond(['review' => [
                'status' => $record['status'], 'completed' => $record['agent_completed'],
                'receipt' => $record['receipt'] ?? null,
                'findings' => collect($record['findings'])->filter(fn ($finding) => ($finding['severity'] ?? null) !== 'information'
                    && ($finding['category'] ?? null) !== 'compatibility_limitation')
                    ->map(fn ($finding) => ['message' => $finding['message'] ?? null, 'suggestion' => $finding['suggestion'] ?? null])->values(),
            ]]);
        }

        // Persist first, then dispatch using the same service and remote idempotency as the web.
        // The existing scheduled sync retries pending submissions if the response or dispatch is interrupted.
        $id = $record->id;
        dispatch(function () use ($id) {
            $integration = ProviderRequest::find($id)?->mixtureIntegration;
            if ($integration && ! $integration->cbta_request_id && $integration->sync_status === 'pending_dispatch') {
                app(MixtureIntegrationSyncService::class)->sync($integration);
            }
        })->afterResponse();

        return $this->respond(['request' => $this->present($record, $hospital, detail: true)], 201);
    }

    private function ownDrafts(Request $request, MedicalUnit $unit): Builder
    {
        return MobileIcuDraft::query()->where('medical_unit_id', $unit->id)->where('user_id', $request->user()->id);
    }

    private function presentDraft(MobileIcuDraft $draft): array
    {
        return ['id' => $draft->id, 'capture' => $draft->payload, 'updated_at' => $draft->updated_at?->toIso8601String()];
    }

    private function doctor(Request $request): Doctor
    {
        abort_unless(PlatformModule::where('key', 'pediatric_icu')->where('enabled', true)->exists(), 403);

        return $request->user()->doctor()->firstOrFail();
    }

    private function hospital(Request $request, Doctor $doctor, int $id, bool $write = false): MedicalUnit
    {
        $unit = MobileIcuCapture::assignedUnits($doctor)->findOrFail($id);
        $hasAccess = $this->access->units($request->user(), $write)->whereKey($id)->exists();
        if ($write && ! $hasAccess) {
            abort(403);
        }
        abort_unless($hasAccess, 403);

        return $unit;
    }

    private function service(string $service): void
    {
        abort_unless(isset(OrderBoard::SERVICES[$service]), 404);
    }

    private function requireLink(MedicalUnit $unit): void
    {
        if (! $unit->nptLinkId() || ! $unit->nptExternalCode()) {
            throw ValidationException::withMessages(['unit' => 'El hospital no tiene un vínculo NPT activo con MezclasPro.']);
        }
    }

    private function ownOrders(MedicalUnit $unit, Doctor $doctor, string $service): Builder
    {
        return $this->workspace->orders($unit, $service)->where('payload->doctor_id', $doctor->id)
            ->where('payload->channel', 'klini_mobile');
    }

    private function present(ProviderRequest $record, MedicalUnit $unit, bool $detail = false): array
    {
        $record->loadMissing(['patient:id,full_name', 'mixtureIntegration']);
        $integration = $record->mixtureIntegration;
        $data = [
            'id' => $record->id, 'folio' => $record->external_id, 'service' => $record->request_type,
            'hospital' => ['id' => $unit->id, 'name' => $unit->name], 'patient' => $record->patient?->full_name,
            'status' => $record->status, 'status_label' => data_get($record->payload, 'adjustment_hold') ? 'En ajuste' : OncologyMixtureBoard::statusLabel($record),
            'requested_at' => $record->requested_at?->toIso8601String(), 'delivery_at' => $record->required_at?->toIso8601String(),
            'integration' => $integration ? ['status_label' => OrderBoard::approval($record), 'request_id' => $integration->cbta_request_id,
                'remote_status' => $integration->remote_status] : null,
        ];
        if ($detail) {
            $data['reason'] = data_get($record->payload, 'reason');
            $data['events'] = $record->statusEvents()->latest('occurred_at')->latest('id')->limit(50)->get()->map(fn ($event) => [
                'status' => $event->status, 'occurred_at' => $event->occurred_at?->toIso8601String(),
            ])->values();
        }

        return $data;
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return MobileApiResponse::success($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
