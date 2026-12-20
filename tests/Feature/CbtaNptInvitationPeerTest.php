<?php

namespace Tests\Feature;

use App\Models\CbtaNptInvitation;
use App\Models\MedicalUnit;
use App\Models\User;
use App\Services\Integrations\Cbta\CbtaCatalogClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CbtaNptInvitationPeerTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_mezclaspro_routes_create_a_general_link_and_activate_only_selected_npt(): void
    {
        $repo = getenv('CBTA_TEST_REPO');
        if (! $repo) {
            $this->markTestSkipped('Set CBTA_TEST_REPO to the local MezclasPro repository to run this isolated test.');
        }
        $script = $repo.'/tests/Fixtures/run-klini-npt-link-peer.php';
        $this->assertFileExists($script);
        $peer = proc_open([PHP_BINARY, $script], [['pipe', 'r'], ['pipe', 'w'], ['file', 'php://stderr', 'w']], $pipes, $repo);
        $this->assertIsResource($peer);
        try {
            $peerConfig = $this->readPeer($pipes[1]);
            $token = $peerConfig['token'];
            config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => $token, 'cbta.npt_link_admin_token' => $peerConfig['admin_token']]);
            $admin = User::create(['name' => 'QA Klini', 'username' => 'npt-peer-qa', 'role' => 'superadmin', 'status' => 'active']);
            $unit = MedicalUnit::create(['name' => 'Hospital QA Klini', 'status' => 'active']);
            $legacy = MedicalUnit::create(['name' => 'Hospital legado', 'status' => 'active', 'cbta_external_code' => 'LEGACY']);
            $send = function (array $message) use ($pipes): array {
                fwrite($pipes[0], json_encode($message, JSON_THROW_ON_ERROR)."\n");
                fflush($pipes[0]);

                return $this->readPeer($pipes[1]);
            };
            Http::preventStrayRequests();
            Http::fake(['http://central.test/*' => function (Request $request) use ($send) {
                $url = parse_url($request->url());
                $response = $send([
                    'path' => $url['path'].(isset($url['query']) ? '?'.$url['query'] : ''), 'method' => $request->method(),
                    'authorization' => $request->header('Authorization')[0] ?? '', 'link' => $request->header('X-Klini-Npt-Link')[0] ?? '',
                    'body' => $request->method() === 'POST' ? $request->data() : [],
                ]);

                return Http::response($response['body'], $response['status']);
            }]);

            $this->actingAs($admin)->get(route('superadmin.cbta-npt-links.index', ['unit' => $unit->id]))
                ->assertOk()->assertSee('Hospital central QA');
            $catalogPath = '/api/internal/v1/medical-units/QA-EXT/catalogs/npt';
            $this->assertSame(403, $send(['path' => $catalogPath, 'method' => 'GET', 'authorization' => 'Bearer '.$token])['status']);
            $this->post(route('superadmin.cbta-npt-links.store', $unit), [
                'hospital_id' => $peerConfig['hospital_id'], 'confirm' => '1', 'enable_npt' => '1',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $link = CbtaNptInvitation::sole();
            $this->assertSame('accepted', $link->status);
            $this->assertDatabaseHas('cbta_hospital_links', ['id' => $link->id, 'remote_hospital_id' => $peerConfig['hospital_id'], 'linked_by' => $admin->id]);
            $this->assertSame($link->id, $unit->fresh()->nptLinkId());
            $this->assertSame('LEGACY', $legacy->fresh()->nptExternalCode());
            $this->assertNull($legacy->fresh()->nptLinkId());
            $this->assertSame('QA-EXT', app(CbtaCatalogClient::class)->nptCatalog('QA-EXT', $link->id)['medical_unit']['external_code']);

            $patient = \App\Models\Patient::create(['full_name' => 'Dummy QA', 'birth_date' => today()->subYear(), 'status' => 'active']);
            $quote = \App\Models\PediatricIcuQuote::create(['medical_unit_id' => $unit->id, 'patient_id' => $patient->id,
                'folio' => 'COT-QA-PEER', 'status' => 'pending', 'payload' => ['clinical_format' => ['npt_mode' => 'INF',
                    'products' => [['name' => 'Componente QA', 'unit' => 'ml', 'quantity' => 1]]]]]);
            $quoteRoute = route('pediatric-icu.quotes.cbta', ['unit' => $unit->id, 'quote' => $quote->id]);
            $liveRoute = '/admin/solicitudes/cotizacion/solicitudes-clientes/klini-en-vivo';
            $this->assertSame(0, $send(['method' => 'GET', 'path' => $liveRoute])['body']['total']);
            $this->post($quoteRoute)->assertRedirect()->assertSessionHasNoErrors();
            $quote->refresh();
            $this->assertSame('SC-000001', $quote->cbta_quote_folio);
            $this->assertNull($quote->total_cents);
            $live = $send(['method' => 'GET', 'path' => $liveRoute]);
            $this->assertSame(200, $live['status']);
            $this->assertSame('SC-000001', $live['body']['items'][0]['folio']);
            $scoped = ['authorization' => 'Bearer '.$token, 'link' => $link->id];
            $this->assertSame(404, $send(['method' => 'GET', 'path' => '/api/internal/v1/npt-quotes/'.$quote->cbta_submission_id,
                'authorization' => 'Bearer '.$token])['status']);
            $priceRoute = '/admin/solicitudes/cotizacion/solicitudes-clientes/1/importe-klini';
            $this->assertSame(302, $send(['method' => 'PATCH', 'path' => $priceRoute, 'body' => ['amount' => '321.25']])['status']);
            $this->assertSame(0, $send(['method' => 'GET', 'path' => $liveRoute])['body']['total']);
            $this->assertSame(409, $send(['method' => 'PATCH', 'path' => $priceRoute, 'body' => ['amount' => '999']])['status']);
            $this->artisan('cbta:sync-npt-quotes')->assertSuccessful();
            $this->assertSame(32125, $quote->fresh()->total_cents);
            $this->assertSame('pending', $quote->fresh()->status);
            $this->assertNull($quote->fresh()->provider_request_id);
            $this->assertDatabaseCount('provider_requests', 0);
            $this->assertSame(32125, $send(['method' => 'GET', 'path' => '/api/internal/v1/npt-quotes/'.$quote->cbta_submission_id] + $scoped)['body']['data']['total_cents']);
            $row = ['name' => 'Componente QA', 'quantity' => 1, 'unit' => 'ml', 'product_code' => 'P-QA', 'presentation_code' => 'PRES-QA'];
            $commercial = \App\Models\PediatricIcuQuote::create(['medical_unit_id' => $unit->id, 'patient_id' => null,
                'folio' => 'COT-QA-COMERCIAL', 'status' => 'pending', 'payload' => ['commercial_npt' => ['mixtures' => [[$row], [$row]]]]]);
            app(\App\Services\Integrations\Cbta\CbtaNptQuoteSync::class)->send($commercial);
            $this->assertSame('SC-000002', $commercial->fresh()->cbta_quote_folio);
            $this->assertDatabaseCount('provider_requests', 0);

            $quoteParams = ['unit' => $unit->id];
            $this->get(route('pediatric-icu.quotes.create', $quoteParams))->assertOk()->assertSee('Marca QA');
            $capture = ['mixtures' => [['recipe' => [['medicine' => 'Componente QA', 'volume_ml' => 2]], 'items' => [['product_id' => 1, 'presentation_id' => 1, 'quantity' => 2]]]]];
            $preview = $this->postJson(route('pediatric-icu.quotes.preview', $quoteParams), $capture)->assertOk()->assertJsonPath('pricing.total', 5);
            $this->assertSame(1, $send(['method' => 'GET', 'path' => $liveRoute])['body']['total']);
            $submission = (string) \Illuminate\Support\Str::uuid();
            $this->postJson(route('pediatric-icu.quotes.store', $quoteParams), $capture + [
                'submission_id' => $submission, 'pricing_token' => $preview->json('pricing.pricing_token'),
            ])->assertOk();
            // MezclasPro genera la cotización enviada al recibirla: el importe llega de inmediato y no queda esperando a Ventas.
            $this->assertDatabaseHas('pediatric_icu_quotes', ['cbta_submission_id' => $submission, 'cbta_quote_folio' => 'SC-000003', 'status' => 'pending', 'total_cents' => 500]);
            $this->assertSame('COT-000001', \App\Models\PediatricIcuQuote::where('cbta_submission_id', $submission)->sole()->payload['commercial_npt']['quotation_folio']);
            $live = $send(['method' => 'GET', 'path' => $liveRoute]);
            $this->assertSame(1, $live['body']['total']);
            $this->assertSame('SC-000002', $live['body']['items'][0]['folio']);

            // Solo Prodifem autoriza, desde MezclasPro: Klini no puede decidir y refleja la autorización al sincronizar.
            $generated = \App\Models\PediatricIcuQuote::where('cbta_submission_id', $submission)->sole();
            $showPath = '/api/internal/v1/npt-quotes/'.$submission;
            $this->assertSame('pending', $send(['method' => 'GET', 'path' => $showPath] + $scoped)['body']['data']['authorization']['status']);
            $this->patch(route('pediatric-icu.quotes.decide', ['unit' => $unit->id, 'quote' => $generated->id]), ['decision' => 'approved', 'expected_cents' => 500])
                ->assertSessionHasErrors('quote');
            $this->assertSame('pending', $generated->fresh()->status);
            $quotationId = (int) substr($generated->payload['commercial_npt']['quotation_folio'], 4);
            $this->assertSame(200, $send(['method' => 'POST', 'path' => '/admin/solicitudes/cotizacion/'.$quotationId.'/autorizar'])['status']);
            $authorization = $send(['method' => 'GET', 'path' => $showPath] + $scoped)['body']['data']['authorization'];
            $this->assertSame('authorized', $authorization['status']);
            $this->assertNotNull($authorization['at']);
            $this->artisan('cbta:sync-npt-quotes')->assertSuccessful();
            $this->assertSame('approved', $generated->fresh()->status);
            $this->assertNull($generated->fresh()->decided_by);
            $this->assertSame(0, $send(['method' => 'GET', 'path' => $liveRoute])['nutrition_orders']);
            $this->assertSame(0, $live['nutrition_orders']);
            $this->assertDatabaseCount('provider_requests', 0);

            $revoke = route('superadmin.cbta-npt-links.revoke', $link);
            $this->get(route('superadmin.cbta-npt-links.index', ['unit' => $unit->id]))->assertOk()->assertSee('Desvincular hospital');
            $this->post($revoke)->assertSessionHasErrors('confirm_revoke');
            $this->post($revoke, ['confirm_revoke' => '1'])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('revoked', $link->fresh()->status);
            $this->assertDatabaseMissing('cbta_hospital_links', ['id' => $link->id]);
            $this->assertDatabaseHas('audit_logs', ['event' => 'cbta.hospital_link.revoked', 'auditable_id' => $unit->id]);
            $this->assertNull($unit->fresh()->nptLinkId());
            $this->assertSame('LEGACY', $legacy->fresh()->nptExternalCode());
            $this->assertSame(403, $send(['path' => $catalogPath, 'method' => 'GET', 'authorization' => 'Bearer '.$token, 'link' => $link->id])['status']);
            $this->post($revoke, ['confirm_revoke' => '1'])->assertRedirect()->assertSessionHasNoErrors();
            $this->get(route('superadmin.cbta-npt-links.index', ['unit' => $unit->id]))->assertOk()
                ->assertSeeInOrder(['Volver a vincular hospital', 'Destino anterior', 'Hospitales de MezclasPro', 'Historial de vínculos']);
            $this->post(route('superadmin.cbta-npt-links.store', $unit), [
                'hospital_id' => $peerConfig['hospital_id'], 'confirm' => '1', 'enable_npt' => '1',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertNotNull($unit->fresh()->nptLinkId());
            $this->assertNotSame($link->id, $unit->fresh()->nptLinkId());
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            proc_close($peer);
        }
    }

    private function readPeer($stream): array
    {
        $line = fgets($stream);
        $this->assertIsString($line, 'MezclasPro did not respond from the isolated subprocess.');

        return json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }
}
