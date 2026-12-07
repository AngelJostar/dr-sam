<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\{ClinicalRecord, DoctorOfficeDraft, Provider, ServiceFormat};
use App\Services\DoctorOffice\OfficeContext;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;

class OfficeDraftController extends Controller
{
    public function save(Request $request, ?DoctorOfficeDraft $draft = null)
    {
        return DB::transaction(function () use ($request, $draft) {
            $context = OfficeContext::resolve($request);
            abort_unless($context->clinic, 422, 'Selecciona un consultorio.');
            $data = $request->validate([
                'kind' => ['required', Rule::in(['clinical', 'prescriptions', 'services'])],
                'title' => ['required', 'string', 'max:180'], 'patient_id' => ['required', 'integer'],
                'service_id' => ['required_if:kind,services', 'nullable', 'integer'],
                'service_format_id' => ['required_if:kind,services', 'nullable', 'integer'],
                'content' => ['required', 'array'], 'content.diagnosis' => ['nullable', 'string', 'max:2000'],
                'content.notes' => ['nullable', 'string', 'max:5000'],
                'content.summary' => ['nullable', 'string', 'max:5000'],
                'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                'version' => [$draft?->exists ? 'required' : 'nullable', 'integer'],
                'submit' => ['sometimes', 'boolean'],
            ]);
            $context->assert($data['kind'].'.prepare');
            $context->patients()->findOrFail($data['patient_id']);
            $content = collect($request->input('content', []))->only(['issued_at', 'diagnosis', 'notes', 'items', 'record_type', 'summary', 'recorded_at', 'required_at', 'priority', 'oncology', 'npt', 'integration_items', 'integration_catalog_version', 'provider_id'])->all();
            abort_if(strlen(json_encode($content)) > 150000, 422, 'El formato excede el tamaño permitido.');
            if ($data['kind'] === 'services') {
                $service = $context->services()->findOrFail($data['service_id']);
                $format = $service->formats()->findOrFail($data['service_format_id']);
                $content['request_type'] = match ($format->key) {
                    'npt-request' => 'npt', 'oncology-request' => 'chemo',
                    default => str_contains(mb_strtolower($service->name), 'laboratorio') ? 'clinical_labs' : null,
                };
                abort_unless($content['request_type'], 422, 'Este servicio todavía no tiene un formulario operativo conectado.');
                $content['service'] = $service->name;
                if (! empty($content['provider_id'])) {
                    Provider::query()->where('status', 'active')->where('provider_type', $content['request_type'])->findOrFail($content['provider_id']);
                }
            }
            $record = $draft?->exists ? $context->scope(DoctorOfficeDraft::query(), clinicColumn: 'doctor_clinic_id')->lockForUpdate()->findOrFail($draft->id) : new DoctorOfficeDraft;
            abort_if($record->exists && ($record->version !== (int) $data['version'] || $record->status === 'sent'), 409, 'El borrador cambió o ya fue enviado. Actualiza la pantalla.');
            abort_if($record->exists && $record->kind !== $data['kind'], 422);
            $record->fill(['doctor_id' => $context->doctor->id, 'doctor_clinic_id' => $context->clinic->id, 'patient_id' => $data['patient_id'],
                'kind' => $data['kind'], 'title' => $data['title'], 'content' => $content,
                'service_id' => $data['kind'] === 'services' ? $data['service_id'] : null,
                'service_format_id' => $data['kind'] === 'services' ? $data['service_format_id'] : null,
                'status' => $request->boolean('submit') ? 'submitted' : 'draft', 'approved_by' => null, 'approved_at' => null, 'approved_version' => null,
                'version' => $record->exists ? $record->version + 1 : 1]);
            $record->captured_by ??= $request->user()->id;
            if ($file = $request->file('attachment')) {
                $record->attachment = ['path' => $file->store('doctor-office', 'local'), 'name' => $file->getClientOriginalName()];
            }
            $record->save();
            app(PlatformAuditService::class)->record($request, 'doctor.draft.saved', $record, 'doctor', $context->auditContext());
            return $request->expectsJson() ? response()->json(['id' => $record->id, 'version' => $record->version, 'status' => $record->status]) : back()->with('status', 'Borrador guardado. Solo se publicará después de la autorización y el envío.');
        });
    }

