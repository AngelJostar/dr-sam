<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CbtaNptCluesMatchTest extends TestCase
{
    use RefreshDatabase;

    private function remote(array $extra = []): array
    {
        return array_replace([
            'municipality' => 'Temoaya', 'institutions' => ['IMSS Bienestar'], 'external_code' => null,
        ], $extra);
    }

    private function fakeMezclasPro(array $activation = []): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'orders', 'cbta.npt_link_admin_token' => 'admin']);
        Http::preventStrayRequests();
        Http::fake([
            '*/hospitals/90' => Http::response(['data' => $this->remote(['id' => 90, 'name' => 'Hospital A'])]),
            '*/hospitals/92' => Http::response(['data' => $this->remote(['id' => 92, 'name' => 'Hospital sin NPT'])]),
            '*/activate' => fn ($r) => ($activation['status'] ?? 200) !== 200
                ? Http::response(['message' => 'conflicto'], $activation['status'])
                : Http::response(['data' => [
                    'id' => $r['id'], 'hospital_link_id' => $r['id'], 'hospital_id' => $r['hospital_id'], 'status' => 'accepted',
                    'scope' => 'hospital', 'npt_enabled' => true, 'external_code' => 'KL-NPT-'.strtoupper($r['id']),
                ]]),
            '*/hospitals*' => Http::response(['data' => ['items' => [
                $this->remote(['id' => 90, 'name' => 'Hospital A', 'clues' => ' mcimb000123', 'npt_available' => true]),
                $this->remote(['id' => 92, 'name' => 'Hospital sin NPT', 'clues' => 'MCIMB000555', 'npt_available' => false]),
                $this->remote(['id' => 71, 'name' => 'Hospital ya usado', 'clues' => 'MCIMB000321', 'npt_available' => true]),
                $this->remote(['id' => 81, 'name' => 'Gemelo 1', 'clues' => 'MCIMB000777', 'npt_available' => true]),
                $this->remote(['id' => 82, 'name' => 'Gemelo 2', 'clues' => 'MCIMB000777', 'npt_available' => true]),
            ], 'more' => false]]),
            '*/klini-npt-links/*' => fn ($r) => Http::response(['data' => [
                'id' => basename($r->url()), 'status' => 'accepted', 'external_code' => 'KL-NPT-'.strtoupper(basename($r->url())),
            ]]),
        ]);
    }

    private function units(): array
    {
        return [
            'ready' => MedicalUnit::create(['name' => 'Unidad A', 'status' => 'active', 'clues' => 'MCIMB000123']),
            'none' => MedicalUnit::create(['name' => 'Unidad sin pareja', 'status' => 'active', 'clues' => 'MCIMB000999']),
            'blank' => MedicalUnit::create(['name' => 'Unidad sin CLUES', 'status' => 'active']),
            'no_npt' => MedicalUnit::create(['name' => 'Unidad sin NPT', 'status' => 'active', 'clues' => 'mcimb000555']),
            'taken' => MedicalUnit::create(['name' => 'Unidad con hospital usado', 'status' => 'active', 'clues' => 'MCIMB000321']),
            'twin_a' => MedicalUnit::create(['name' => 'Unidad gemela A', 'status' => 'active', 'clues' => 'MCIMB000777']),
            'twin_b' => MedicalUnit::create(['name' => 'Unidad gemela B', 'status' => 'active', 'clues' => 'MCIMB000777']),
            'inactive' => MedicalUnit::create(['name' => 'Unidad inactiva', 'status' => 'inactive', 'clues' => 'MCIMB000123']),
        ];
    }

    private function admin(): User
    {
        return User::firstOrCreate(['username' => 'clues-qa'], ['name' => 'QA', 'role' => 'superadmin', 'status' => 'active']);
    }

    public function test_matches_screen_proposes_only_exact_unique_clues_and_flags_everything_else(): void
    {
        $this->fakeMezclasPro();
        $units = $this->units();
        $otherUnit = MedicalUnit::create(['name' => 'Ya vinculada', 'status' => 'active', 'clues' => 'MCIMB000321X']);
        DB::table('cbta_hospital_links')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'medical_unit_id' => $otherUnit->id, 'remote_hospital_id' => 71,
            'linked_by' => $this->admin()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $doctor = User::create(['name' => 'Doctor', 'username' => 'clues-doctor', 'role' => 'doctor', 'status' => 'active']);

        $this->actingAs($doctor)->get(route('superadmin.cbta-npt-links.matches'))->assertForbidden();
        Http::assertNothingSent();

        $response = $this->actingAs($this->admin())->get(route('superadmin.cbta-npt-links.matches'))->assertOk();
        $response->assertSee('Lista para vincular')->assertSee('Hospital A')
            ->assertSee('Sin coincidencia en MezclasPro')->assertSee('La unidad no tiene CLUES')
            ->assertSee('Hospital sin NPT habilitado')->assertSee('Hospital ya vinculado a otra unidad')
            ->assertSee('CLUES repetida entre unidades de Klini')->assertSee('Vincular 1 unidad')
            ->assertDontSee('Unidad inactiva');
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'name="units[]"'));
        $this->assertStringContainsString('value="'.$units['ready']->id.'"', $html);
        Http::assertSent(function ($request) {
            $url = urldecode($request->url());

            return str_contains($url, 'clues[0]=') && str_contains($url, 'MCIMB000123') && $request->hasHeader('Authorization', 'Bearer admin')
                && ! str_contains($url, 'clues[]=&') && substr_count($url, 'MCIMB000777') === 1;
        });
    }

    public function test_confirming_links_only_ready_units_and_recomputes_the_destination_server_side(): void
    {
        $this->fakeMezclasPro();
        $units = $this->units();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('superadmin.cbta-npt-links.matches.confirm'), ['units' => [$units['ready']->id]])
            ->assertSessionHasErrors('confirm');
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/activate'));

        $this->post(route('superadmin.cbta-npt-links.matches.confirm'), [
            'confirm' => '1', 'units' => [$units['ready']->id, $units['none']->id, $units['no_npt']->id, $units['twin_a']->id, 99999],
        ])->assertRedirect(route('superadmin.cbta-npt-links.matches'))
            ->assertSessionHas('batch.linked.0.name', 'Unidad A')->assertSessionHas('batch.linked.0.hospital', 'Hospital A');

        $this->assertCount(1, session('batch.linked'));
        $this->assertCount(4, session('batch.skipped'));
        $this->assertDatabaseHas('cbta_hospital_links', ['medical_unit_id' => $units['ready']->id, 'remote_hospital_id' => 90]);
        $this->assertDatabaseCount('cbta_hospital_links', 1);
        $this->assertNotNull($units['ready']->fresh()->nptExternalCode());
        $this->assertNull($units['none']->fresh()->nptExternalCode());
        $this->assertNull($units['no_npt']->fresh()->nptExternalCode());
        $this->assertDatabaseHas('audit_logs', ['event' => 'cbta.hospital_link.by_clues', 'user_id' => $admin->id]);
        // Lista por CLUES, consulta del hospital, activación y verificación operativa del vínculo.
        Http::assertSentCount(4);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/activate') && $r['hospital_id'] === 90
            && $r['enable_npt'] === true && $r['klini_unit_reference'] === (string) $units['ready']->id
            && $r->hasHeader('Authorization', 'Bearer admin'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/activate') && in_array($r['hospital_id'], [92, 81, 82], true));

        $this->get(route('superadmin.cbta-npt-links.matches'))->assertOk()->assertSee('Unidad sin pareja');
    }

    public function test_a_remote_conflict_is_reported_for_that_unit_without_linking_it(): void
    {
        $this->fakeMezclasPro(['status' => 409]);
        $units = $this->units();

        $this->actingAs($this->admin())->post(route('superadmin.cbta-npt-links.matches.confirm'), [
            'confirm' => '1', 'units' => [$units['ready']->id],
        ])->assertRedirect()->assertSessionHas('batch.failed.0.name', 'Unidad A');

        $this->assertCount(0, session('batch.linked'));
        $this->assertStringContainsString('MezclasPro detectó un vínculo existente', session('batch.failed.0.message'));
        $this->assertDatabaseCount('cbta_hospital_links', 0);
        $this->assertNull($units['ready']->fresh()->nptExternalCode());
    }

    public function test_batch_linking_is_blocked_until_the_admin_credential_exists(): void
    {
        config(['cbta.npt_link_admin_token' => null]);
        Http::preventStrayRequests();
        $units = $this->units();

        $this->actingAs($this->admin())->get(route('superadmin.cbta-npt-links.matches'))->assertOk()
            ->assertSee('configura la credencial administrativa');
        $this->post(route('superadmin.cbta-npt-links.matches.confirm'), ['confirm' => '1', 'units' => [$units['ready']->id]])
            ->assertStatus(503);
        Http::assertNothingSent();
    }
}
