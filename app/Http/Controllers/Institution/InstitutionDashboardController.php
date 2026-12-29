<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ContractedService;
use App\Models\Institution;
use App\Models\InventoryItem;
use App\Models\MedicalUnit;
use App\Models\MedicationCatalogItem;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\Integrations\Cbta\CbtaHospitalProvisioner;
use App\Services\Platform\ActionPermissionService;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InstitutionDashboardController extends Controller
{
    public function index(Request $request, ActionPermissionService $permissions): View
    {
        $institution = $this->resolveInstitution($request);

        if ($request->input('section') === 'agents' && $request->boolean('popup')) {
            return view('institution.agents', ['institution' => $institution]);
        }

        $institution->load([
            'owner',
            'medicalUnits.contractedServices.service',
            'medicalUnits.doctors',
            'medicalUnits.operationalProfiles.area',
            'medicalUnits.procedureAreas',
            'services.service',
        ]);

        $unitIds = $institution->medicalUnits->pluck('id');

        $appointments = Appointment::query()
            ->with(['patient', 'doctor', 'medicalUnit'])
            ->whereIn('medical_unit_id', $unitIds)
            ->latest('starts_at')
            ->get();

        $providerRequests = ProviderRequest::query()
            ->with(['provider', 'patient', 'medicalUnit'])
            ->whereIn('medical_unit_id', $unitIds)
            ->latest('requested_at')
            ->get();

        $inventory = InventoryItem::query()
            ->with(['product', 'medicalUnit'])
            ->whereIn('medical_unit_id', $unitIds)
            ->latest()
            ->limit(10)
            ->get();

        return view('institution.dashboard', [
            'institution' => $institution,
            'availableInstitutions' => in_array($request->user()?->role, ['superadmin', 'admin'], true)
                ? Institution::query()->orderBy('name')->get()
                : collect([$institution]),
            'servicesCatalog' => $this->institutionServiceCatalog($institution),
            'canAssignUnitServices' => $permissions->can($request->user(), 'institution.services.manage'),
            'appointments' => $appointments,
            'providerRequests' => $providerRequests,
            'inventory' => $inventory,
            'catalogItems' => MedicationCatalogItem::query()
                ->where('institution_id', $institution->id)
                ->orderBy('cnis')
                ->get(),
            'metrics' => [
                'Unidades' => $institution->medicalUnits->count(),
                'Camas' => $institution->medicalUnits->sum('beds'),
                'Medicos' => $institution->medicalUnits->sum(fn ($unit) => $unit->doctors->count()),
                'Areas operativas' => $institution->medicalUnits->sum(fn ($unit) => $unit->operationalProfiles->count()),
                'Servicios activos' => ContractedService::query()
                    ->where('institution_id', $institution->id)
                    ->where('status', 'active')
                    ->count(),
                'Citas programadas' => Appointment::query()
                    ->whereIn('medical_unit_id', $unitIds)
                    ->where('status', 'scheduled')
                    ->count(),
                'Solicitudes abiertas' => ProviderRequest::query()
                    ->whereIn('medical_unit_id', $unitIds)
                    ->whereNotIn('status', ['delivered', 'cancelled', 'rejected'])
                    ->count(),
            ],
        ]);
    }

    public function updateUnit(Request $request, MedicalUnit $unit, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        abort_unless($unit->institution_id === $institution->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'clues' => ['nullable', 'string', 'max:120'], 'code' => ['nullable', 'string', 'max:120'],
            'status' => ['required', Rule::in(['active', 'inactive', 'maintenance', 'suspended'])], 'unit_username' => ['nullable', 'string', 'max:120'],
            'entity' => ['nullable', 'string', 'max:120'], 'municipality' => ['nullable', 'string', 'max:120'], 'care_level' => ['nullable', 'string', 'max:120'],
            'typology' => ['nullable', 'string', 'max:120'], 'type' => ['nullable', 'string', 'max:120'], 'beds' => ['nullable', 'integer', 'min:0'],
            'address' => ['nullable', 'string'], 'latitude' => ['nullable', 'numeric'], 'longitude' => ['nullable', 'numeric'], 'unit_password' => ['nullable', 'string', 'max:255'],
        ]);
        $metadata = $unit->metadata ?? [];
        if (filled($data['unit_password'] ?? null)) $metadata['demo_password'] = $data['unit_password'];
        $unit->update([...collect($data)->except('unit_password')->all(), 'metadata' => $metadata]);
        $audit->record($request, 'institution.unit.updated', $unit, 'institution', ['institution_id' => $institution->id]);
        return redirect()->route('institution.dashboard', ['institution' => $institution->id])->with('status', 'Unidad actualizada.');
    }

    public function updateUnitPassword(Request $request, MedicalUnit $unit, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        abort_unless($unit->institution_id === $institution->id, 404);

        $data = $request->validate([
            'unit_password' => ['required', 'string', 'min:6', 'max:255'],
            'form_context' => ['nullable', 'string'],
            'unit_id' => ['nullable', 'integer'],
        ]);

        $unitUser = $this->resolveUnitUser($unit);
        if (! $unitUser) {
            return back()
                ->withInput()
                ->withErrors(['unit_password' => 'No se encontró el usuario asociado a esta unidad.']);
        }

        DB::transaction(function () use ($data, $unit, $unitUser): void {
            $metadata = $unit->metadata ?? [];
            $metadata['demo_password'] = $data['unit_password'];
            $metadata['user_id'] = $unitUser->id;

            $unit->update(['metadata' => $metadata]);
            $unitUser->update(['password' => Hash::make($data['unit_password'])]);
        });

        $audit->record($request, 'institution.unit.password.updated', $unit, 'institution', [
            'institution_id' => $institution->id,
            'user_id' => $unitUser->id,
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id])
            ->with('status', 'Contraseña de unidad actualizada.');
    }

    private function authorizeServiceAccess(Institution $institution, Service $service): void
    {
        abort_unless($institution->catalogServices()
            ->whereKey($service->id)->exists(), 403);
    }

    private function institutionServiceCatalog(Institution $institution)
    {
        $definitions = $institution->serviceDefinitions();
        foreach ($definitions as $externalId => $definition) {
            Service::query()->firstOrCreate(
                ['external_id' => $externalId],
                $definition + ['status' => 'active'],
            );
        }

        $services = $institution->catalogServices()
            ->with(['contractedServices' => fn ($query) => $query
                ->with('medicalUnit')
                ->where('institution_id', $institution->id)])
            ->get();

        $servicesByExternalId = $services
            ->filter(fn (Service $service) => filled($service->external_id))
            ->keyBy('external_id');
        $customServices = $services
            ->reject(fn (Service $service) => array_key_exists((string) $service->external_id, $definitions))
            ->sortBy('name');

        return collect(array_keys($definitions))
            ->map(fn (string $externalId) => $servicesByExternalId->get($externalId))
            ->filter()
            ->concat($customServices)
            ->values();
    }

    public function updateUnitStatus(Request $request, MedicalUnit $unit, PlatformAuditService $audit): RedirectResponse
    {
        $this->authorizeUnitOwnership($request, $unit);

        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive', 'maintenance', 'suspended'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $metadata = $unit->metadata ?? [];
        $metadata['last_status_note'] = $data['notes'] ?? null;
        $metadata['last_status_changed_by'] = $request->user()?->id;
        $metadata['last_status_changed_at'] = now()->toISOString();

        $unit->update([
            'status' => $data['status'],
            'metadata' => $metadata,
        ]);

        $audit->record($request, 'institution.unit.status_updated', $unit, 'institution', [
            'status' => $unit->status,
        ]);

        return back()->with('status', 'Unidad actualizada desde institucion.');
    }

    public function syncServiceUnits(Request $request, Service $service, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $this->authorizeServiceAccess($institution, $service);
        $data = $request->validate([
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'sla' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'conditions' => ['nullable', 'string', 'max:5000'],
        ]);

        $unitIds = collect($data['unit_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $ownedUnitIds = $institution->medicalUnits()->whereIn('id', $unitIds)->pluck('id');
        abort_unless($ownedUnitIds->count() === $unitIds->count(), 403, 'No puedes asignar unidades de otra institucion.');

        DB::transaction(fn () => $this->syncContracts($institution, $service, $unitIds, $data));

        $audit->record($request, 'institution.service.units_synced', $service, 'institution', [
            'institution_id' => $institution->id,
            'unit_ids' => $unitIds->all(),
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services'])
            ->with('service_id', $service->id)
            ->with('status', 'Asignación de unidades actualizada.');
    }

    public function updateService(Request $request, Service $service, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $this->authorizeServiceAccess($institution, $service);
        $contractOnly = $request->input('service_dialog') === 'contract';
        $data = $request->validate([
            'service_dialog' => ['nullable', Rule::in(['edit', 'contract'])],
            'contract_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ] + ($contractOnly ? [
            'contract_provider' => ['nullable', 'string', 'max:180'],
            'contract_validity' => ['nullable', 'string', 'max:180'],
        ] : [
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'summary' => ['nullable', 'string', 'max:5000'],
            'conditions' => ['nullable', 'string', 'max:5000'],
            'sla' => ['nullable', 'string', 'max:120'],
        ]));

        DB::transaction(function () use ($request, $data, $service, $contractOnly): void {
            $metadata = array_replace($service->metadata ?? [], Arr::only($data, [
                'summary', 'conditions', 'sla', 'contract_provider', 'contract_validity',
            ]));

            if ($request->hasFile('contract_pdf')) {
                $file = $request->file('contract_pdf');
                $metadata['contract_pdf'] = $file->store('service-contracts', 'public');
                $metadata['contract_filename'] = $file->getClientOriginalName();
            }

            $service->metadata = $metadata;
            if (! $contractOnly) {
                $service->status = $data['status'];
            }
            $service->save();
        });

        $audit->record($request, 'institution.service.updated', $service, 'institution', [
            'institution_id' => $institution->id,
            'service_dialog' => $contractOnly ? 'contract' : 'edit',
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services'])
            ->with('service_id', $service->id)
            ->with('status', $contractOnly ? 'Información del contrato actualizada.' : 'Datos del servicio actualizados.');
    }

    private function syncContracts(Institution $institution, Service $service, Collection $unitIds, array $terms): void
    {
        ContractedService::query()
            ->where('institution_id', $institution->id)
            ->where('service_id', $service->id)
            ->whereNotIn('medical_unit_id', $unitIds)
            ->update(['status' => 'inactive']);

        foreach ($unitIds as $unitId) {
            $contract = ContractedService::query()->firstOrNew([
                'institution_id' => $institution->id,
                'medical_unit_id' => $unitId,
                'service_id' => $service->id,
            ]);
            $contract->fill(Arr::only($terms, ['starts_at', 'ends_at']));
            $contract->status = $terms['status'] ?? 'active';
            $contract->metadata = array_replace($contract->metadata ?? [], Arr::only($terms, ['sla', 'conditions']));
            $contract->save();
        }
    }

    public function storeService(Request $request, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $data = $request->validate([
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer'],
            'category' => ['required', 'string', 'max:120'],
            'specialty' => ['required', 'string', 'max:180'],
            'name' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'sla' => ['required', 'string', 'max:120'],
        ]);

        $unitIds = collect($data['unit_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $ownedUnitIds = $institution->medicalUnits()->whereIn('id', $unitIds)->pluck('id');
        abort_unless($ownedUnitIds->count() === $unitIds->count(), 403, 'No puedes asignar unidades de otra institucion.');

        $service = DB::transaction(function () use ($data, $institution, $unitIds): Service {
            $service = Service::query()->create([
                'category' => $data['category'],
                'specialty' => $data['specialty'],
                'name' => $data['name'],
                'status' => 'active',
                'metadata' => [
                    'institution_ids' => [$institution->id],
                    'sla' => $data['sla'],
                ],
            ]);

            foreach ($unitIds as $unitId) {
                ContractedService::query()->create([
                    'institution_id' => $institution->id,
                    'medical_unit_id' => $unitId,
                    'service_id' => $service->id,
                    'starts_at' => $data['starts_at'],
                    'ends_at' => $data['ends_at'],
                    'status' => 'active',
                    'metadata' => ['sla' => $data['sla']],
                ]);
            }

            return $service;
        });

        $audit->record($request, 'institution.service.created', $service, 'institution', [
            'institution_id' => $institution->id,
            'unit_ids' => $unitIds->all(),
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services'])
            ->with('status', 'Servicio creado correctamente.');
    }

    public function storeMedication(Request $request, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $data = $request->validate([
            'cnis' => ['required', 'string', 'max:120', Rule::unique('medication_catalog_items', 'cnis')->where('institution_id', $institution->id)],
            'therapeutic_group' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:3000'],
            'mobile_units' => ['required', Rule::in(['undefined', 'yes', 'no'])],
            'basic_units' => ['required', Rule::in(['undefined', 'yes', 'no'])],
            'cessa' => ['required', Rule::in(['undefined', 'yes', 'no'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $availability = fn (string $value) => match ($value) {
            'yes' => 'Si',
            'no' => 'No',
            default => 'Sin definir',
        };

        $medication = MedicationCatalogItem::query()->create([
            'institution_id' => $institution->id,
            'cnis' => $data['cnis'],
            'name' => $data['name'],
            'generic_name' => $data['name'],
            'therapeutic_group' => $data['therapeutic_group'],
            'description' => $data['description'],
            'status' => $data['status'],
            'metadata' => [
                'group' => $data['therapeutic_group'],
                'mobile_units' => $availability($data['mobile_units']),
                'basic_units' => $availability($data['basic_units']),
                'cessa' => $availability($data['cessa']),
                'catalog' => $institution->name,
            ],
        ]);

        $audit->record($request, 'institution.medication.created', $medication, 'institution', [
            'institution_id' => $institution->id,
            'cnis' => $medication->cnis,
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'medications'])
            ->with('status', 'Medicamento institucional guardado.');
    }

    public function updateMedication(
        Request $request,
        MedicationCatalogItem $medication,
        PlatformAuditService $audit,
    ): RedirectResponse {
        $institution = $this->resolveInstitution($request);
        abort_unless((int) $medication->institution_id === (int) $institution->id, 403, 'No puedes editar medicamentos de otra institucion.');

        $data = $request->validate([
            'cnis' => ['required', 'string', 'max:120', Rule::unique('medication_catalog_items', 'cnis')
                ->where('institution_id', $institution->id)->ignore($medication->id)],
            'therapeutic_group' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:3000'],
            'mobile_units' => ['required', Rule::in(['undefined', 'yes', 'no'])],
            'basic_units' => ['required', Rule::in(['undefined', 'yes', 'no'])],
            'cessa' => ['required', Rule::in(['undefined', 'yes', 'no'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $availability = fn (string $value) => match ($value) {
            'yes' => 'Si',
            'no' => 'No',
            default => 'Sin definir',
        };
        $metadata = $medication->metadata ?? [];
        $metadata['group'] = $data['therapeutic_group'];
        $metadata['mobile_units'] = $availability($data['mobile_units']);
        $metadata['basic_units'] = $availability($data['basic_units']);
        $metadata['cessa'] = $availability($data['cessa']);
        $metadata['catalog'] = $institution->name;

        $medication->update([
            'cnis' => $data['cnis'],
            'name' => $data['name'],
            'generic_name' => $data['name'],
            'therapeutic_group' => $data['therapeutic_group'],
            'description' => $data['description'],
            'status' => $data['status'],
            'metadata' => $metadata,
        ]);

        $audit->record($request, 'institution.medication.updated', $medication, 'institution', [
            'institution_id' => $institution->id,
            'cnis' => $medication->cnis,
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'medications'])
            ->with('status', 'Medicamento institucional actualizado.');
    }

    public function updateMedicationStatus(
        Request $request,
        MedicationCatalogItem $medication,
        PlatformAuditService $audit,
    ): RedirectResponse|JsonResponse {
        $institution = $this->resolveInstitution($request);
        abort_unless((int) $medication->institution_id === (int) $institution->id, 403, 'No puedes editar medicamentos de otra institucion.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $medication->update(['status' => $data['status']]);

        $audit->record($request, 'institution.medication.status.updated', $medication, 'institution', [
            'institution_id' => $institution->id,
            'status' => $medication->status,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['status' => $medication->status]);
        }

        return redirect()->route('institution.dashboard', [
            'institution' => $institution->id,
            'section' => 'medications',
        ]);
    }

    public function storeSpecialty(Request $request, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('services', 'name')],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $specialty = Service::query()->create([
            'name' => $data['name'],
            'specialty' => $data['name'],
            'category' => 'Especialidades',
            'status' => $data['status'],
            'metadata' => [
                'catalog' => 'institucional',
                'institution_ids' => [$institution->id],
            ],
        ]);

        $audit->record($request, 'institution.specialty.created', $specialty, 'institution', [
            'institution_id' => $institution->id,
            'name' => $specialty->name,
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties'])
            ->with('status', 'Especialidad institucional guardada.');
    }

    public function updateSpecialty(Request $request, Service $service, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $institutionIds = $this->authorizeSpecialtyAccess($institution, $service);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('services', 'name')->ignore($service->id)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $metadata = $service->metadata ?? [];
        $metadata['catalog'] = 'institucional';
        $metadata['institution_ids'] = $institutionIds->push($institution->id)->unique()->values()->all();

        $service->update([
            'name' => $data['name'],
            'specialty' => $data['name'],
            'status' => $data['status'],
            'metadata' => $metadata,
        ]);

        $audit->record($request, 'institution.specialty.updated', $service, 'institution', [
            'institution_id' => $institution->id,
            'name' => $service->name,
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties'])
            ->with('status', 'Especialidad institucional actualizada.');
    }

    public function updateSpecialtyStatus(Request $request, Service $service, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $this->authorizeSpecialtyAccess($institution, $service);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $service->update(['status' => $data['status']]);

        $audit->record($request, 'institution.specialty.status_updated', $service, 'institution', [
            'institution_id' => $institution->id,
            'status' => $service->status,
        ]);

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties'])
            ->with('status', $service->status === 'active' ? 'Especialidad activada.' : 'Especialidad inactivada.');
    }

    public function destroySpecialty(Request $request, Service $service, PlatformAuditService $audit): RedirectResponse
    {
        $institution = $this->resolveInstitution($request);
        $this->authorizeSpecialtyAccess($institution, $service);

        $audit->record($request, 'institution.specialty.deleted', $service, 'institution', [
            'institution_id' => $institution->id,
            'name' => $service->name,
        ]);
        $service->delete();

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties'])
            ->with('status', 'Especialidad eliminada.');
    }

    public function storeUnit(
        Request $request,
        PlatformAuditService $audit,
        ActionPermissionService $permissions,
    ): RedirectResponse {
        $institution = $this->resolveInstitution($request);
        if ($request->input('service_ids')) {
            $permissions->assert($request->user(), 'institution.services.manage');
        }
        if ($request->boolean('use_institution_tax_data')) {
            $request->merge($institution->billingDetails());
        }

        $data = $request->validate([
            'clues' => ['required', 'string', 'max:120', Rule::unique('medical_units', 'clues')],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'use_institution_tax_data' => ['nullable', 'boolean'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'rfc' => ['nullable', 'string', 'max:13'],
            'tax_regime' => ['nullable', 'string', 'max:120'],
            'cfdi_use' => ['nullable', 'string', 'max:120'],
            'billing_email' => ['nullable', 'email', 'max:180'],
            'billing_phone' => ['nullable', 'string', 'max:50'],
            'entity' => ['required', 'string', 'max:160'],
            'municipality' => ['required', 'string', 'max:160'],
            'care_level' => ['required', 'string', 'max:160'],
            'typology' => ['required', 'string', 'max:160'],
            'address' => ['required', 'string', 'max:1000'],
            'maps_url' => ['nullable', 'url:http,https', 'max:2048'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'partida' => ['nullable', 'string', 'max:255'],
            'subpartida' => ['nullable', 'string', 'max:255'],
            'beds' => ['required', 'integer', 'min:0', 'max:100000'],
            'contact' => ['nullable', 'string', 'max:160'],
            'contact_position' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:180'],
            'reception_hours' => ['nullable', 'string', 'max:120'],
            'operating_days' => ['nullable', 'array', 'list', 'max:7'],
            'operating_days.*' => ['string', 'distinct', Rule::in(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])],
            'service_ids' => ['nullable', 'array', 'list'],
            'service_ids.*' => ['integer', 'min:1', 'distinct'],
            'unit_username' => ['required', 'string', 'max:80', Rule::unique('users', 'username'), Rule::unique('medical_units', 'unit_username')],
            'unit_password' => ['required', 'string', 'min:6', 'max:255'],
        ]);

        $data['use_institution_tax_data'] = $request->boolean('use_institution_tax_data');
        [$unit, $unitUser] = DB::transaction(function () use ($data, $institution): array {
            $serviceIds = $data['service_ids'] ?? [];
            if ($serviceIds) {
                $activeIds = $institution->catalogServices()
                    ->where('status', 'active')
                    ->whereKey($serviceIds)
                    ->lockForUpdate()
                    ->pluck('id');
                if ($activeIds->count() !== count($serviceIds)) {
                    throw ValidationException::withMessages([
                        'service_ids' => 'Selecciona únicamente servicios activos del catálogo de la institución.',
                    ]);
                }
            }

            $unitUser = User::query()->create([
                'name' => $data['name'],
                'username' => $data['unit_username'],
                'password' => Hash::make($data['unit_password']),
                'role' => 'unit',
                'module' => 'unit',
                'status' => 'active',
                'is_demo' => true,
                'metadata' => ['institution_id' => $institution->id],
            ]);

            $unit = MedicalUnit::query()->create([
                'institution_id' => $institution->id,
                'external_id' => 'unit-'.str($data['clues'])->slug(),
                'code' => $data['code'] ?? $data['clues'],
                'clues' => $data['clues'],
                'name' => $data['name'],
                'city' => $data['municipality'],
                'municipality' => $data['municipality'],
                'state' => $data['entity'],
                'entity' => $data['entity'],
                'type' => $data['type'] ?? $data['typology'],
                'typology' => $data['typology'],
                'care_level' => $data['care_level'],
                'address' => $data['address'],
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'partidas' => filled($data['partida'] ?? null) ? [$data['partida']] : [],
                'subpartidas' => filled($data['subpartida'] ?? null) ? [$data['subpartida']] : [],
                'beds' => $data['beds'],
                'contact' => $data['contact'] ?? null,
                'unit_username' => $data['unit_username'],
                'status' => $data['status'] ?? 'active',
                'metadata' => [
                    ...Arr::only($data, [
                        'short_name', 'notes', 'use_institution_tax_data', 'legal_name', 'rfc',
                        'tax_regime', 'cfdi_use', 'billing_email', 'billing_phone', 'maps_url',
                        'contact_position', 'phone', 'email', 'reception_hours', 'operating_days',
                    ]),
                    'demo_password' => $data['unit_password'],
                    'user_id' => $unitUser->id,
                ],
            ]);

            foreach ($serviceIds as $serviceId) {
                $unit->contractedServices()->create([
                    'institution_id' => $institution->id,
                    'service_id' => $serviceId,
                    'status' => 'active',
                ]);
            }

            return [$unit, $unitUser];
        });

        $audit->record($request, 'institution.unit.created', $unit, 'institution', [
            'institution_id' => $institution->id,
            'user_id' => $unitUser->id,
            'clues' => $unit->clues,
            'service_ids' => $data['service_ids'] ?? [],
        ]);

        $message = 'Unidad y credenciales creadas correctamente.';
        if (CbtaHospitalProvisioner::enabled()) {
            // Si MezclasPro no responde, la tarea programada reintenta con el mismo identificador.
            $error = app(CbtaHospitalProvisioner::class)->provision($unit, $request->user()?->id);
            $message .= $error === null
                ? ' El hospital quedó dado de alta y vinculado en MezclasPro.'
                : ' El alta en MezclasPro quedó pendiente: '.$error;
        }

        return redirect()
            ->route('institution.dashboard', ['institution' => $institution->id])
            ->with('status', $message);
    }

    private function authorizeUnitOwnership(Request $request, MedicalUnit $unit): void
    {
        $user = $request->user();

        if (in_array($user?->role, ['superadmin', 'admin'], true)) {
            return;
        }

        abort_unless(
            $user?->institution && (int) $unit->institution_id === (int) $user->institution->id,
            403,
            'No puedes modificar unidades de otra institucion.',
        );
    }

    private function resolveUnitUser(MedicalUnit $unit): ?User
    {
        $userId = data_get($unit->metadata, 'user_id');
        $unitUser = $userId
            ? User::query()->whereKey($userId)->where('role', 'unit')->first()
            : null;

        if ($unitUser || blank($unit->unit_username)) {
            return $unitUser;
        }

        return User::query()
            ->where('username', $unit->unit_username)
            ->where('role', 'unit')
            ->first();
    }

    private function authorizeSpecialtyAccess(Institution $institution, Service $service): \Illuminate\Support\Collection
    {
        $institutionIds = collect(data_get($service->metadata, 'institution_ids', []))->map(fn ($id) => (int) $id);
        abort_if($institutionIds->isNotEmpty() && ! $institutionIds->contains($institution->id), 403, 'No puedes modificar especialidades de otra institucion.');

        return $institutionIds;
    }

    private function resolveInstitution(Request $request): Institution
    {
        if ($request->input('section') === 'agents') {
            return \App\Support\InstitutionAgentCenter::resolve($request);
        }

        $user = $request->user();

        if ($user?->institution) {
            return $user->institution;
        }

        abort_unless(in_array($user?->role, ['superadmin', 'admin'], true), 403);

        if ($request->filled('institution')) {
            return Institution::query()
                ->with('owner')
                ->findOrFail($request->integer('institution'));
        }

        return Institution::query()
            ->with('owner')
            ->orderBy('name')
            ->firstOrFail();
    }
}
