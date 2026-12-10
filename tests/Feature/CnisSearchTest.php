<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CnisSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cnis_search.api_key' => 'fake-test-key']);
        Http::preventStrayRequests();
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin CNIS', 'username' => 'cnis-admin', 'role' => 'superadmin', 'module' => 'superadmin', 'status' => 'active']);
    }

    private function search(array $data = [])
    {
        return $this->postJson(route('superadmin.medications.cnis-search'), $data + ['generic_name' => 'Paracetamol', 'product_type' => 'medicine', 'presentation' => 'Tabletas 500 mg']);
    }

    private function response(array $candidates, array $sources): array
    {
        return ['status' => 'completed', 'output' => [
            ['type' => 'web_search_call', 'status' => 'completed', 'action' => ['sources' => array_map(fn ($url) => ['type' => 'url', 'url' => $url], $sources)]],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['results' => $candidates])]]],
        ]];
    }

    public function test_requires_official_consulted_sources_valid_codes_and_deduplicates_without_writing_products(): void
    {
        $source = 'https://www.imss.gob.mx/sites/all/statics/pdf/cuadros-basicos/medicamentos.pdf';
        $candidate = ['cnis' => '010.000.0104.00', 'name' => 'Paracetamol', 'description' => 'Tabletas 500 mg, caja con 10', 'similarity' => 'Coincide el genérico.', 'differences' => 'Sin diferencias de presentación identificadas.', 'match_type' => 'same_generic', 'source_url' => $source.'#page=2'];
        $badHost = 'https://imss.gob.mx.evil.example/fake';
        Http::fake(['api.openai.com/*' => Http::response($this->response([
            $candidate, $candidate,
            array_replace($candidate, ['cnis' => 'INVALID']),
            array_replace($candidate, ['cnis' => '010.000.0105.00', 'source_url' => $badHost]),
            array_replace($candidate, ['cnis' => '010.000.0106.00', 'source_url' => 'https://www.csg.gob.mx/not-consulted.pdf']),
            array_replace($candidate, ['cnis' => '010.000.0107.00', 'source_url' => 'javascript:alert(1)']),
        ], [$source, $badHost]))]);
        $this->actingAs($this->admin());
        $this->search()->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.cnis', $candidate['cnis']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses'
            && $request['store'] === false && $request['tools'][0]['type'] === 'web_search'
            && in_array('imss.gob.mx', $request['tools'][0]['filters']['allowed_domains'], true));
        $this->assertDatabaseCount('medication_catalog_items', 0);
    }

    public function test_handles_empty_failed_and_incomplete_searches_without_exposing_provider_payloads(): void
    {
        $this->actingAs($this->admin());
        Http::fakeSequence()->push($this->response([], []))
            ->push(['error' => ['code' => 'insufficient_quota', 'message' => 'PRIVATE_PROVIDER_DETAIL']], 429)
            ->push(['error' => ['code' => 'model_not_found']], 404)
            ->push(['status' => 'incomplete', 'output' => []])
            ->push(['status' => 'completed', 'output' => []]);
        $this->search()->assertOk()->assertExactJson(['results' => []]);
        $this->search()->assertStatus(503)->assertSee('saldo')->assertDontSee('PRIVATE_PROVIDER_DETAIL');
        $this->search()->assertStatus(503)->assertSee('modelo');
        $this->search()->assertStatus(503);
        $this->search()->assertStatus(503);
    }

    public function test_access_validation_missing_configuration_and_connection_errors(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $admin = $this->admin();
        $this->search()->assertUnauthorized();
        $admin->update(['role' => 'provider']);
        $this->actingAs($admin);
        $this->search()->assertForbidden();
        $admin->update(['role' => 'superadmin', 'status' => 'inactive']);
        $this->search()->assertForbidden();
        $admin->update(['status' => 'active']);
        $this->search(['generic_name' => ''])->assertUnprocessable()->assertJsonValidationErrors('generic_name');
        $this->search(['product_type' => 'invalid'])->assertUnprocessable();
        Http::assertNothingSent();
        config(['cnis_search.api_key' => null]);
        $this->search()->assertStatus(503);
        Http::assertNothingSent();
        config(['cnis_search.api_key' => 'fake-test-key']);
        $this->search()->assertStatus(503)->assertSee('conectarse');
    }

    public function test_modal_in_both_catalogs_and_agent_center_requires_active_superadmin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach ([route('superadmin.catalog', 'medications'), route('superadmin.digital-pharmacy')] as $url) {
            $this->get($url)->assertOk()->assertSee('data-open-cnis-search', false)->assertSee('medication-cnis-search.js')->assertSee('Centro de agentes');
        }
        $this->get(route('superadmin.agent-center'))->assertOk()->assertSee('Búsqueda de claves CNIS')->assertDontSee('fake-test-key');
        $admin->update(['role' => 'provider']);
        $this->get(route('superadmin.agent-center'))->assertForbidden();
        $admin->update(['role' => 'superadmin', 'status' => 'inactive']);
        $this->get(route('superadmin.agent-center'))->assertForbidden();
    }

    public function test_generic_term_drives_the_search_and_related_candidates_are_ordered_for_manual_selection(): void
    {
        $source = 'https://www.csg.gob.mx/catalogo-prueba.pdf';
        $related = ['cnis' => '060.123.4567.00', 'name' => 'Termómetro clínico de prueba', 'description' => 'Presentación de prueba', 'similarity' => 'Instrumento de medición de temperatura.', 'differences' => 'La fuente no confirma lectura digital.', 'match_type' => 'related', 'source_url' => $source];
        $same = array_replace($related, ['cnis' => '060.123.4568.00', 'name' => 'Termómetro digital de prueba', 'differences' => 'No se confirmó la presentación.', 'match_type' => 'same_generic']);
        Http::fake(['api.openai.com/*' => Http::response($this->response([$related, $same], [$source]))]);
        $this->actingAs($this->admin());
        $response = $this->search(['name' => 'Marca comercial que no debe dirigir la consulta', 'generic_name' => '  Termómetro digital  ', 'product_type' => 'supply', 'presentation' => null]);
        $response->assertOk()->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.match_type', 'same_generic')->assertJsonPath('results.1.match_type', 'related')
            ->assertJsonPath('results.1.similarity', $related['similarity'])->assertJsonPath('results.1.differences', $related['differences']);
        Http::assertSent(function ($request) {
            $query = json_decode($request['input'], true);

            return $query['generic_name'] === 'Termómetro digital' && $query['product_type'] === 'supply'
                && !array_key_exists('name', $query) && $query['presentation'] === null;
        });
        $this->assertDatabaseCount('medication_catalog_items', 0);
    }

    public function test_commercial_name_cannot_replace_a_missing_generic_term(): void
    {
        Http::fake();
        $this->actingAs($this->admin());
        foreach ([null, '', 'ab', str_repeat('a', 256)] as $invalid) {
            $this->search(['generic_name' => $invalid, 'name' => 'Citizen Termómetro Digital'])->assertUnprocessable()->assertJsonValidationErrors('generic_name');
        }
        Http::assertNothingSent();
    }
}
