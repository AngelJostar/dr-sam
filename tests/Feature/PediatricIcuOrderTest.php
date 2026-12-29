<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\PediatricIcuQuote;
use App\Models\ProviderRequest;
use App\Models\User;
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
        $this->unit = MedicalUnit::create(['name' => 'Hospital prueba']);
        $this->patient = Patient::create([
            'full_name' => 'Paciente pediátrico', 'birth_date' => today()->subMonths(3),
            'metadata' => ['medical_unit_id' => $this->unit->id],
        ]);
    }

    private function payload(): array
    {
        return [
            'unit' => $this->unit->id, 'patient_id' => $this->patient->id, 'mode' => 'order',
            'weight' => '0.950', 'clinical_service' => 'UCI Pediátrica', 'route' => 'Central',
            'total_volume' => '50', 'infusion_hours' => '1', 'infusion_set' => 'No',
            'delivery_at' => now()->addHours(4)->format('Y-m-d\TH:i'),
            'doctor_name' => 'Responsable de prueba', 'professional_license' => 'PRUEBA',
            'catalog_version' => 'local', 'products' => [['key' => 'glucose_50', 'quantity' => '1.2', 'unit' => 'ml']],
        ];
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
        $this->post($this->url('store'), $this->payload())->assertSessionHasNoErrors();
        $order = ProviderRequest::sole();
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
        $this->post($this->url('store'), $this->payload())->assertSessionHasNoErrors();
        $order = ProviderRequest::sole();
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
        $payload = $this->payload();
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
        $this->post($this->url('store'), ['version' => 2] + $resume)->assertSessionHasNoErrors();
        $this->assertNotNull($draft->fresh()->submitted_at);
        $this->get($this->url('create', ['draft' => $draft->id]))->assertNotFound();
        $this->assertDatabaseCount('provider_requests', 1);
    }

    public function test_linked_catalog_requires_prevalidation_and_waits_for_both_authorizations(): void
    {
        $this->unit->update(['cbta_external_code' => 'UNIT01']);
        config(['cbta.base_url' => 'http://central.test', 'cbta.token' => 'test']);
        $catalog = ['catalog_version' => 'v1', 'items' => [
            ['generic_name' => 'Producto prueba', 'presentation_code' => 'A', 'category' => 'Aditivos', 'product_code' => 'NPT1'],
            ['generic_name' => 'Producto adulto', 'presentation_code' => 'B', 'product_code' => 'NPT2'],
        ]];
        Http::fake([
            '*/catalogs/npt' => Http::response(['data' => $catalog]),
            '*/prevalidate' => Http::sequence()
                ->push(['data' => ['valid' => false, 'catalog_version' => 'v1', 'items' => [], 'errors' => ['stock']]])
                ->push(['data' => ['valid' => true, 'catalog_version' => 'v1', 'items' => [['valid' => true]], 'errors' => []]]),
        ]);
        $this->get($this->url('create'))->assertOk()->assertSee('Producto prueba')->assertDontSee('Producto adulto');
        $data = $this->payload();
        $data['products'][0]['key'] = hash('sha256', 'NPT1|A');
        $data['catalog_version'] = 'v1';
        $this->post($this->url('store'), $data)->assertSessionHasErrors('products');
        $this->assertDatabaseCount('provider_requests', 0);
        $this->post($this->url('store'), $data)->assertSessionHasNoErrors();
        $integration = ProviderRequest::sole()->mixtureIntegration;
        $this->assertSame('awaiting_authorizations', $integration->sync_status);
        $this->assertNull($integration->cbta_request_id);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/mixture-requests'));
    }
}
