<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\PediatricIcuQuote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PediatricIcuQuoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_commercial_quote_prefills_patient_and_only_sends_after_preview_without_creating_an_order(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'scoped']);
        $unit = MedicalUnit::create(['name' => 'Hospital cotización', 'cbta_npt_external_code' => 'QA', 'cbta_npt_link_id' => (string) Str::uuid()]);
        $operator = $this->account('operational', $unit);
        $patient = Patient::create(['full_name' => 'Paciente ficticio QA', 'first_name' => 'Paciente', 'last_name' => 'Ficticio QA',
            'platform_number' => 'TEST-QUOTE-123', 'birth_date' => today()->subYears(3), 'status' => 'active', 'metadata' => ['medical_unit_id' => $unit->id]]);
        $outside = Patient::create(['full_name' => 'Paciente externo', 'birth_date' => today()->subYears(3), 'status' => 'active',
            'metadata' => ['medical_unit_id' => MedicalUnit::create(['name' => 'Hospital distinto'])->id]]);
        $item = ['product_id' => 1, 'id' => 10, 'name' => 'Componente QA', 'presentation' => 'Ficticia 100 mL', 'unit' => 'ml', 'unit_price' => 2.00];
        $pricing = ['total' => 7.20, 'lines' => [], 'currency' => 'MXN'];
        $token = str_repeat('a', 64);
        Http::preventStrayRequests();
        Http::fake([
            '*/commercial/catalog' => Http::response(['data' => ['hospital_code' => 'QA', 'billing_mode' => 'unit', 'products' => [$item]]]),
            '*/commercial/preview' => Http::response(['data' => ['pricing' => $pricing + ['pricing_token' => $token], 'document' => ['date_iso' => '2026-07-27']]]),
            '*/npt-quotes/commercial' => fn ($request) => $request['pricing_token'] !== $token
                ? Http::response(['errors' => ['pricing_token' => ['Los precios cambiaron. Revisa la cotización.']]], 422)
                : Http::response(['data' => ['id' => $request['id'], 'klini_folio' => $request['folio'],
                    'folio' => 'SC-000123', 'link_id' => $unit->nptLinkId(), 'currency' => 'MXN', 'total_cents' => 720, 'quotation_folio' => 'COT-000045', 'pricing' => $pricing,
                    'items' => array_map(fn ($group, $index) => ['mixture_number' => $index + 1, 'name' => $item['name'], 'presentation' => $item['presentation'],
                        'quantity' => $group['items'][0]['quantity'], 'unit' => 'ml'], $request['mixtures'], [0, 1])]]),
        ]);
        $params = ['unit' => $unit->id];
        $this->actingAs($operator)->get(route('pediatric-icu.quotes.create', $params + ['patient' => $patient->id]))->assertOk()->assertSee('Agregar mezcla')
            ->assertSee('Vista previa de la cotización')->assertSee('data-platform="TEST-QUOTE-123"', false)->assertSee('selected>Paciente ficticio QA', false)
            ->assertDontSee('Paciente externo')->assertDontSee('Equipo de infusión');
        $payload = ['mixtures' => [
            ['recipe' => [['medicine' => $item['name'], 'volume_ml' => '1.20']], 'items' => [['product_id' => 1, 'presentation_id' => 10, 'quantity' => '1.20']]],
            ['recipe' => [['medicine' => $item['name'], 'volume_ml' => '2.40']], 'items' => [['product_id' => 1, 'presentation_id' => 10, 'quantity' => '2.40']]],
        ]];
        $this->postJson(route('pediatric-icu.quotes.preview', $params), $payload)->assertOk()->assertJsonPath('pricing.total', 7.2);
        $this->assertDatabaseCount('pediatric_icu_quotes', 0);
        $this->assertDatabaseCount('provider_requests', 0);
        $url = route('pediatric-icu.quotes.store', $params);
        $final = $payload + ['submission_id' => (string) Str::uuid(), 'pricing_token' => $token, 'patient_id' => $patient->id, 'observations' => 'Nota local QA'];
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->postJson($url, array_replace($final, ['patient_id' => $outside->id]))->assertUnprocessable();
        $this->postJson($url, array_replace($final, ['pricing_token' => str_repeat('b', 64)]))->assertUnprocessable()->assertJsonValidationErrors('quote');
        $this->assertDatabaseCount('pediatric_icu_quotes', 0);
        $this->postJson($url, $final)->assertOk()->assertJsonStructure(['url']);
        $this->postJson($url, $final)->assertOk();
        $quote = PediatricIcuQuote::sole();
        $this->assertSame($patient->id, $quote->patient_id);
        $this->assertSame(720, $quote->total_cents);
        $this->assertNull($quote->provider_request_id);
        $this->assertSame('SC-000123', $quote->cbta_quote_folio);
        $this->assertSame('COT-000045', $quote->payload['commercial_npt']['quotation_folio']);
        $this->assertDatabaseCount('provider_requests', 0);
        $this->get(route('pediatric-icu.quotes.show', $params + ['quote' => $quote->id]))->assertOk()->assertSee('Mezcla 2');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/npt-quotes/commercial') && count($r['mixtures']) === 2
            && $r['mixtures'][1]['items'][0]['presentation_id'] === 10 && $r['hospital_code'] === 'QA'
            && $r['patient_name'] === 'Paciente' && $r['patient_paternal_surname'] === 'Ficticio QA'
            && $r['patient_platform_id'] === 'TEST-QUOTE-123' && $r['observations'] === 'Nota local QA'
            && ! isset($r['patient_id']) && ! isset($r['patient_maternal_surname']));
        $quote->update(['status' => 'approved']);
        $this->get(route('pediatric-icu.create', $params + ['quote' => $quote->id]))->assertUnprocessable();
    }

    private function account(string $role, ?MedicalUnit $unit = null, string $profile = 'operator'): User
    {
        $user = User::create([
            'name' => 'Usuario '.$profile, 'username' => 'icu.'.$role.'.'.$profile,
            'role' => $role, 'status' => 'active',
        ]);
        if ($unit) {
            PediatricIcuAccess::create(['medical_unit_id' => $unit->id, 'user_id' => $user->id, 'profile' => $profile]);
        }

        return $user;
    }

    private function quote(MedicalUnit $unit, string $name = 'Paciente de prueba'): PediatricIcuQuote
    {
        $patient = Patient::create([
            'full_name' => $name, 'birth_date' => today()->subYears(3), 'status' => 'active',
            'metadata' => ['medical_unit_id' => $unit->id],
        ]);

        return PediatricIcuQuote::create([
            'patient_id' => $patient->id, 'medical_unit_id' => $unit->id, 'folio' => 'COT-'.$patient->id,
            'payload' => ['clinical_format' => ['products' => [['name' => 'Componente de prueba', 'quantity' => 1, 'unit' => 'ml']]]],
            'status' => 'pending',
        ]);
    }

    public function test_quotes_and_search_remain_scoped_to_the_selected_hospital(): void
    {
        $this->actingAs($this->account('superadmin'))->get(route('pediatric-icu.quotes'))->assertOk();
        $unit = MedicalUnit::create(['name' => 'Hospital norte']);
        $other = MedicalUnit::create(['name' => 'Hospital sur']);
        $first = $this->quote($unit, 'Paciente local');
        $this->quote($unit, 'Paciente secundario');
        $foreign = $this->quote($other, 'Paciente externo');

        $this->actingAs($this->account('operational', $unit, 'read'));
        $this->get(route('pediatric-icu.quotes', ['unit' => $unit->id, 'q' => 'local', 'status' => 'pending']))
            ->assertOk()->assertSee('Paciente local')->assertDontSee('Paciente secundario')->assertDontSee('Nueva cotización');
        $this->get(route('pediatric-icu.quotes', ['unit' => $unit->id]))->assertOk()->assertDontSee('Paciente externo');
        $this->get(route('pediatric-icu.quotes', ['unit' => $other->id]))->assertForbidden();
        $this->get(route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $foreign]))->assertNotFound();
        $params = ['unit' => $unit->id, 'quote' => $first];
        $this->get(route('pediatric-icu.quotes.show', $params))->assertOk()->assertSee('Componente de prueba')
            ->assertSee('Imprimir / Guardar PDF')->assertDontSee('Adjuntar documento')->assertDontSee('Rechazar');
        $this->patch(route('pediatric-icu.quotes.decide', $params), ['decision' => 'rejected', 'note' => 'Sin permiso'])->assertForbidden();
        $this->post(route('pediatric-icu.quotes.attach', $params))->assertForbidden();
    }

    public function test_quote_list_refreshes_by_itself_with_the_same_rows_filters_and_hospital_scope(): void
    {
        $unit = MedicalUnit::create(['name' => 'Hospital en vivo']);
        $other = MedicalUnit::create(['name' => 'Hospital ajeno']);
        $quote = $this->quote($unit, 'Paciente en vivo');
        $this->quote($other, 'Paciente ajeno');
        $url = route('pediatric-icu.quotes.status', ['unit' => $unit->id]);

        // La página trae el tablero vivo y el mismo script que Preparación.
        $this->actingAs($this->account('operational', $unit))->get(route('pediatric-icu.quotes', ['unit' => $unit->id]))->assertOk()
            ->assertSee('data-icu-live-board', false)->assertSee('data-icu-live-rows', false)->assertSee('pediatric-icu-board-refresh.js', false);
        $first = $this->getJson($url)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('total_label', '1 cotización')->json();
        $this->assertStringContainsString('Paciente en vivo', $first['rows']);
        $this->assertStringContainsString('Pendiente', $first['rows']);
        $this->assertStringNotContainsString('Paciente ajeno', $first['rows']);

        // Cuando cambia el estado de la cotización, la siguiente consulta ya trae la fila actualizada.
        $quote->update(['status' => 'approved', 'total_cents' => 100000]);
        $next = $this->getJson($url)->assertOk()->json();
        $this->assertStringContainsString('Autorizada', $next['rows']);
        $this->assertStringNotContainsString('Pendiente', $next['rows']);
        $this->assertStringContainsString('$1,000.00 MXN', $next['rows']);

        // Respeta los filtros de la pantalla y la paginación apunta al listado, no a la ruta de estado.
        $this->getJson($url.'&status=pending')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('total_label', '0 cotizaciones')
            ->assertJsonPath('rows', fn ($rows) => str_contains($rows, 'No hay cotizaciones con estos filtros.'));
        $this->getJson($url.'&status=otro')->assertUnprocessable();
        $this->getJson(route('pediatric-icu.quotes.status', ['unit' => $other->id]))->assertForbidden();
    }

    public function test_quote_counts_follow_date_and_search_filters_before_status_and_pagination(): void
    {
        $this->freezeTime();
        $unit = MedicalUnit::create(['name' => 'Hospital norte']);
        $this->actingAs($this->account('operational', $unit, 'read'));
        $this->quote(MedicalUnit::create(['name' => 'Hospital sur']));
        $this->quote($unit, 'Paciente distinto');
        $this->quote($unit)->update(['created_at' => today()->subDay()]);
        $this->quote($unit)->update(['created_at' => today()->addDay()]);
        $this->quote($unit)->update(['status' => 'approved', 'created_at' => today()->endOfDay()]);
        for ($i = 0; $i < 26; $i++) {
            $this->quote($unit);
        }

        $params = ['unit' => $unit->id, 'q' => 'prueba', 'from' => today()->toDateString(), 'to' => today()->toDateString()];
        $this->get(route('pediatric-icu.quotes', $params + ['status' => 'pending', 'page' => 2]))
            ->assertOk()->assertViewHas('counts', ['pending' => 26, 'approved' => 1, 'rejected' => 0, 'converted' => 0])
            ->assertViewHas('quotes', fn ($rows) => $rows->total() === 26 && $rows->sole()->status === 'pending');
        $this->get(route('pediatric-icu.quotes', ['q' => 'sin coincidencias'] + $params))
            ->assertOk()->assertViewHas('counts', fn ($counts) => array_sum($counts) === 0)
            ->assertViewHas('quotes', fn ($rows) => $rows->total() === 0);
        $this->get(route('pediatric-icu.quotes', ['to' => today()->subDay()->toDateString()] + $params))
            ->assertSessionHasErrors('to');
    }

    public function test_only_superadmin_sets_the_price_and_operators_must_confirm_the_current_amount(): void
    {
        $unit = MedicalUnit::create(['name' => 'Hospital principal']);
        $quote = $this->quote($unit);
        $operator = $this->account('operational', $unit);
        $params = ['unit' => $unit->id, 'quote' => $quote];
        $price = route('pediatric-icu.quotes.price', $params);
        $decision = route('pediatric-icu.quotes.decide', $params);
        $approve = ['decision' => 'approved', 'expected_cents' => 12005];
        $this->actingAs($operator)->patch($price, ['amount' => '120.05'])->assertForbidden();
        $this->patch($decision, $approve)->assertSessionHasErrors('amount');

        $central = $this->account('superadmin');
        $this->actingAs($central)->patch($price, ['amount' => '120.055'])->assertSessionHasErrors('amount');
        $this->patch($price, ['amount' => '120.05'])->assertSessionHasNoErrors()->assertRedirect(route('pediatric-icu.quotes.show', $params));
        $this->assertSame(12005, $quote->fresh()->total_cents);
        $this->actingAs($operator)->get(route('pediatric-icu.quotes.show', $params))
            ->assertOk()->assertSee('$120.05 MXN')->assertDontSee('Editar importe')->assertSee('Autorizar cotización');
        $this->patch($decision, ['expected_cents' => 10000] + $approve)->assertSessionHasErrors('amount');
        $this->patch($decision, $approve)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pediatric_icu_quotes', ['id' => $quote->id, 'status' => 'approved', 'decided_by' => $operator->id]);
        $this->get(route('pediatric-icu.quotes.show', $params))->assertSee(route('pediatric-icu.create', $params));
        $this->patch($decision, ['decision' => 'rejected', 'note' => 'Cambio tardío'])->assertSessionHasErrors('quote');
        $this->actingAs($central)->patch($price, ['amount' => '1'])->assertSessionHasErrors('quote');
        $this->assertSame(12005, $quote->fresh()->total_cents);
    }

    public function test_rejection_requires_a_reason_and_does_not_generate_an_order(): void
    {
        $unit = MedicalUnit::create(['name' => 'Hospital principal']);
        $params = ['unit' => $unit->id, 'quote' => $this->quote($unit)];
        $decision = route('pediatric-icu.quotes.decide', $params);
        $this->actingAs($this->account('operational', $unit))->patch($decision, ['decision' => 'rejected'])
            ->assertSessionHasErrors('note');
        $this->patch($decision, ['decision' => 'rejected', 'note' => 'Revisar documentación'])->assertSessionHasNoErrors();
        $this->get(route('pediatric-icu.quotes.show', $params))->assertOk()->assertSee('Rechazada')
            ->assertSee('Revisar documentación')->assertDontSee('Crear solicitud');
        $this->assertDatabaseCount('provider_requests', 0);
    }

    public function test_quotes_generated_in_mezclaspro_are_authorized_only_there_and_klini_reflects_it(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'scoped']);
        $link = (string) Str::uuid();
        $unit = MedicalUnit::create(['name' => 'Hospital vinculado', 'status' => 'active', 'cbta_npt_external_code' => 'QA', 'cbta_npt_link_id' => $link]);
        $quote = PediatricIcuQuote::create([
            'medical_unit_id' => $unit->id, 'folio' => 'COT-GENERADA', 'status' => 'pending', 'total_cents' => 72000,
            'cbta_submission_id' => (string) Str::uuid(), 'cbta_npt_link_id' => $link, 'cbta_hospital_code' => 'QA', 'cbta_quote_folio' => 'SC-000010',
            'payload' => ['commercial_npt' => ['mixtures' => [], 'quotation_folio' => 'COT-000010']],
        ]);
        // Una cotización enviada antes de que existiera el folio COT-… en Klini: lo aprende de MezclasPro al sincronizar.
        $older = PediatricIcuQuote::create([
            'medical_unit_id' => $unit->id, 'folio' => 'COT-ANTERIOR', 'status' => 'pending', 'total_cents' => 72000,
            'cbta_submission_id' => (string) Str::uuid(), 'cbta_npt_link_id' => $link, 'cbta_hospital_code' => 'QA', 'cbta_quote_folio' => 'SC-000011',
            'payload' => ['commercial_npt' => ['mixtures' => []]],
        ]);
        $authorization = 'pending';
        Http::fake(['*' => function ($request) use (&$authorization, $link) {
            preg_match('~npt-quotes/([0-9a-f-]{36})~', $request->url(), $match);
            $remote = PediatricIcuQuote::where('cbta_submission_id', $match[1])->firstOrFail();

            return Http::response(['data' => ['id' => $remote->cbta_submission_id, 'klini_folio' => $remote->folio, 'folio' => $remote->cbta_quote_folio,
                'link_id' => $link, 'currency' => 'MXN', 'total_cents' => 72000, 'quotation_folio' => $remote->cbta_quote_folio === 'SC-000010' ? 'COT-000010' : 'COT-000011',
                'authorization' => ['status' => $authorization, 'at' => '2026-12-20T10:15:00-06:00']]]);
        }]);
        $operator = $this->account('operational', $unit);
        $params = ['unit' => $unit->id, 'quote' => $quote];

        // Klini no autoriza ni rechaza: solo indica dónde se autoriza.
        $this->actingAs($operator)->get(route('pediatric-icu.quotes.show', $params))->assertOk()
            ->assertSee('Pendiente de autorización en MezclasPro.')->assertDontSee('Autorizar cotización')->assertDontSee('Rechazar');
        $decision = route('pediatric-icu.quotes.decide', $params);
        $this->patch($decision, ['decision' => 'approved', 'expected_cents' => 72000])
            ->assertSessionHasErrors(['quote' => 'Esta cotización se autoriza en MezclasPro. Aquí verás su estado cuando Prodifem la autorice.']);
        $this->patch($decision, ['decision' => 'rejected', 'note' => 'Quiero rechazarla'])->assertSessionHasErrors('quote');
        $this->assertSame('pending', $quote->fresh()->status);
        Http::assertNothingSent();

        // Prodifem autoriza desde su listado: Klini lo toma en la siguiente sincronización.
        $this->artisan('cbta:sync-npt-quotes')->assertSuccessful();
        $this->assertSame('pending', $quote->fresh()->status);
        $this->assertSame('COT-000011', $older->fresh()->payload['commercial_npt']['quotation_folio']);
        $this->get(route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $older]))->assertOk()
            ->assertSee('Pendiente de autorización en MezclasPro.')->assertDontSee('Autorizar cotización');
        $authorization = 'authorized';
        $this->artisan('cbta:sync-npt-quotes')->assertSuccessful();
        $synced = $quote->fresh();
        $this->assertSame('approved', $synced->status);
        $this->assertNull($synced->decided_by);
        $this->assertSame('2026-12-20 16:15:00', $synced->decided_at->utc()->format('Y-m-d H:i:s'));
        $this->get(route('pediatric-icu.quotes.show', $params))->assertOk()->assertSee('Prodifem, desde MezclasPro')
            ->assertDontSee('Pendiente de autorización en MezclasPro.')->assertDontSee('Autorizar cotización');
        $this->assertDatabaseCount('provider_requests', 0);
    }

    public function test_private_document_requires_permission_on_the_hospital_and_cannot_be_overwritten(): void
    {
        Storage::fake('local');
        $unit = MedicalUnit::create(['name' => 'Hospital asignado']);
        $other = MedicalUnit::create(['name' => 'Hospital externo']);
        $quote = $this->quote($unit);
        $params = ['unit' => $unit->id, 'quote' => $quote];
        $upload = route('pediatric-icu.quotes.attach', $params);
        $download = route('pediatric-icu.quotes.download', $params);
        $this->actingAs($this->account('operational', $unit))->get($download)->assertNotFound();
        $this->post($upload, ['attachment' => UploadedFile::fake()->create('archivo.txt', 10, 'text/plain')])
            ->assertSessionHasErrors('attachment');
        $this->post($upload, ['attachment' => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $path = $quote->fresh()->attachment_path;
        Storage::disk('local')->assertExists($path);
        $this->get(route('pediatric-icu.quotes.show', $params))->assertDontSee($path)->assertSee('Descargar adjunto');
        $this->post($upload, ['attachment' => UploadedFile::fake()->create('otro.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('attachment');
        $this->assertSame($path, $quote->fresh()->attachment_path);
        $this->get($download)->assertDownload($quote->folio.'.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->account('operational', $other, 'read'))->get($download)->assertForbidden();
        $this->get(route('pediatric-icu.quotes.download', ['unit' => $other->id, 'quote' => $quote]))->assertNotFound();
    }
}
