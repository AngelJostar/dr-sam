<?php

namespace Tests\Feature\Api\Mobile;

use App\Models\Doctor;
use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\PlatformModule;
use App\Models\ProviderRequest;
use App\Models\User;
use App\Services\Integrations\Cbta\MixtureIntegrationSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PediatricIcuMobileTest extends TestCase
{
    use RefreshDatabase;

    private MedicalUnit $hospital;
    private MedicalUnit $other;
    private Patient $patient;
    private User $user;
    private Doctor $doctor;
    private string $token;
    private string $link;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformModule::where('key', 'pediatric_icu')->update(['enabled' => true]);
        $this->link = (string) Str::uuid();
        $this->hospital = MedicalUnit::create(['name' => 'Hospital móvil QA', 'status' => 'active', 'cbta_npt_external_code' => 'QA-MOBILE', 'cbta_npt_link_id' => $this->link]);
        $this->other = MedicalUnit::create(['name' => 'Otro hospital QA', 'status' => 'active']);
        $this->user = User::create(['name' => 'Médico ficticio', 'username' => 'uci-mobile-qa', 'role' => 'doctor', 'module' => 'doctor', 'status' => 'active']);
        $this->doctor = Doctor::create(['user_id' => $this->user->id, 'full_name' => 'Médico ficticio', 'specialty' => 'Pediatría', 'status' => 'active',
            'professional_license' => 'QA-CEDULA', 'medical_unit_id' => $this->hospital->id]);
        PediatricIcuAccess::create(['user_id' => $this->user->id, 'medical_unit_id' => $this->hospital->id, 'profile' => 'operator', 'active' => true]);
        $this->patient = Patient::create(['full_name' => 'Paciente ficticio', 'birth_date' => today()->subYears(5), 'sex' => 'female', 'status' => 'active',
            'metadata' => ['medical_unit_id' => $this->hospital->id]]);
        $this->token = $this->user->createToken('QA', ['mobile:access', 'role:doctor'])->plainTextToken;
    }

    public function test_npt_uses_the_hospital_link_and_same_order_for_mobile_and_web(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'test-scoped', 'cbta.token' => 'test-legacy']);
        $this->fakeCentral();
        $this->withToken($this->token)->getJson($this->url('npt/catalog'))->assertOk()
            ->assertJsonPath('data.items.0.capture_units.INF.0', 'g/Kg');
        $this->getJson($this->url('npt/patients'))->assertOk()->assertJsonPath('data.patients.0.id', $this->patient->id);
        $body = $this->payload();
        $first = $this->withHeader('Idempotency-Key', 'mobile-icu-npt-001')->postJson($this->url('npt/requests'), $body)
            ->assertCreated()->assertJsonPath('data.request.integration.status_label', 'Pendiente de envío');
        $order = ProviderRequest::sole();
        $this->assertSame($first->json('data.request.id'), $order->id);
        $this->assertSame('pediatric_icu', $order->payload['source']);
        $this->assertSame($this->hospital->id, $order->medical_unit_id);
        $this->withHeader('Idempotency-Key', 'mobile-icu-npt-001')->postJson($this->url('npt/requests'), $body)
            ->assertOk()->assertJsonPath('data.request.id', $order->id);
        $this->postJson($this->url('npt/requests'), array_replace($body, ['bed' => 'Cambio no autorizado']))
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
        $this->assertDatabaseCount('provider_requests', 1);
        $integration = $order->mixtureIntegration->fresh();
        $this->assertSame('REMOTE-QA-1', $integration->cbta_request_id);
        Http::assertSent(fn ($request) => $request->url() === 'http://central.test/api/internal/v1/mixture-requests'
            && $request->hasHeader('X-Klini-Npt-Link', $this->link) && $request->hasHeader('Authorization', 'Bearer test-scoped')
            && $request['medical_unit_code'] === 'QA-MOBILE' && $request['external_id'] === $order->external_id);
        app(MixtureIntegrationSyncService::class)->sync($integration);
        $this->getJson($this->url('npt/requests/'.$order->id))->assertOk()
            ->assertJsonPath('data.request.status_label', 'Preparada')->assertJsonPath('data.request.integration.request_id', 'REMOTE-QA-1');
        $this->getJson($this->url('npt/requests'))->assertOk()->assertJsonPath('data.requests.0.folio', $order->external_id);
        $web = User::create(['role' => 'superadmin', 'status' => 'active', 'name' => 'Admin QA', 'username' => 'uci-web-qa']);
        $this->actingAs($web)->get(route('pediatric-icu.dashboard', ['unit' => $this->hospital->id, 'service' => 'npt']))
            ->assertOk()->assertSee($order->external_id)->assertSee('Preparada');

        // "En ruta" y "En ajuste" llegan desde la central igual que los demás estados.
        foreach ([
            ['En ruta', 'route', ['status' => 'in_route']],
            ['En ajuste', 'adjustment', ['status' => 'pending', 'status_details' => ['adjustment_pending' => true]]],
            ['Pendiente', 'pending', ['status' => 'pending', 'status_details' => ['adjustment_pending' => false]]],
        ] as [$label, $filter, $state]) {
            $this->central = $state;
            app(MixtureIntegrationSyncService::class)->sync($integration->fresh());
            $this->assertSame($label, \App\Support\OncologyMixtureBoard::statusLabel($order->fresh()));
            $this->assertSame(1, app(\App\Services\PediatricIcu\OrderBoard::class)->filtered(ProviderRequest::query(), $filter)->count(), $filter);
        }
    }

    public function test_local_services_are_hospital_scoped_and_never_contact_mezclaspro(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $outside = Patient::create(['full_name' => 'Paciente externo QA', 'birth_date' => today()->subYears(6), 'status' => 'active',
            'metadata' => ['medical_unit_id' => $this->other->id]]);
        // UCI permission by itself is not a medical affiliation.
        PediatricIcuAccess::create(['user_id' => $this->user->id, 'medical_unit_id' => $this->other->id, 'profile' => 'operator', 'active' => true]);
        $body = ['patient_id' => $this->patient->id, 'reason' => 'Prueba aislada', 'delivery_at' => now()->addHours(4)->format('Y-m-d\TH:i')];
        $this->withToken($this->token)->getJson('/api/mobile/v1/doctor/uci/hospitals')->assertOk()->assertJsonCount(1, 'data.hospitals');
        $this->withHeader('Idempotency-Key', 'mobile-icu-other-001')->postJson($this->url('lab/requests', $this->other), $body)->assertNotFound();
        $this->postJson($this->url('lab/requests'), array_replace($body, ['patient_id' => $outside->id]))->assertNotFound();
        foreach (['nitric', 'biomed', 'lab'] as $service) {
            $this->withHeader('Idempotency-Key', 'mobile-icu-local-'.$service)->postJson($this->url($service.'/requests'), $body)
                ->assertCreated()->assertJsonPath('data.request.service', $service)->assertJsonPath('data.request.integration', null);
        }
        $this->assertDatabaseCount('provider_requests', 3);
        $this->assertDatabaseCount('mixture_integrations', 0);
        $this->getJson($this->url('lab/requests'))->assertOk()->assertJsonCount(1, 'data.requests');
        $id = ProviderRequest::where('request_type', 'lab')->value('id');
        $this->getJson($this->url('nitric/requests/'.$id))->assertNotFound();

        // The general list tells the app where each UCI request lives, and leaves other records as before.
        $legacy = ProviderRequest::create(['external_id' => 'NPT-HIST-QA', 'patient_id' => $this->patient->id, 'medical_unit_id' => $this->hospital->id,
            'request_type' => 'npt', 'status' => 'requested', 'requested_at' => now()->subDay(), 'payload' => ['doctor_id' => $this->doctor->id]]);
        $list = collect($this->getJson('/api/mobile/v1/doctor/requests')->assertOk()->assertJsonCount(4, 'data.items')->json('data.items'))->keyBy('id');
        $this->assertSame('pediatric_icu', $list[$id]['source']);
        $this->assertSame($this->hospital->id, $list[$id]['hospital_id']);
        $this->assertNull($list[$legacy->id]['source']);
        $this->assertNull($list[$legacy->id]['hospital_id']);
        PediatricIcuAccess::where('user_id', $this->user->id)->where('medical_unit_id', $this->hospital->id)->update(['profile' => 'read']);
        $this->withHeader('Idempotency-Key', 'mobile-icu-no-write')->postJson($this->url('lab/requests'), $body)->assertForbidden();
        $this->getJson($this->url('lab/requests/'.$id))->assertOk();
        PediatricIcuAccess::where('user_id', $this->user->id)->where('medical_unit_id', $this->hospital->id)->update(['active' => false]);
        $this->getJson('/api/mobile/v1/doctor/requests')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $legacy->id);
        Http::assertNothingSent();
    }

    public function test_npt_review_is_required_and_hospital_without_link_never_dispatches(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'test-scoped']);
        $this->fakeCentral('advisory');
        $body = $this->payload();
        $first = $this->withToken($this->token)->withHeader('Idempotency-Key', 'mobile-icu-advisory-001')
            ->postJson($this->url('npt/requests'), $body)->assertOk()->assertJsonPath('data.review.status', 'advisory');
        $this->assertDatabaseCount('provider_requests', 0);
        $this->assertNotEmpty($first->json('data.review.receipt'));
        $this->withHeader('Idempotency-Key', 'mobile-icu-advisory-002')->postJson($this->url('npt/requests'), $body + [
            'review_receipt' => $first->json('data.review.receipt'), 'review_acknowledged' => true, 'review_testimony' => 'Confirmación ficticia QA',
        ])->assertCreated();
        $this->assertTrue(ProviderRequest::sole()->mixtureIntegration->metadata['assisted_review_acknowledged']);
        $this->hospital->update(['cbta_npt_link_id' => null]);
        $this->withHeader('Idempotency-Key', 'mobile-icu-no-hospital-link')->postJson($this->url('npt/requests'), $body)
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
        $this->assertDatabaseCount('provider_requests', 1);
    }

    public function test_new_patients_and_partial_drafts_stay_in_the_doctors_hospital(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $body = ['first_name' => 'Ana', 'last_name' => 'Prueba', 'birth_date' => today()->subYears(3)->toDateString(), 'sex' => 'female'];
        $id = $this->withToken($this->token)->postJson($this->url('npt/patients'), $body)->assertCreated()->json('data.patient.id');
        $this->postJson($this->url('npt/patients'), $body)->assertOk()->assertJsonPath('data.patient.id', $id);
        $this->assertSame($this->hospital->id, Patient::findOrFail($id)->metadata['medical_unit_id']);
        $this->postJson($this->url('npt/patients'), array_replace($body, ['birth_date' => today()->subYears(40)->toDateString()]))->assertUnprocessable();
        $this->postJson($this->url('npt/patients', $this->other), $body)->assertNotFound();

        $capture = ['patient' => ['id' => null, 'first_name' => 'Ana'], 'fields' => ['weight' => ''], 'components' => [], 'mode' => 'INF', 'step' => 0];
        $draft = $this->postJson($this->url('npt/drafts'), ['capture' => $capture])->assertCreated()->json('data.draft.id');
        $this->putJson($this->url('npt/drafts/'.$draft), ['capture' => array_replace($capture, ['step' => 2])])->assertOk();
        $this->getJson($this->url('npt/drafts'))->assertOk()->assertJsonCount(1, 'data.drafts')->assertJsonPath('data.drafts.0.capture.step', 2);
        $this->assertStringNotContainsString('Ana', (string) DB::table('mobile_icu_drafts')->value('payload'));

        $peer = User::create(['name' => 'Otro médico', 'username' => 'uci-peer-qa', 'role' => 'doctor', 'module' => 'doctor', 'status' => 'active']);
        Doctor::create(['user_id' => $peer->id, 'full_name' => 'Otro médico', 'specialty' => 'Pediatría', 'status' => 'active', 'medical_unit_id' => $this->hospital->id]);
        PediatricIcuAccess::create(['user_id' => $peer->id, 'medical_unit_id' => $this->hospital->id, 'profile' => 'operator', 'active' => true]);
        $this->app['auth']->forgetGuards();
        $this->withToken($peer->createToken('QA', ['mobile:access', 'role:doctor'])->plainTextToken);
        $this->getJson($this->url('npt/drafts'))->assertOk()->assertJsonCount(0, 'data.drafts');
        $this->deleteJson($this->url('npt/drafts/'.$draft))->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->deleteJson($this->url('npt/drafts/'.$draft))->assertOk();
        $this->assertDatabaseCount('mobile_icu_drafts', 0);
        $this->assertDatabaseCount('provider_requests', 0);
        Http::assertNothingSent();
    }

    private function payload(): array
    {
        return [
            'patient_id' => $this->patient->id, 'clinical_service' => 'UCI Pediátrica', 'weight' => '10',
            'route' => 'Central', 'infusion_set' => 'No', 'infusion_hours' => '12', 'total_volume' => '120',
            'npt_mode' => 'INF', 'delivery_at' => now()->addHours(5)->format('Y-m-d\TH:i'), 'catalog_version' => 'qa-v1',
            'products' => [['key' => hash('sha256', 'P-QA|A'), 'quantity' => '1.5', 'unit' => 'g/Kg']],
            'doctor_name' => 'No se debe usar este valor del cliente',
        ];
    }

    private array $central = ['status' => 'preparing'];

    private function fakeCentral(string $status = 'no_blockers'): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/QA-MOBILE/catalogs/npt' => Http::response(['data' => ['catalog_version' => 'qa-v1', 'items' => [[
                'product_code' => 'P-QA', 'presentation_code' => 'A', 'generic_name' => 'Componente ficticio',
                'capture_units' => ['INF' => ['g/Kg', 'ml'], 'ADULT' => ['g/día', 'ml']],
            ]]]]),
            '*/mixture-requests/prevalidate' => Http::response(['data' => [
                'valid' => true, 'items' => [], 'errors' => [], 'catalog_version' => 'qa-v1',
                'clinical_rules' => ['evaluated' => true, 'npt_mode' => 'INF'],
                'assisted_review' => ['status' => $status, 'agent_completed' => true,
                    'findings' => $status === 'advisory' ? [['severity' => 'advisory', 'message' => 'Advertencia ficticia']] : []],
            ]]),
            '*/mixture-requests' => Http::response(['data' => ['request_id' => 'REMOTE-QA-1', 'status' => 'received']], 201),
            '*/mixture-requests/REMOTE-QA-1' => fn () => Http::response(['data' => ['request_id' => 'REMOTE-QA-1'] + $this->central]),
        ]);
    }

    private function url(string $suffix, ?MedicalUnit $unit = null): string
    {
        return '/api/mobile/v1/doctor/uci/hospitals/'.($unit ?? $this->hospital)->id.'/'.$suffix;
    }
}
