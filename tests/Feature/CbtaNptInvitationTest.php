<?php

namespace Tests\Feature;

use App\Models\CbtaNptInvitation;
use App\Models\MedicalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CbtaNptInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_destination_search_queries_the_remote_directory_and_requires_a_superadmin(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_admin_token' => 'admin']);
        $admin = User::create(['name' => 'QA', 'username' => 'links-search-qa', 'role' => 'superadmin', 'status' => 'active']);
        $doctor = User::create(['name' => 'Doctor', 'username' => 'links-search-doctor', 'role' => 'doctor', 'status' => 'active']);
        Http::preventStrayRequests();
        Http::fake(['*/hospitals*' => Http::response(['data' => ['items' => [[
            'id' => 99, 'name' => 'Hospital Municipal Temoaya', 'municipality' => 'Temoaya',
            'institutions' => ['IMSS Bienestar'], 'npt_available' => true, 'external_code' => 'internal',
        ]], 'more' => false]])]);
        $url = route('superadmin.cbta-npt-links.hospitals', ['q' => 'Temoaya']);
        $this->actingAs($doctor)->getJson($url)->assertForbidden();
        Http::assertNothingSent();
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('items.0.id', 99)
            ->assertJsonPath('items.0.name', 'Hospital Municipal Temoaya')->assertJsonMissingPath('items.0.external_code');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'q=Temoaya')
            && $request->hasHeader('Authorization', 'Bearer admin'));
        $this->getJson(route('superadmin.cbta-npt-links.hospitals', ['page' => 2]))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'page=2'));
    }

    public function test_directory_uses_the_superadmin_layout_without_allowing_links_in_browse_mode(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_admin_token' => 'admin']);
        $admin = User::create(['name' => 'QA', 'username' => 'links-layout-qa', 'role' => 'superadmin', 'status' => 'active']);
        Http::preventStrayRequests();
        Http::fake(['*/hospitals*' => Http::response(['data' => ['items' => [[
            'id' => 99, 'name' => 'Hospital Municipal Temoaya', 'municipality' => 'Temoaya',
            'institutions' => ['IMSS Bienestar'], 'clues' => null, 'npt_available' => true,
        ]], 'more' => true]])]);

        $this->actingAs($admin)->get(route('superadmin.cbta-npt-links.index', ['q' => 'Temoaya']))
            ->assertOk()->assertSee('superadmin-native-topbar')->assertSee('superadmin-native-sidebar')
            ->assertSee('superadmin-native-catalog-table')->assertSee('Hospital Municipal Temoaya')
            ->assertSee('IMSS Bienestar')->assertSee('Siguiente')->assertDontSee('Vincular hospitales');
    }

    public function test_hospital_link_without_any_service_needs_no_clues_and_does_not_override_legacy(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'orders', 'cbta.npt_link_admin_token' => 'admin']);
        $admin = User::create(['name' => 'QA', 'username' => 'npt-link-qa', 'role' => 'superadmin', 'status' => 'active']);
        $doctor = User::create(['name' => 'Doctor', 'username' => 'qa-doctor', 'role' => 'doctor', 'status' => 'active']);
        $unit = MedicalUnit::create(['name' => 'Hospital QA', 'status' => 'active']);
        $legacy = MedicalUnit::create(['name' => 'Hospital existente', 'status' => 'active', 'cbta_external_code' => 'LEGACY']);
        Http::preventStrayRequests();
        Http::fake([
            '*/hospitals/8' => Http::response(['data' => ['id' => 8, 'external_code' => 'LEGACY']]),
            '*/hospitals/9' => Http::response(['data' => ['id' => 9, 'external_code' => null]]),
            '*/activate' => fn ($r) => Http::response(['data' => [
                'id' => $r['id'], 'hospital_link_id' => $r['id'], 'hospital_id' => 9, 'status' => 'accepted',
                'scope' => 'hospital', 'npt_enabled' => false, 'external_code' => null,
            ]]),
        ]);
        $payload = ['hospital_id' => 9, 'confirm' => '1'];
        $this->actingAs($doctor)->post(route('superadmin.cbta-npt-links.store', $unit), $payload)->assertForbidden();
        Http::assertNothingSent();
        $this->actingAs($admin)->post(route('superadmin.cbta-npt-links.store', $legacy), $payload)->assertConflict();
        $this->post(route('superadmin.cbta-npt-links.store', $unit), ['hospital_id' => 8, 'confirm' => '1'])->assertConflict();
        $this->post(route('superadmin.cbta-npt-links.store', $unit), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $link = CbtaNptInvitation::sole();
        $this->assertDatabaseHas('cbta_hospital_links', ['id' => $link->id, 'medical_unit_id' => $unit->id, 'remote_hospital_id' => 9]);
        $this->assertSame('accepted', $link->status);
        $this->assertNull($unit->fresh()->nptExternalCode());
        $this->assertNull($unit->fresh()->nptLinkId());
        $this->assertSame('LEGACY', $legacy->fresh()->cbta_external_code);
        $this->post(route('superadmin.cbta-npt-links.store', $unit), $payload)->assertConflict();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/activate') && $r['enable_npt'] === false
            && $r->hasHeader('Authorization', 'Bearer admin'));
    }
}