    public function transition(Request $request, DoctorOfficeDraft $draft)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['submit', 'approve', 'return', 'send'])], 'version' => ['required', 'integer'], 'corrections' => ['required_if:action,return', 'nullable', 'string', 'max:3000']]);
        return DB::transaction(function () use ($request, $draft, $data) {
            $context = OfficeContext::resolve($request);
            $record = $context->scope(DoctorOfficeDraft::query(), clinicColumn: 'doctor_clinic_id')->lockForUpdate()->findOrFail($draft->id);
            $action = $data['action'];
            $context->assert($record->kind.'.view');
            if (in_array($action, ['approve', 'return'], true)) {
                abort_unless((int) $context->doctor->user_id === (int) $request->user()->id, 403, 'Solo el médico responsable puede autorizar.');
            } else {
                $context->assert($record->kind.'.'.($action === 'send' ? 'send' : 'prepare'));
            }
            if ($record->status === 'sent' && $action === 'send') {
                return $request->expectsJson() ? response()->json(['id' => $record->id, 'status' => 'sent', 'published_id' => $record->published_id]) : back()->with('status', 'Este documento ya fue enviado.');
            }
            abort_if($record->version !== (int) $data['version'], 409, 'El borrador cambió. Revisa la versión actual.');
            if ($record->kind === 'services') { $context->services()->findOrFail($record->service_id); }
            if ($action === 'submit') {
                abort_unless(in_array($record->status, ['draft', 'returned'], true), 409);
                $record->status = 'submitted';
            } elseif ($action === 'approve') {
                abort_unless($record->status === 'submitted', 409);
                $record->fill(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'approved_version' => $record->version + 1]);
            } elseif ($action === 'return') {
                abort_unless(in_array($record->status, ['submitted', 'approved'], true), 409);
                $record->fill(['status' => 'returned', 'corrections' => $data['corrections'], 'approved_by' => null, 'approved_at' => null, 'approved_version' => null]);
            } else {
                abort_unless($record->status === 'approved' && $record->approved_version === $record->version, 409, 'Se requiere la autorización de esta versión.');
                $this->publish($request, $context, $record);
            }
            $record->version++;
            $record->save();
            app(PlatformAuditService::class)->record($request, 'doctor.draft.'.$action, $record, 'doctor', $context->auditContext());
            return $request->expectsJson() ? response()->json(['id' => $record->id, 'status' => $record->status, 'version' => $record->version]) : back()->with('status', 'Documento actualizado.');
        });
    }

    private function publish(Request $request, OfficeContext $context, DoctorOfficeDraft $draft): void
    {
        $context->patients()->findOrFail($draft->patient_id);
        $attribution = ['doctor_clinic_id' => $draft->doctor_clinic_id, 'office_draft_id' => $draft->id,
            'captured_by' => $draft->captured_by, 'approved_by' => $draft->approved_by, 'sent_by' => $request->user()->id];
        if ($draft->kind === 'clinical') {
            $record = ClinicalRecord::create(['doctor_id' => $draft->doctor_id, 'patient_id' => $draft->patient_id,
                'record_type' => 'clinical_note', 'title' => $draft->title, 'summary' => data_get($draft->content, 'summary', data_get($draft->content, 'notes')),
                'recorded_at' => now(), 'payload' => ['source' => 'doctor_office', ...$attribution]]);
        } else {
            // Reuse the existing clinical validation and operational integrations; never impersonate the doctor.
            $forward = Request::create('/doctor/service-requests', 'POST', [...$draft->content, 'patient_id' => $draft->patient_id]);
            $forward->setUserResolver($request->getUserResolver());
            if ($request->hasSession()) { $forward->setLaravelSession($request->session()); }
            $forward->attributes->set('office_context', $context);
            $forward->attributes->set('office_provider_id', data_get($draft->content, 'provider_id'));
            foreach (['npt', 'oncology'] as $type) {
                if ($forward->has($type)) {
                    $forward->merge([$type => [...$forward->input($type), 'doctor_name' => $context->doctor->full_name, 'professional_license' => $context->doctor->professional_license]]);
                }
            }
            $controller = app(DoctorPortalController::class);
            app()->call([$controller, $draft->kind === 'prescriptions' ? 'storePrescription' : 'storeServiceRequest'], ['request' => $forward]);
            $record = $forward->attributes->get('office_published_record');
            abort_unless($record, 422, 'No fue posible publicar el documento.');
            $field = $draft->kind === 'prescriptions' ? 'metadata' : 'payload';
            $record->update([$field => [...($record->$field ?? []), ...$attribution, 'attachment' => $draft->attachment]]);
        }
        $draft->fill(['status' => 'sent', 'sent_by' => $request->user()->id, 'sent_at' => now(), 'published_type' => $record::class, 'published_id' => $record->id]);
    }

    public function attachment(Request $request, DoctorOfficeDraft $draft)
    {
        $context = OfficeContext::resolve($request);
        $record = $context->scope(DoctorOfficeDraft::query(), clinicColumn: 'doctor_clinic_id')->findOrFail($draft->id);
        $context->assert($record->kind.'.download');
        if ($record->kind === 'services') { $context->services()->findOrFail($record->service_id); }
        abort_unless($record->attachment && Storage::disk('local')->exists($record->attachment['path']), 404);
        return Storage::disk('local')->download($record->attachment['path'], $record->attachment['name']);
    }
}
