<?php

namespace Tests\Feature;

use App\Models\{Appointment, ClinicalRecord, Doctor, DoctorClinic, DoctorOfficeDraft, DoctorTeamMember, Patient, Prescription, Service, ServiceFormat, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DoctorOfficeTest extends TestCase
{
    use RefreshDatabase;

    private function office(): array
    {
        $owner = User::create(['name'=>'Dra. Oficina', 'email'=>uniqid().'@example.test', 'username'=>uniqid(), 'role'=>'doctor', 'module'=>'doctor', 'status'=>'active']);
        $doctor = Doctor::create(['user_id'=>$owner->id, 'full_name'=>'Dra. Oficina', 'professional_license'=>'DEMO', 'status'=>'active']);
        $clinic = DoctorClinic::create(['doctor_id'=>$doctor->id,'name'=>'Consultorio principal','status'=>'active']);
        $patient = Patient::create(['primary_doctor_id'=>$doctor->id,'full_name'=>'Paciente de prueba','status'=>'active','metadata'=>['doctor_clinic_id'=>$clinic->id]]);
        return [$owner,$doctor,$clinic,$patient];
    }

    private function member(Doctor $doctor, DoctorClinic $clinic, string $profile = 'intern', array $extra = []): array
    {
        $user=User::create(['name'=>'Colaborador '.$profile,'email'=>uniqid().'@example.test','username'=>uniqid(),'role'=>'doctor_collaborator','status'=>'active']);
        $member=DoctorTeamMember::create(['doctor_id'=>$doctor->id,'user_id'=>$user->id,'name'=>$user->name,'email'=>$user->email,'profile'=>$profile,'status'=>'active','accepted_at'=>now(),'clinic_ids'=>[$clinic->id],'service_ids'=>[],'permissions'=>[...config('doctor-office.profiles.'.$profile.'.permissions'),...$extra]]);
        return [$user,$member];
    }

    private function sessionFor(Doctor $doctor, DoctorClinic $clinic): array { return ['office'=>['doctor_id'=>$doctor->id,'clinic_id'=>$clinic->id]]; }

    public function test_summary_and_existing_tools_render_in_the_same_shell(): void
    {
        [$owner,$doctor,$clinic,$patient]=$this->office();
        Appointment::create(['doctor_id'=>$doctor->id,'patient_id'=>$patient->id,'starts_at'=>now(),'ends_at'=>now()->addMinutes(30),'status'=>'scheduled','metadata'=>['doctor_clinic_id'=>$clinic->id]]);
        $this->actingAs($owner)->get('/doctor')->assertOk()->assertSee('Mi consultorio')->assertSee('office-sidebar')->assertSee('Paciente de prueba')->assertSee('Invitar colaborador');
        foreach (['agenda','patients','prescriptions','services','clinics','encounters','team','accounting','settings','approvals'] as $section) {
            $this->get('/doctor?section='.$section)->assertOk()->assertSee('office-sidebar');
        }
    }

    public function test_members_must_select_context_and_cannot_read_other_clinics_or_doctors(): void
    {
        [, $doctor,$clinic,$patient]=$this->office();
        [$user]=$this->member($doctor,$clinic);
        [, $other,$otherClinic,$foreign]=$this->office();
        $this->actingAs($user)->get('/doctor')->assertOk()->assertSee('Selecciona tu consultorio')->assertDontSee($foreign->full_name);
        $this->withSession($this->sessionFor($doctor,$clinic))->get('/doctor?section=patients')->assertOk()->assertSee($patient->full_name);
        $this->get('/doctor?doctor_id='.$other->id.'&clinic_id='.$otherClinic->id)->assertNotFound();
        $this->get('/doctor?doctor_id='.$doctor->id.'&clinic_id='.$otherClinic->id)->assertNotFound();
        $this->post('/doctor/prescriptions',[])->assertForbidden();
        $this->post('/doctor/office/team',[])->assertForbidden();
    }

    public function test_all_four_profiles_enforce_backend_permissions_and_revocation(): void
    {
        [, $doctor,$clinic]=$this->office();
        foreach (array_keys(config('doctor-office.profiles')) as $profile) {
            [$user,$member]=$this->member($doctor,$clinic,$profile);
            $this->actingAs($user)->withSession($this->sessionFor($doctor,$clinic));
            $this->get('/doctor?section=team')->assertForbidden();
            if ($profile==='accounting') {
                $this->get('/doctor?section=accounting')->assertOk();
                $this->get('/doctor?section=patients')->assertForbidden();
                $this->get('/doctor?section=encounters')->assertForbidden();
            } else {
                $this->get('/doctor?section=patients')->assertOk();
                $this->get('/doctor?section=accounting')->assertForbidden();
                $this->get('/doctor/office/exports/accounting')->assertForbidden();
            }
            $member->update(['status'=>'revoked']);
            $this->get('/doctor')->assertNotFound();
        }
    }

    public function test_drafts_require_doctor_approval_edits_invalidate_and_sending_is_idempotent(): void
    {
        [$owner,$doctor,$clinic,$patient]=$this->office();
        [$user]=$this->member($doctor,$clinic,'intern',['prescriptions.send']);
        $data=['kind'=>'prescriptions','title'=>'Receta de prueba','patient_id'=>$patient->id,'content'=>['issued_at'=>today()->toDateString(),'diagnosis'=>'Diagnóstico de prueba','items'=>[['medication_name'=>'Producto de prueba','quantity'=>1]]],'submit'=>1];
        $this->actingAs($user)->withSession($this->sessionFor($doctor,$clinic))->postJson('/doctor/office/drafts',$data)->assertOk();
        $draft=DoctorOfficeDraft::firstOrFail();
        $this->assertDatabaseCount('prescriptions',0);
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'approve','version'=>1])->assertForbidden();
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'send','version'=>1])->assertConflict();
        $this->actingAs($owner)->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'approve','version'=>1])->assertOk();
        $this->actingAs($user)->patchJson('/doctor/office/drafts/'.$draft->id,[...$data,'version'=>2])->assertOk();
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'send','version'=>3])->assertConflict();
        $this->actingAs($owner)->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'approve','version'=>3])->assertOk();
        $this->actingAs($user)->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'send','version'=>4])->assertOk();
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'send','version'=>4])->assertOk();
        $this->assertDatabaseCount('prescriptions',1);
        $rx=Prescription::firstOrFail();
        $this->assertSame($owner->id,data_get($rx->metadata,'approved_by'));
        $this->assertSame($user->id,data_get($rx->metadata,'sent_by'));
        Sanctum::actingAs($owner,['mobile']);
        $this->getJson('/api/mobile/v1/doctor/prescriptions')->assertOk()->assertJsonPath('data.items.0.id',$rx->id);
    }

    public function test_returned_document_cannot_be_sent_and_conflicting_edits_are_rejected(): void
    {
        [$owner,$doctor,$clinic,$patient]=$this->office();
        $this->actingAs($owner)->withSession($this->sessionFor($doctor,$clinic))->postJson('/doctor/office/drafts',['kind'=>'clinical','title'=>'Nota','patient_id'=>$patient->id,'content'=>['summary'=>'Borrador privado'],'submit'=>1])->assertOk();
        $draft=DoctorOfficeDraft::first();
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'return','version'=>1,'corrections'=>'Completar signos vitales'])->assertOk();
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'approve','version'=>1])->assertConflict();
        $this->postJson('/doctor/office/drafts/'.$draft->id.'/transition',['action'=>'send','version'=>2])->assertConflict();
        $this->assertDatabaseCount('clinical_records',0);
    }

    public function test_appointments_prevent_duplicates_overlaps_and_foreign_patients(): void
    {
        [, $doctor,$clinic,$patient]=$this->office();
        [$user]=$this->member($doctor,$clinic,'administrative');
        $payload=['patient_id'=>$patient->id,'starts_at'=>now()->addDay()->startOfDay()->addHours(10)->toDateTimeString(),'duration'=>30,'submission_key'=>(string)\Illuminate\Support\Str::uuid()];
        $this->actingAs($user)->withSession($this->sessionFor($doctor,$clinic))->post('/doctor/office/appointments',$payload)->assertRedirect();
        $this->post('/doctor/office/appointments',$payload)->assertRedirect();
        $this->assertDatabaseCount('appointments',1);
        $this->postJson('/doctor/office/appointments',[...$payload,'submission_key'=>(string)\Illuminate\Support\Str::uuid()])->assertUnprocessable();
        [, , ,$other]=$this->office();
        $this->postJson('/doctor/office/appointments',[...$payload,'patient_id'=>$other->id])->assertNotFound();
    }

    public function test_expired_invitation_cannot_be_accepted_and_member_cannot_escalate(): void
    {
        [$owner,$doctor,$clinic]=$this->office();
        $this->actingAs($owner)->withSession($this->sessionFor($doctor,$clinic))->post('/doctor/office/team',['name'=>'Equipo','email'=>'invite@example.test','profile'=>'accounting','clinic_ids'=>[$clinic->id],'permissions'=>['accounting.view'],'confirmed'=>1])->assertRedirect()->assertSessionHas('office_invitation');
        $member=DoctorTeamMember::first();
        $this->assertSame('pending',$member->status);
        $member->update(['invitation_expires_at'=>now()->subMinute()]);
        $link=session('office_invitation');
        $this->get($link)->assertNotFound();
        [$user]=$this->member($doctor,$clinic);
        $this->actingAs($user)->patch('/doctor/office/team/'.$member->id,['permissions'=>['services.send']])->assertForbidden();
    }
}
