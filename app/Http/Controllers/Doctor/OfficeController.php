<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\{Appointment, ClinicalRecord, Doctor, DoctorOfficeDraft, DoctorTeamMember, MobileWalletServicePayment, Patient, Prescription, ProviderRequest};
use App\Services\DoctorOffice\OfficeContext;
use App\Services\{AppointmentSchedulingService};
use App\Services\Platform\{DomainStateTransitionService, PlatformAuditService};
use Illuminate\Http\Request;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OfficeController extends Controller
{
    public function index(Request $request)
    {
        $memberships = DoctorTeamMember::with('doctor')->where('user_id', $request->user()->id)->where('status', 'active')->whereNotNull('accepted_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get();
        if (! in_array($request->user()->role, ['doctor', 'superadmin', 'admin'], true) && (! $request->input('doctor_id', $request->session()->get('office.doctor_id')) || $request->boolean('choose_context'))) {
            return view('doctor.office.context', compact('memberships'));
        }
        if ($request->boolean('choose_context')) { $request->session()->forget('office'); }
        $office = OfficeContext::resolve($request);
        $section = $request->input('section', 'home');
        $doctor = $office->doctor;
        $clinics = $office->clinics()->orderBy('name')->get();
        $data = compact('office', 'doctor', 'clinics', 'section');
        $data['memberships'] = $memberships;
        if ($office->owner && in_array($section, ['agenda', 'patients', 'clinics', 'services', 'requests', 'prescriptions', 'availability', 'encounters', 'video'], true)) {
            $request->attributes->set('office_context', $office);
            return app(DoctorPortalController::class)->index($request)->with($data);
        }
        $sectionPermission = ['agenda' => 'agenda.view', 'patients' => 'patients.view', 'encounters' => 'clinical.view', 'prescriptions' => 'prescriptions.view', 'services' => 'services.view', 'accounting' => 'accounting.view', 'availability' => 'availability.view'];
        if (isset($sectionPermission[$section])) { $office->assert($sectionPermission[$section]); }
        if (in_array($section, ['team', 'settings', 'clinics'], true)) { $office->assertOwner(); }
        abort_unless(in_array($section, ['home', 'agenda', 'patients', 'encounters', 'prescriptions', 'services', 'accounting', 'availability', 'team', 'approvals', 'settings', 'clinics'], true), 404);
        $data['patients'] = $office->can('patients.view') || $office->can('agenda.create') || $office->can('clinical.prepare') || $office->can('prescriptions.prepare') || $office->can('services.prepare') ? $office->patients()->orderBy('full_name')->get(['id', 'full_name', 'platform_number', 'phone', 'email', 'status']) : collect();
        $data['appointments'] = $office->can('agenda.view') ? $office->scope(Appointment::with('patient:id,full_name'))->when($section === 'home', fn ($q) => $q->whereDate('starts_at', today()))->orderBy('starts_at')->get() : collect();
        $data['team'] = $office->owner ? DoctorTeamMember::where('doctor_id', $doctor->id)->orderBy('name')->get() : collect();
        $data['drafts'] = $this->drafts($office)->with(['patient:id,full_name', 'author:id,name', 'service', 'format'])->latest()->get();
        $data['services'] = $office->can('services.view') ? $office->services()->with('formats')->get() : collect();
        $data['requests'] = $office->can('services.view') ? $office->scope(ProviderRequest::with('patient:id,full_name'), 'payload->doctor_id', 'payload->doctor_clinic_id')
            ->when(! $office->owner, fn ($q) => $q->whereIn('payload->service', $data['services']->pluck('name')))->latest('requested_at')->get() : collect();
        $data['records'] = $section === 'encounters' ? $office->scope(ClinicalRecord::with('patient:id,full_name'), clinicColumn: 'payload->doctor_clinic_id')->latest('recorded_at')->get() : collect();
        $data['prescriptions'] = $section === 'prescriptions' ? $office->scope(Prescription::with(['patient:id,full_name', 'items']))->latest('issued_at')->get() : collect();
        $data['payments'] = $section === 'accounting' ? MobileWalletServicePayment::whereHas('appointment', fn ($q) => $office->scope($q))->with('appointment:id,starts_at')->latest()->get() : collect();
        $data['providers'] = $office->can('services.prepare') ? \App\Models\Provider::where('status', 'active')->whereIn('provider_type', ['clinical_labs','npt','chemo'])->get(['id','name','provider_type']) : collect();
        $data['cbtaCatalogs'] = ['npt'=>[], 'oncology'=>[]];
        $data['cbtaCatalogVersions'] = ['npt'=>null, 'oncology'=>null];
        $data['cbtaCatalogOptions'] = ['oncology_infusors'=>[]];
        $data['cbtaCatalogError'] = null;
        if ($office->can('services.prepare') && $doctor->medicalUnit?->cbta_external_code) {
            try {
                $client = app(\App\Services\Integrations\Cbta\CbtaCatalogClient::class);
                foreach (['npt'=>'nptCatalog', 'oncology'=>'oncologyCatalog'] as $type=>$method) {
                    $catalog = \Illuminate\Support\Facades\Cache::remember('office.catalog.'.$doctor->medicalUnit->cbta_external_code.'.'.$type, now()->addMinutes(5), fn () => $client->$method($doctor->medicalUnit->cbta_external_code));
                    $data['cbtaCatalogs'][$type] = $catalog['items'] ?? [];
                    $data['cbtaCatalogVersions'][$type] = $catalog['catalog_version'] ?? null;
                    if ($type === 'oncology') { $data['cbtaCatalogOptions']['oncology_infusors'] = $catalog['infusors'] ?? []; }
                }
            } catch (\Throwable) { $data['cbtaCatalogError'] = 'El catálogo operativo de mezclas no está disponible. Puedes guardar un borrador y reintentar más tarde.'; }
        }
        return view('doctor.office.index', $data);
    }

    public function drafts(OfficeContext $office)
    {
        return $office->scope(DoctorOfficeDraft::query(), clinicColumn: 'doctor_clinic_id')->where(function ($q) use ($office): void {
            $q->whereRaw('1=0');
            foreach (['clinical', 'prescriptions', 'services'] as $kind) {
                if ($office->can($kind.'.view')) {
                    $q->orWhere(function ($k) use ($kind, $office): void {
                        $k->where('kind', $kind);
                        if ($kind === 'services') { $k->whereIn('service_id', $office->services()->select('id')); }
                    });
                }
            }
        });
    }

    public function apiDrafts(Request $request)
    {
        $office = OfficeContext::resolve($request);
        return response()->json(['data' => $this->drafts($office)->latest()->paginate(30)]);
    }

    public function appointment(Request $request, AppointmentSchedulingService $scheduling)
    {
        $office = OfficeContext::resolve($request);
        $office->assert('agenda.create');
        abort_unless($office->clinic, 422, 'Selecciona un consultorio.');
        $data = $request->validate(['patient_id' => ['required', 'integer'], 'starts_at' => ['required', 'date', 'after:now'], 'duration' => ['required', Rule::in([20, 30, 45, 60])], 'reason' => ['nullable', 'string', 'max:500'], 'submission_key' => ['required', 'uuid']]);
        $office->patients()->findOrFail($data['patient_id']);
        DB::transaction(function () use ($office, $data, $scheduling, $request): void {
            Doctor::whereKey($office->doctor->id)->lockForUpdate()->firstOrFail();
            if (Appointment::where('doctor_id', $office->doctor->id)->where('metadata->submission_key', $data['submission_key'])->exists()) { return; }
            $starts = Carbon::parse($data['starts_at']);
            $ends = $starts->copy()->addMinutes((int) $data['duration']);
            $appointment = $scheduling->create($office->doctor, ['patient_id' => $data['patient_id'], 'doctor_id' => $office->doctor->id,
                'medical_unit_id' => $office->clinic->medical_unit_id ?? $office->doctor->medical_unit_id, 'starts_at' => $starts, 'ends_at' => $ends,
                'status' => 'scheduled', 'modality' => 'Presencial', 'location' => $office->clinic->name, 'specialty' => $office->doctor->specialty, 'reason' => $data['reason'] ?? null,
                'metadata' => ['source' => 'doctor_office', 'doctor_clinic_id' => $office->clinic->id, 'captured_by' => $request->user()->id, 'submission_key' => $data['submission_key']]]);
            app(PlatformAuditService::class)->record($request, 'doctor.office.appointment.created', $appointment, 'doctor', $office->auditContext());
        });
        return back()->with('status', 'Cita guardada en la agenda compartida con Klini móvil.');
    }

    public function appointmentStatus(Request $request, Appointment $appointment)
    {
        $office = OfficeContext::resolve($request);
        $data = $request->validate(['status' => ['required', Rule::in(['confirmed', 'in_progress', 'completed', 'cancelled'])], 'version' => ['required', 'string']]);
        $office->assert($data['status'] === 'cancelled' ? 'agenda.cancel' : 'agenda.edit');
        DB::transaction(function () use ($office, $request, $appointment, $data): void {
            $record = $office->scope(Appointment::query())->lockForUpdate()->findOrFail($appointment->id);
            abort_unless($record->updated_at->toISOString() === $data['version'], 409);
            app(DomainStateTransitionService::class)->assertAllowed('appointment', $record->status, $data['status']);
            $record->update(['status' => $data['status']]);
            app(PlatformAuditService::class)->record($request, 'doctor.office.appointment.status', $record, 'doctor', $office->auditContext());
        });
        return back()->with('status', 'Cita actualizada.');
    }

    public function patient(Request $request, ?Patient $patient = null)
    {
        $office = OfficeContext::resolve($request);
        $office->assert($patient?->exists ? 'patients.edit' : 'patients.create');
        abort_unless($office->clinic, 422, 'Selecciona un consultorio.');
        $data = $request->validate(['full_name' => ['required', 'string', 'max:180'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:180']]);
        $record = $patient?->exists ? $office->patients()->findOrFail($patient->id) : new Patient(['primary_doctor_id' => $office->doctor->id, 'status' => 'active', 'metadata' => ['doctor_clinic_id' => $office->clinic->id]]);
        $record->fill($data)->save();
        app(PlatformAuditService::class)->record($request, 'doctor.office.patient.saved', $record, 'doctor', $office->auditContext());
        return back()->with('status', 'Datos administrativos guardados.');
    }

    public function export(Request $request, string $module)
    {
        $office = OfficeContext::resolve($request);
        abort_unless(in_array($module, ['agenda', 'patients', 'accounting', 'clinical', 'prescriptions', 'services'], true), 404);
        $office->assert($module.'.export');
        $office->assert($module.'.view');
        $rows = match ($module) {
            'agenda' => $office->scope(Appointment::query())->get(['id', 'starts_at', 'status', 'location'])->map->getAttributes(),
            'patients' => $office->patients()->get(['id', 'full_name', 'platform_number', 'phone', 'email'])->map->getAttributes(),
            'accounting' => MobileWalletServicePayment::whereHas('appointment', fn ($q) => $office->scope($q))->get(['id', 'appointment_id', 'amount_cents', 'status', 'paid_at'])->map->getAttributes(),
            'clinical' => $office->scope(ClinicalRecord::query(), clinicColumn: 'payload->doctor_clinic_id')->get(['id', 'patient_id', 'title', 'summary', 'recorded_at'])->map->getAttributes(),
            'prescriptions' => $office->scope(Prescription::query())->get(['id', 'patient_id', 'code', 'status', 'issued_at'])->map->getAttributes(),
            'services' => $office->scope(ProviderRequest::query(), 'payload->doctor_id', 'payload->doctor_clinic_id')->whereIn('payload->service', $office->services()->pluck('name'))->get(['id', 'patient_id', 'request_type', 'status', 'requested_at'])->map->getAttributes(),
        };
        app(PlatformAuditService::class)->record($request, 'doctor.office.export', $office->doctor, 'doctor', [...$office->auditContext(), 'export_module' => $module]);
        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($rows->isNotEmpty()) { fputcsv($out, array_keys($rows->first())); }
            foreach ($rows as $row) { fputcsv($out, array_map(fn ($v) => preg_match('/^[=+@\-\t\r]/', (string) $v) ? "'".$v : $v, $row)); }
            fclose($out);
        }, $module.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
