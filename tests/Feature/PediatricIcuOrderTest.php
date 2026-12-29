<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\PediatricIcuQuote;
use App\Models\ProviderRequest;
use App\Models\User;
use App\Services\Integrations\Cbta\MixtureIntegrationSyncService;
use App\Support\MixtureAuthorizationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PediatricIcuOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;
    private MedicalUnit $unit;
    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->superadmin = User::create(['role' => 'superadmin', 'username' => 'icu.test', 'name' => 'Centro', 'status' => 'active']);
        $this->actingAs($this->superadmin);
        $this->unit = MedicalUnit::create(['name' => 'Hospital prueba', 'cbta_external_code' => 'UNIT01']);
        $this->patient = Patient::create([
            'full_name' => 'Paciente pediátrico', 'birth_date' => today()->subMonths(3),
            'metadata' => ['medical_unit_id' => $this->unit->id],
        ]);
        config(['cbta.base_url' => 'http://central.test', 'cbta.token' => 'test']);
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::response($this->validReview()),
            '*/mixture-requests' => fn ($request) => Http::response([
                'data' => ['request_id' => 'MP-'.$request['local_external_id'], 'status' => 'pending'],
            ], 201),
        ]);
    }

    private function payload(): array
    {
        return [
            'unit' => $this->unit->id, 'patient_id' => $this->patient->id, 'mode' => 'order',
            'weight' => '0.950', 'clinical_service' => 'UCI Pediátrica', 'route' => 'Central',
            'npt_mode' => 'INF',
            'total_volume' => '50', 'infusion_hours' => '1', 'infusion_set' => 'No',
            'delivery_at' => now()->addHours(4)->format('Y-m-d\TH:i'),
            'doctor_name' => 'Responsable de prueba', 'professional_license' => 'PRUEBA',
            'catalog_version' => 'v1', 'products' => [['key' => hash('sha256', 'NPT1|A'), 'quantity' => '1.2', 'unit' => 'ml']],
        ];
    }

    private function catalogResponse(): array
    {
        return ['data' => ['catalog_version' => 'v1', 'items' => [
            ['generic_name' => 'Solución glucosada al 50%', 'presentation_code' => 'A', 'product_code' => 'NPT1',
                'capture_units' => ['INF' => ['g/Kg', 'ml'], 'ADULT' => ['g/día', 'ml']]],
        ]]];
    }

    private function validReview(string $status = 'no_blockers', array $findings = [], bool $completed = true): array
    {
        return ['data' => [
            'valid' => true, 'catalog_version' => 'v1', 'items' => [], 'errors' => [],
            'clinical_rules' => ['evaluated' => true, 'npt_mode' => 'INF'],
            'assisted_review' => ['status' => $status, 'agent_completed' => $completed, 'findings' => $findings],
        ]];
    }

    private function url(string $name, array $more = []): string
    {
        return route('pediatric-icu.'.$name, $more + ['unit' => $this->unit->id]);
    }

    private function operator(string $profile): User
    {
        $user = User::create(['name' => 'Cuenta', 'username' => $profile, 'role' => 'operational', 'status' => 'active']);
        PediatricIcuAccess::create(['profile' => $profile, 'active' => true, 'user_id' => $user->id, 'medical_unit_id' => $this->unit->id]);

        return $user;
    }

    public function test_directory_shows_and_searches_the_patients_klini_number_within_the_hospital(): void
    {
        $other = MedicalUnit::create(['name' => 'Otro hospital']);
        $numbers = [];
        foreach ([$this->unit, $other] as $hospital) {
            $member = User::create([
                'name' => 'Paciente con cuenta', 'username' => 'cuenta.uci.'.$hospital->id,
                'role' => 'patient', 'status' => 'active', 'account_category' => User::CATEGORY_KLINI,
            ]);
            $member->assignKliniMemberId();
            Patient::create([
                'user_id' => $member->id, 'full_name' => 'Paciente de '.$hospital->name, 'birth_date' => today()->subYear(),
                'metadata' => ['medical_unit_id' => $hospital->id, 'registration' => 'REG-'.$hospital->id],
            ]);
            $numbers[$hospital->id] = $member->klini_member_id;
        }

        $this->actingAs($this->operator('operator'));
        $this->get($this->url('patients'))->assertOk()
            ->assertViewHas('counts', ['all' => 2, 'linked' => 1, 'unlinked' => 1])
            ->assertSeeInOrder(['Paciente', 'Registro', 'Nacimiento', 'Solicitudes', 'Usuario Klini'])
            ->assertSee('<td>'.$numbers[$this->unit->id].'</td>', false)->assertSee('<td>—</td>', false)
            ->assertDontSee('cuenta.uci.')->assertDontSee($numbers[$other->id]);
        $this->get($this->url('patients', ['q' => $numbers[$this->unit->id]]))->assertOk()
            ->assertViewHas('counts', ['all' => 1, 'linked' => 1, 'unlinked' => 0])
            ->assertSee('Paciente de Hospital prueba')->assertDontSee('Paciente pediátrico');
        $this->get($this->url('patients', ['q' => $numbers[$other->id]]))->assertOk()
            ->assertViewHas('counts', ['all' => 0, 'linked' => 0, 'unlinked' => 0])
            ->assertSee('colspan="5"', false)->assertSee('No hay pacientes para esta selección.')
            ->assertDontSee('Paciente de Otro hospital');
        $this->patient->update(['user_id' => $this->superadmin->id]);
        $this->get($this->url('patients', ['link' => 'linked']))->assertOk()
            ->assertViewHas('counts', ['all' => 2, 'linked' => 1, 'unlinked' => 1])
            ->assertSee('Paciente de Hospital prueba')->assertDontSee('Paciente pediátrico');
        $this->get($this->url('patients', ['link' => 'unlinked']))->assertOk()
            ->assertViewHas('patients', fn ($rows) => $rows->total() === 1 && $rows->sole()->is($this->patient));
        $this->get($this->url('patients', ['link' => 'other']))->assertSessionHasErrors('link');
    }

    public function test_access_scoping_registration_status_board_and_duplicate_confirmation(): void
    {
        $other = MedicalUnit::create(['name' => 'Otro hospital']);
        $foreign = Patient::create(['full_name' => 'Ajeno', 'birth_date' => today(), 'metadata' => ['medical_unit_id' => $other->id]]);
        $this->actingAs($this->operator('operator'));
        $this->get($this->url('dashboard'))->assertOk()->assertSee('Nueva solicitud')->assertDontSee('Otro hospital');
        $this->get($this->url('create'))->assertOk()->assertSee('Paciente pediátrico')->assertDontSee('Ajeno');
        $this->get($this->url('patients'))->assertOk()->assertSee('Paciente pediátrico')->assertDontSee('Ajeno');
        $this->get($this->url('dashboard', ['unit' => $other->id]))->assertForbidden();
        $this->post($this->url('store'), ['patient_id' => $foreign->id] + $this->payload())->assertNotFound();
        $this->post($this->url('store'), $this->payload())->assertSessionHasNoErrors()->assertRedirect();
        $order = ProviderRequest::sole();
        $this->assertNull($order->provider_id);
        $this->assertSame('Pediatrica', $order->payload['clinical_format']['npt_type']);
        $this->assertFalse(MixtureAuthorizationPolicy::allApproved($order->payload, 'npt'));
        $this->assertSame('requested', $order->statusEvents()->sole()->status);
        $this->get($this->url('show', ['order' => $order->id]))->assertOk()->assertSee($order->external_id)->assertSee('Mensajes');
        $this->get($this->url('dashboard', ['q' => $order->external_id]))->assertOk()->assertSee('Paciente pediátrico');
        $this->get($this->url('dashboard', ['state' => 'delivered']))->assertOk()->assertDontSee($order->external_id);
        $this->assertStringContainsString($order->external_id, $this->get($this->url('export'))->assertOk()->streamedContent());
        $this->post($this->url('store'), $this->payload())->assertSessionHasErrors('duplicate');
        $this->post($this->url('store'), ['confirm_duplicate' => '1'] + $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('provider_requests', 2);
        $this->actingAs($this->operator('read'))->get($this->url('dashboard'))->assertOk()->assertDontSee('Nueva solicitud');
        $this->post($this->url('store'), $this->payload())->assertForbidden();
        $this->post($this->url('cancel', ['order' => $order->id]), ['reason' => 'Prueba'])->assertForbidden();
    }

    public function test_registration_and_input_validation_reject_invalid_clinical_data(): void
    {
        $person = ['first_name' => 'Nuevo', 'last_name' => 'Paciente', 'sex' => 'male'];
        foreach ([today()->addDay()->toDateString(), today()->subYears(18)->toDateString()] as $invalid) {
            $this->post($this->url('patients.store'), $person + ['birth_date' => $invalid])->assertSessionHasErrors('birth_date');
        }
        $this->post($this->url('patients.store'), $person + ['birth_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('patients', ['full_name' => 'Nuevo Paciente']);
        $product = $this->payload()['products'][0];
        foreach ([
            ['weight' => '-1'], ['infusion_rate' => 1], ['infusion_hours' => ''], ['overfill' => '-1'],
            ['total_volume' => '1'], ['delivery_at' => now()->addMinutes(209)->format('Y-m-d\TH:i')],
            ['products' => [$product, $product]], ['products' => [['quantity' => -1] + $product]],
            ['products' => [['key' => 'not_in_catalog'] + $product]], ['products' => [['unit' => 'mg'] + $product]],
        ] as $invalid) {
            $this->post($this->url('store'), $invalid + $this->payload())->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('provider_requests', 0);
    }

    public function test_approved_quote_converts_once_and_cannot_be_repriced_or_changed_in_the_form(): void
    {
        $this->post($this->url('store'), ['mode' => 'quote'] + $this->payload())->assertSessionHasNoErrors();
        $quote = PediatricIcuQuote::sole();
        $this->assertDatabaseCount('provider_requests', 0);
        $conversion = ['quote' => $quote->id] + $this->payload();
        $this->post($this->url('store'), $conversion)->assertNotFound();
        $quote->update(['status' => 'approved', 'total_cents' => 10250]);
        $this->get($this->url('create', ['quote' => $quote->id]))->assertOk()->assertSee($quote->folio);
        $this->post($this->url('store'), ['weight' => '2'] + $conversion)->assertSessionHasErrors('quote');
        $this->post($this->url('store'), ['total_cents' => 2] + $conversion)->assertSessionHasNoErrors()->assertRedirect();
        $order = ProviderRequest::sole();
        $this->assertSame(10250, $order->payload['quotation']['total_cents']);
        $this->assertSame($order->id, $quote->fresh()->provider_request_id);
        $this->post($this->url('store'), $conversion)->assertNotFound();
    }

    public function test_conversation_adjustment_and_cancellation_are_scoped_and_audited(): void
    {
        $order = $this->legacyOrder();
        $params = ['order' => $order->id];
        $this->post($this->url('message', $params), ['type' => 'adjustment', 'body' => 'Revisar registro'])->assertSessionHasNoErrors();
        $entry = $order->interactions()->sole();
        $decision = $this->url('resolve', $params + ['interaction' => $entry->id]);
        $this->assertTrue($order->fresh()->payload['adjustment_hold']);
        $this->post($decision, ['decision' => 'approved', 'resolution' => 'Sí'])->assertForbidden();
        $this->actingAs($this->operator('operator'));
        $this->post($decision, ['decision' => 'approved', 'resolution' => 'Sí'])->assertSessionHasNoErrors();
        $this->assertFalse($order->fresh()->payload['adjustment_hold']);
        $this->post($decision, ['decision' => 'rejected', 'resolution' => 'Otra'])->assertSessionHasErrors('decision');
        $this->post($this->url('message', $params), ['type' => 'message', 'body' => 'Prueba del mensaje'])->assertSessionHasNoErrors();
        $this->get($this->url('show', $params))->assertOk()->assertSee('Prueba del mensaje')->assertSee('Revisar registro');
        $this->post($this->url('cancel', $params), ['reason' => 'Prueba'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'pediatric_icu.cancelled']);
    }

    public function test_a_versioned_proposal_requires_hospital_acceptance_and_final_confirmation(): void
    {
        $order = $this->legacyOrder();
        $params = ['order' => $order->id];
        $proposal = ['type' => 'adjustment', 'body' => 'Ajuste de prueba', 'quantities' => ['2.3'], 'total_volume' => '55'];
        $this->post($this->url('message', $params), ['total_volume' => '1'] + $proposal)->assertSessionHasErrors('quantities');
        $this->post($this->url('message', $params), $proposal)->assertSessionHasNoErrors();
        $params['interaction'] = $order->interactions()->sole()->id;
        $this->post($this->url('apply', $params))->assertSessionHasErrors('adjustment');
        $this->patch(route('operational.provider-requests.authorizations.update', $order), [
            'authorization' => 'nursing', 'operating_area' => 'nursing', 'status' => 'approved',
        ])->assertUnprocessable();
        $this->actingAs($this->operator('operator'));
        $this->get($this->url('dashboard', ['state' => 'adjustment']))->assertOk()->assertSee('1 sin leer');
        $this->get($this->url('show', ['order' => $order->id]))->assertOk()->assertSee('2.3');
        $this->get($this->url('dashboard'))->assertOk()->assertDontSee('1 sin leer');
        $this->post($this->url('resolve', $params), ['decision' => 'approved', 'resolution' => 'Revisado'])->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->payload['adjustment_hold']);
        $this->assertSame('1.2', $order->fresh()->payload['clinical_format']['products'][0]['quantity']);
        $this->post($this->url('apply', $params))->assertForbidden();
        $this->actingAs($this->superadmin)->post($this->url('apply', $params))->assertSessionHasNoErrors();
        $this->assertFalse($order->fresh()->payload['adjustment_hold']);
        $this->assertSame('2.3', $order->fresh()->payload['clinical_format']['products'][0]['quantity']);
        $this->assertSame('1.2', $order->fresh()->payload['adjustments'][$params['interaction']]['before']['products'][0]['quantity']);
        $this->get(route('operational.dashboard', ['unit' => $this->unit->id, 'section' => 'history', 'area' => 'nursing', 'detail_request' => $order->id]))
            ->assertOk()->assertSee('Solución glucosada al 50%')->assertSee('2.3');
        $this->post($this->url('apply', $params))->assertSessionHasErrors('adjustment');
    }

    public function test_offline_draft_is_private_and_cannot_bypass_the_central_catalog(): void
    {
        $this->unit->update(['cbta_external_code' => 'OFFLINE']);
        config(['cbta.base_url' => '', 'cbta.token' => '']);
        $this->get($this->url('create'))->assertOk()->assertSee('Guardar borrador')->assertDontSee('Registrar solicitud');
        $this->get($this->url('create', ['local_draft' => 1]))->assertOk()->assertSee('Captura sin conexión a la central.');
        $this->post($this->url('patients.store'), [
            'first_name' => 'Paciente', 'last_name' => 'Nuevo', 'birth_date' => today()->toDateString(), 'local_draft' => '1',
        ])->assertRedirectContains('local_draft=1');
        $payload = [
            'catalog_version' => 'local', 'products' => [['key' => 'glucose_50', 'quantity' => '1.2', 'unit' => 'ml']],
        ] + $this->payload();
        $this->post($this->url('store'), ['save_draft' => '1'] + $payload)->assertSessionHasNoErrors();
        $draft = \App\Models\PediatricNutritionDraft::sole();
        $this->assertStringNotContainsString('glucose_50', $draft->getRawOriginal('payload'));
        $this->get($this->url('dashboard'))->assertOk()->assertSee('Mis borradores');
        $this->get($this->url('create', ['draft' => $draft->id]))->assertOk()->assertSee('Responsable de prueba');
        $resume = ['draft' => $draft->id, 'version' => 1] + $payload;
        $this->post($this->url('store'), $resume)->assertSessionHasErrors('catalog_version');
        $this->assertDatabaseCount('provider_requests', 0);
        $this->actingAs($this->operator('operator'))->get($this->url('create', ['draft' => $draft->id]))->assertNotFound();
        $this->actingAs($this->superadmin);
        $this->post($this->url('store'), ['save_draft' => '1'] + $resume)->assertSessionHasNoErrors();
        $this->post($this->url('store'), ['save_draft' => '1'] + $resume)->assertSessionHasErrors('draft');
        $this->unit->update(['cbta_external_code' => null]);
        $this->post($this->url('store'), ['version' => 2] + $resume)->assertSessionHasErrors('review');
        $this->assertNull($draft->fresh()->submitted_at);
        $this->unit->update(['cbta_external_code' => 'UNIT01']);
        config(['cbta.base_url' => 'http://central.test', 'cbta.token' => 'test']);
        $this->post($this->url('store'), ['draft' => $draft->id, 'version' => 2] + $this->payload())->assertSessionHasNoErrors();
        $this->assertNotNull($draft->fresh()->submitted_at);
        $this->get($this->url('create', ['draft' => $draft->id]))->assertNotFound();
        $this->assertDatabaseCount('provider_requests', 1);
    }

    public function test_linked_catalog_requires_prevalidation_and_dispatches_without_local_approval(): void
    {
        $this->unit->update(['cbta_external_code' => 'UNIT01']);
        config(['cbta.base_url' => 'http://central.test', 'cbta.token' => 'test']);
        $catalog = ['catalog_version' => 'v1', 'items' => [
            ['generic_name' => 'Producto prueba', 'presentation_code' => 'A', 'category' => 'Aditivos', 'product_code' => 'NPT1',
                'capture_units' => ['INF' => ['ml']]],
            ['generic_name' => 'Producto adulto', 'presentation_code' => 'B', 'product_code' => 'NPT2'],
        ]];
        $prevalidated = ['data' => ['valid' => true, 'catalog_version' => 'v1', 'items' => [['valid' => true]], 'errors' => [],
            'clinical_rules' => ['evaluated' => true, 'npt_mode' => 'INF', 'findings' => [['severity' => 'information', 'message' => 'Nota informativa de prueba']]]]];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            '*/catalogs/npt' => Http::response(['data' => $catalog]),
            '*/prevalidate' => Http::sequence()
                ->push(['data' => ['valid' => false, 'catalog_version' => 'v1', 'items' => [], 'errors' => [
                    ['path' => 'items.0', 'message' => 'Existencia insuficiente.'],
                    ['path' => 'npt.eva_bag', 'message' => 'No hay Bolsa EVA.'],
                ]]])
                ->push(['data' => ['valid' => false, 'catalog_version' => 'v1', 'items' => [], 'errors' => [
                    ['path' => 'infusion_set', 'message' => 'No hay equipo de infusión disponible.'],
                    ['path' => 'total_volume', 'message' => 'Bloqueo clínico de prueba.', 'suggestion' => 'Orientación ficticia del motor.'],
                ]]])
                ->push(array_replace_recursive($prevalidated, $this->validReview()))
                ->push($prevalidated),
            '*/mixture-requests' => Http::response(['data' => ['request_id' => 'MP-NPT-01', 'status' => 'materialized']], 201),
            '*/mixture-requests/MP-NPT-01' => Http::response(['data' => ['request_id' => 'MP-NPT-01', 'status' => 'preparing']]),
        ]);
        $this->get($this->url('create'))->assertOk()->assertSee('Producto prueba')->assertDontSee('Producto adulto');
        $data = $this->payload();
        $data['products'][0]['key'] = hash('sha256', 'NPT1|A');
        $data['catalog_version'] = 'v1';
        $this->post($this->url('store'), $data)->assertSessionHasErrors([
            'products.0.key' => 'Producto prueba: Existencia insuficiente.',
            'products' => 'No hay Bolsa EVA.',
        ]);
        $this->assertDatabaseCount('provider_requests', 0);
        $this->from($this->url('create'))->post($this->url('store'), $data)->assertSessionHasErrors([
            'infusion_set' => 'No hay equipo de infusión disponible.',
            'total_volume' => 'Bloqueo clínico de prueba.',
        ]);
        $this->assertDatabaseCount('provider_requests', 0);
        $this->get($this->url('create'))->assertOk()
            ->assertSee('Bloqueo clínico de prueba.')
            ->assertSee('Recomendación de MezclasPro: Orientación ficticia del motor.');
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/mixture-requests'));
        $this->post($this->url('store'), $data)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Solicitud registrada y recibida en MezclasPro.');
        $order = ProviderRequest::sole();
        $integration = $order->mixtureIntegration;
        $this->assertSame([], $order->payload['authorization_requirements']);
        $this->assertSame([], $order->payload['authorizations']);
        $this->assertSame('synced', $integration->sync_status);
        $this->assertSame('MP-NPT-01', $integration->cbta_request_id);
        $this->get($this->url('show', ['order' => $order->id]))->assertSee('Sin bloqueos reportados')
            ->assertDontSee('Nota informativa de prueba')->assertDontSee('Autorizaciones e historial');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/prevalidate')
            && data_get($r->data(), 'pediatric_format.birth_date') === $this->patient->birth_date->toDateString()
            && data_get($r->data(), 'review_context.requested') === true
            && ! array_key_exists('clinical_indication', $r->data()['review_context']));
        $authorization = route('operational.provider-requests.authorizations.update', $order);
        $this->from($this->url('show', ['order' => $order->id]))
            ->patch($authorization, ['authorization' => 'nursing', 'status' => 'approved'])->assertUnprocessable();
        $this->patch(route('operational.provider-requests.status', $order), [
            'status' => 'accepted', 'provider_name' => 'Prodifem',
        ])->assertUnprocessable();
        $service = app(MixtureIntegrationSyncService::class);

        $sent = Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/mixture-requests'));
        $this->assertCount(1, $sent);
        $body = $sent->first()[0]->data();
        $this->assertSame('Pediatrica', data_get($body, 'clinical.format.npt_type'));
        $this->assertSame('UNIT01', $body['medical_unit_code']);
        $this->assertSame('DRSAM-PATIENT-'.$this->patient->id, data_get($body, 'patient.external_id'));
        $this->assertSame($integration->local_external_id, $body['local_external_id']);
        $this->assertSame('A', $body['items'][0]['presentation_code']);

        $this->assertTrue($service->sync($integration->fresh()));
        $this->assertSame('preparing', $order->refresh()->status);
        $this->get($this->url('show', ['order' => $order->id]))->assertOk()->assertSee('MP-NPT-01')->assertSee('Preparada');
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/mixture-requests')));
    }

    public function test_assisted_preview_does_not_create_a_request_or_send_patient_identifiers(): void
    {
        $this->unit->update(['cbta_external_code' => 'UNIT01']);
        config(['cbta.base_url' => 'http://central.test', 'cbta.token' => 'test']);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            '*/catalogs/npt' => Http::response(['data' => ['catalog_version' => 'v1', 'items' => [
                ['generic_name' => 'Producto prueba', 'presentation_code' => 'A', 'product_code' => 'NPT1', 'capture_units' => ['INF' => ['ml']]],
            ]]]),
            '*/prevalidate' => Http::response(['data' => [
                'valid' => true, 'catalog_version' => 'v1', 'items' => [], 'errors' => [],
                'clinical_rules' => ['evaluated' => true, 'npt_mode' => 'INF'],
                'assisted_review' => ['status' => 'needs_review', 'agent_completed' => true, 'findings' => [['message' => 'Revisión ficticia']]],
            ]]),
        ]);
        $data = $this->payload();
        $data['products'][0]['key'] = hash('sha256', 'NPT1|A');
        $data['catalog_version'] = 'v1';
        $this->from($this->url('create'))->post($this->url('store'), $data + [
            'preview_review' => '1', 'review_indication' => 'Contexto sintético',
        ])->assertSessionHasNoErrors()->assertSessionHas('pediatric_review.status', 'needs_review');
        $this->get($this->url('create'))->assertOk()->assertSee('Revisión ficticia');
        $this->from($this->url('create'))->post($this->url('store'), $data + ['preview_review' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('pediatric_review.status', 'needs_review');
        $this->assertDatabaseCount('provider_requests', 0);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/prevalidate')
            && data_get($r->data(), 'review_context.clinical_indication') === 'Contexto sintético'
            && ! isset($r->data()['patient_id'], $r->data()['patient']));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/mixture-requests'));
    }

    public function test_registration_fails_closed_when_review_is_unavailable_or_does_not_clear_the_capture(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $missing = $this->validReview();
        unset($missing['data']['assisted_review']);
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::sequence()
                ->pushStatus(503)
                ->push($missing)
                ->push($this->validReview('no_blockers', [], false))
                ->push($this->validReview('blocked', [['message' => 'Bloqueo ficticio']]))
                ->push($this->validReview('needs_review'))
                ->push($this->validReview('authorization_required')),
        ]);
        foreach (range(1, 2) as $attempt) {
            $this->from($this->url('create'))->post($this->url('store'), $this->payload())->assertSessionHasErrors('review');
        }
        foreach (['no_blockers', 'blocked', 'needs_review', 'authorization_required'] as $status) {
            $this->from($this->url('create'))->post($this->url('store'), [
                'review_acknowledged' => '1', 'review_testimony' => 'Testimonio ficticio',
            ] + $this->payload())
                ->assertSessionHasNoErrors()->assertSessionHas('pediatric_review.status', $status)
                ->assertSessionMissing('pediatric_review.receipt');
        }
        $this->assertDatabaseCount('provider_requests', 0);
    }

    public function test_advisory_requires_acknowledgement_bound_to_the_unchanged_submission(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $advisory = $this->validReview('advisory', [['message' => 'Hallazgo ficticio', 'suggestion' => 'Sugerencia ficticia']]);
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::response($advisory),
            '*/mixture-requests' => Http::response(['data' => ['request_id' => 'MP-ADVISORY', 'status' => 'pending']], 201),
        ]);
        $data = $this->payload();
        $this->from($this->url('create'))->post($this->url('store'), $data)
            ->assertSessionHas('pediatric_review.status', 'advisory');
        $receipt = session('pediatric_review.receipt');
        $this->assertNotEmpty($receipt);
        $this->get($this->url('create'))->assertSee('Sugerencia ficticia')->assertSee('Enviar de todos modos')
            ->assertSee('Confirmar envío con advertencias');
        $confirmation = ['review_acknowledged' => '1', 'review_receipt' => $receipt];
        $this->from($this->url('create'))->post($this->url('store'), $confirmation + $data)
            ->assertSessionHasErrors('review_testimony');
        $confirmation['review_testimony'] = 'Revisé las advertencias de la prueba.';
        $this->from($this->url('create'))->post($this->url('store'), ['total_volume' => '55'] + $confirmation + $data)
            ->assertSessionHas('pediatric_review.status', 'advisory');
        $this->assertDatabaseCount('provider_requests', 0);

        $this->from($this->url('create'))->post($this->url('store'), $confirmation + $data)->assertSessionHasNoErrors();
        $order = ProviderRequest::sole();
        $this->assertTrue($order->mixtureIntegration->metadata['assisted_review_acknowledged']);
        $this->assertSame($this->superadmin->id, data_get($order->mixtureIntegration->metadata, 'advisory_acceptance.user_id'));
        $this->get($this->url('show', ['order' => $order->id]))->assertSee('Sugerencia ficticia')
            ->assertSee($confirmation['review_testimony']);
        $requests = Http::recorded(fn ($r) => str_ends_with($r->url(), '/prevalidate'));
        $this->assertCount(4, $requests);
        $this->assertArrayNotHasKey('review_context', $requests->last()[0]->data());
    }

    public function test_information_is_hidden_and_does_not_require_a_testimony(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        $review = $this->validReview('no_blockers', [
            ['severity' => 'information', 'message' => 'Nota opcional ficticia', 'suggestion' => 'Sugerencia informativa ficticia'],
        ]);
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::response($review),
            '*/mixture-requests' => Http::response(['data' => ['request_id' => 'MP-INFO', 'status' => 'pending']], 201),
        ]);
        $this->post($this->url('store'), $this->payload())->assertSessionHasNoErrors();
        $order = ProviderRequest::sole();
        $this->assertSame('MP-INFO', $order->mixtureIntegration->cbta_request_id);
        $this->get($this->url('show', ['order' => $order->id]))->assertSee('Sin bloqueos reportados')
            ->assertDontSee('Nota opcional ficticia')->assertDontSee('Sugerencia informativa ficticia');
    }

    public function test_rule_advisories_require_testimony_and_cannot_be_accepted_after_they_change(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $review = $this->validReview();
        $review['data']['clinical_rules']['findings'] = [
            ['severity' => 'advisory', 'rule_code' => 'QA', 'message' => 'Advertencia inicial de prueba'],
        ];
        $changed = $review;
        $changed['data']['clinical_rules']['findings'][0]['message'] = 'Advertencia distinta de prueba';
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::sequence()->push($review)->push($changed),
        ]);
        $this->from($this->url('create'))->post($this->url('store'), ['preview_review' => '1'] + $this->payload())
            ->assertSessionHas('pediatric_review.status', 'advisory');
        $receipt = session('pediatric_review.receipt');
        $this->assertNotEmpty($receipt);
        $this->from($this->url('create'))->post($this->url('store'), [
            'review_acknowledged' => '1', 'review_receipt' => $receipt, 'review_testimony' => 'Testimonio ficticio',
        ] + $this->payload())->assertSessionHasErrors('review');
        $this->assertDatabaseCount('provider_requests', 0);
    }

    public function test_captures_adult_catalog_units_and_never_accepts_pediatric_rule_confirmation(): void
    {
        $adult = Patient::create(['full_name' => 'Paciente adulto QA', 'birth_date' => today()->subYears(32),
            'metadata' => ['medical_unit_id' => $this->unit->id]]);
        $this->get($this->url('create'))->assertOk()->assertSee('data-npt-mode', false)
            ->assertSee('data-icu-submit-loading', false)->assertSee('Procesando solicitud')
            ->assertSee('data-units-inf="g/Kg|ml"', false)->assertSee('data-units-adult="g/día|ml"', false);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $adultReview = $this->validReview();
        $adultReview['data']['clinical_rules']['npt_mode'] = 'ADULT';
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::sequence()->push($this->validReview())->push($adultReview)->push($adultReview),
            '*/mixture-requests' => Http::response(['data' => ['request_id' => 'MP-ADULT', 'status' => 'pending']], 201),
        ]);
        $data = ['patient_id' => $adult->id, 'npt_mode' => 'ADULT'] + $this->payload();
        $data['products'][0]['unit'] = 'g/Kg';
        $this->post($this->url('store'), $data)->assertSessionHasErrors('products');
        $data['products'][0]['unit'] = 'g/día';
        $this->post($this->url('store'), $data)->assertSessionHasErrors('products');
        $this->assertDatabaseCount('provider_requests', 0);
        $this->post($this->url('store'), $data)->assertSessionHasNoErrors();
        $order = ProviderRequest::sole();
        $this->assertSame('MP-ADULT', $order->mixtureIntegration->cbta_request_id);
        $this->assertSame('g/día', $order->payload['clinical_format']['products'][0]['unit']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/mixture-requests')
            && data_get($request->data(), 'clinical.format.npt_mode') === 'ADULT'
            && data_get($request->data(), 'items.0.unit') === 'g/día');
    }

    private function legacyOrder(): ProviderRequest
    {
        return ProviderRequest::create([
            'external_id' => 'NPT-LEGACY', 'medical_unit_id' => $this->unit->id, 'patient_id' => $this->patient->id,
            'request_type' => 'npt', 'status' => 'requested', 'requested_at' => now(), 'required_at' => now()->addDay(),
            'payload' => [
                'source' => 'pediatric_icu', 'authorizations' => ['nursing' => 'pending', 'pharmacy' => 'pending'],
                'clinical_format' => ['total_volume' => '50', 'products' => [
                    ['name' => 'Solución glucosada al 50%', 'quantity' => '1.2', 'unit' => 'ml'],
                ]],
            ],
        ]);
    }

    public function test_direct_dispatch_keeps_one_local_folio_when_central_revalidation_fails_and_retries(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            '*/catalogs/npt' => Http::response($this->catalogResponse()),
            '*/prevalidate' => Http::sequence()
                ->push($this->validReview())
                ->push(['data' => ['valid' => false, 'catalog_version' => 'v1', 'items' => [],
                    'errors' => [['message' => 'Inventario de prueba no disponible.']]]])
                ->push($this->validReview()),
            '*/mixture-requests' => Http::response(['data' => ['request_id' => 'MP-RETRY', 'status' => 'pending']], 201),
        ]);

        $this->post($this->url('store'), $this->payload())->assertSessionHas(
            'success', 'Se guardó el folio en Klini, pero MezclasPro no confirmó el envío. Revisa el detalle antes de volver a intentar.',
        );
        $integration = ProviderRequest::sole()->mixtureIntegration;
        $this->assertSame('failed', $integration->sync_status);
        $this->assertNull($integration->cbta_request_id);
        $this->assertSame('Inventario de prueba no disponible.', $integration->last_error);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/mixture-requests'));

        $integration->update(['next_retry_at' => now()->subMinute()]);
        $this->artisan('cbta:sync-mixtures')->assertSuccessful();
        $this->assertSame('MP-RETRY', $integration->refresh()->cbta_request_id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/mixture-requests')
            && $r['local_external_id'] === $integration->local_external_id);
        $this->assertDatabaseCount('provider_requests', 1);
    }

    public function test_direct_dispatch_without_review_evidence_and_legacy_pending_orders_are_not_sent(): void
    {
        Http::fake();
        $order = $this->legacyOrder();
        $integration = $order->mixtureIntegration()->create([
            'local_external_id' => (string) \Illuminate\Support\Str::uuid(), 'sync_status' => 'awaiting_authorizations',
            'catalog_version' => 'v1', 'metadata' => ['catalog_type' => 'npt', 'medical_unit_code' => 'UNIT01'],
        ]);
        $sync = app(MixtureIntegrationSyncService::class);
        $this->assertTrue($sync->sync($integration->fresh()));
        $this->assertSame('awaiting_authorizations', $integration->refresh()->sync_status);

        $order->update(['payload' => $order->payload + ['dispatch_mode' => 'cbta_direct']]);
        $integration->update(['sync_status' => 'pending_dispatch']);
        $this->assertFalse($sync->sync($integration->fresh()));
        $this->assertSame('failed', $integration->refresh()->sync_status);
        $this->assertNull($integration->cbta_request_id);
        Http::assertNothingSent();
    }

    public function test_scheduled_sync_does_not_dispatch_held_cancelled_or_remapped_pediatric_requests(): void
    {
        $this->unit->update(['cbta_external_code' => 'OTHER-CENTRAL-UNIT']);
        Http::fake();
        $payload = [
            'source' => 'pediatric_icu',
            'authorizations' => ['nursing' => 'approved', 'pharmacy' => 'approved'],
        ];
        $order = ProviderRequest::create([
            'medical_unit_id' => $this->unit->id, 'patient_id' => $this->patient->id,
            'request_type' => 'npt', 'status' => 'requested', 'requested_at' => now(),
            'payload' => $payload + ['adjustment_hold' => true],
        ]);
        $integration = $order->mixtureIntegration()->create([
            'local_external_id' => (string) \Illuminate\Support\Str::uuid(), 'sync_status' => 'prevalidated',
            'catalog_version' => 'v1', 'metadata' => ['catalog_type' => 'npt', 'medical_unit_code' => 'UNIT01'],
        ]);
        $service = app(MixtureIntegrationSyncService::class);

        $this->assertTrue($service->sync($integration->fresh()));
        $order->update(['payload' => $payload, 'status' => 'cancelled']);
        $this->assertTrue($service->sync($integration->fresh()));
        $order->update(['status' => 'requested']);
        $this->assertFalse($service->sync($integration->fresh()));
        $this->assertSame('failed', $integration->refresh()->sync_status);
        $this->assertNull($integration->cbta_request_id);
        Http::assertNothingSent();
    }
}
