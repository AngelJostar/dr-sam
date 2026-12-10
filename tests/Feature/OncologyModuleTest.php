<?php

namespace Tests\Feature;

use App\Models\{OncologyAccess, OncologyRecord, PlatformModule, User};
use App\Services\Oncology\OncologyRecordValidator;
use App\Services\Platform\DashboardRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OncologyModuleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'operational', string $status = 'active'): User
    {
        return User::create(['name' => 'Usuario '.$role, 'username' => fake()->unique()->userName(), 'role' => $role, 'module' => 'operational', 'status' => $status]);
    }

    private function grant(User $user, string $profile = 'read'): OncologyAccess
    {
        return OncologyAccess::create(['user_id' => $user->id, 'profile' => $profile, 'active' => true]);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['key' => 'klini.oncologia.precio.v1.general.cat-001', 'version' => 0, 'value' => ['cents' => 48000, 'validFrom' => '2026-12-10']], $changes);
    }

    public function test_module_is_native_registered_and_protected_including_direct_requests(): void
    {
        $this->get(route('oncology.dashboard'))->assertRedirect(route('login'));
        $this->postJson(route('oncology.records.store'), $this->payload())->assertUnauthorized();
        foreach (['operational', 'doctor', 'patient'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('oncology.dashboard'))->assertForbidden();
            $this->postJson(route('oncology.records.store'), $this->payload())->assertForbidden();
            $this->get(route('superadmin.oncology.access'))->assertForbidden();
            $this->assertFalse(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'oncology'));
        }
        $this->actingAs($this->user('admin'))->get(route('oncology.dashboard'))->assertOk()->assertSee('Acceso de consulta.');
        $this->postJson(route('oncology.records.store'), $this->payload())->assertForbidden();
        $this->get(route('superadmin.oncology.access'))->assertForbidden();
        $admin = $this->user('superadmin');
        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertOk()->assertSee('Centro oncológico')->assertSee(route('oncology.dashboard'));
        $this->assertDatabaseHas('platform_modules', ['key' => 'oncology', 'enabled' => true]);
        $page = $this->get(route('oncology.dashboard'))->assertOk()->assertSee('oncology-context')->assertSee('Demostración')
            ->assertSee('Administrar accesos')->assertDontSee('demo-andrea')->assertDontSee('<iframe', false)
            ->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
    }

    public function test_superadmin_can_assign_change_and_revoke_access_without_changing_the_account_role(): void
    {
        $user = $this->user('doctor');
        $this->actingAs($this->user('superadmin'))->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'read', 'active' => true])->assertSessionHasNoErrors();
        $this->assertSame('doctor', $user->fresh()->role);
        $this->assertDatabaseHas('oncology_accesses', ['user_id' => $user->id, 'profile' => 'read', 'active' => true]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'oncology.access.updated']);
        $this->get(route('superadmin.oncology.access'))->assertOk()->assertSee($user->username);
        $this->actingAs($user)->get(route('oncology.dashboard'))->assertOk()->assertSee('Acceso de consulta.')->assertDontSee('Administrar accesos');
        $this->assertTrue(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'oncology'));
        $this->postJson(route('oncology.records.store'), $this->payload())->assertForbidden();
        $this->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'operator', 'active' => true])->assertForbidden();
        $admin = $this->user('superadmin');
        $this->actingAs($admin)->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'operator', 'active' => true])->assertSessionHasNoErrors();
        $this->actingAs($user)->postJson(route('oncology.records.store'), $this->payload())->assertOk();
        $this->actingAs($admin)->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'operator', 'active' => false])->assertSessionHasNoErrors();
        $this->actingAs($user)->get(route('oncology.dashboard'))->assertForbidden();
        $this->postJson(route('oncology.records.store'), $this->payload(['version' => 1]))->assertForbidden();
    }

    public function test_shared_records_survive_reload_and_stale_writes_do_not_overwrite_other_changes(): void
    {
        $operator = $this->user();
        $this->grant($operator, 'operator');
        $this->actingAs($operator)->postJson(route('oncology.records.store'), $this->payload())->assertOk()->assertJsonPath('version', 1);
        $this->postJson(route('oncology.records.store'), $this->payload(['value' => ['cents' => 1, 'validFrom' => '2026-12-10']]))->assertStatus(409);
        $this->assertSame(48000, OncologyRecord::firstOrFail()->value['cents']);
        $reader = $this->user();
        $this->grant($reader);
        $this->actingAs($reader)->get(route('oncology.dashboard'))->assertOk()->assertSee('"cents":48000', false);
        $this->assertDatabaseHas('audit_logs', ['event' => 'oncology.demo.updated']);
    }

    public function test_inactive_accounts_disabled_module_and_revoked_distributor_are_denied(): void
    {
        $user = $this->user('provider');
        $user->update(['module' => 'provider_medicines']);
        $access = $this->grant($user, 'operator');
        $this->assertTrue(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'oncology'));
        $user->update(['status' => 'inactive']);
        $this->actingAs($user)->get(route('oncology.dashboard'))->assertForbidden();
        $user->update(['status' => 'active']);
        $module = PlatformModule::updateOrCreate(['key' => 'oncology'], ['label' => 'Centro oncológico', 'enabled' => false, 'target' => 'oncology.dashboard', 'roles' => ['superadmin']]);
        $this->get(route('oncology.dashboard'))->assertForbidden();
        $this->assertFalse(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'oncology'));
        $this->actingAs($this->user('superadmin'))->get(route('oncology.dashboard'))->assertForbidden();
        $this->get(route('superadmin.oncology.access'))->assertOk();
        $module->update(['enabled' => true]);
        $access->update(['active' => false]);
        $this->actingAs($user)->get(route('oncology.dashboard'))->assertForbidden();
        $this->actingAs($this->user('superadmin', 'inactive'))->get(route('superadmin.oncology.access'))->assertForbidden();
    }

    public function test_invalid_records_and_access_profiles_are_rejected(): void
    {
        $admin = $this->user('superadmin');
        $user = $this->user();
        $this->actingAs($admin);
        $this->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'superadmin', 'active' => true])->assertSessionHasErrors('profile');
        $this->postJson(route('oncology.records.store'), $this->payload(['key' => 'klini.centro-oncologico.usuarios.1']))->assertUnprocessable();
        $this->postJson(route('oncology.records.store'), $this->payload(['value' => ['cents' => -1, 'validFrom' => 'not-a-date']]))->assertUnprocessable();
        $this->postJson(route('oncology.records.store'), $this->payload(['key' => 'klini.centro-oncologico.catalogo.producto.v1.cat-001', 'value' => ['id' => 'cat-002', 'product' => 'Prueba', 'active' => true]]))->assertUnprocessable();
        $this->assertDatabaseCount('oncology_records', 0);
        $this->assertDatabaseCount('oncology_accesses', 0);
    }

    public function test_schedule_validates_chairs_patients_hours_and_overlaps_on_the_server(): void
    {
        $this->actingAs($this->user('superadmin'));
        $visit = ['id' => 'a1', 'patient' => 0, 'branch' => 'valle', 'chair' => 1, 'start' => 480, 'end' => 600, 'status' => 0, 'date' => '2026-12-10'];
        $schedule = ['visits' => [$visit], 'blocks' => [], 'hours' => []];
        $payload = $this->payload(['key' => OncologyRecordValidator::SCHEDULE, 'value' => $schedule]);
        $this->postJson(route('oncology.records.store'), $payload)->assertOk();
        $payload['version'] = 1;
        foreach ([['id' => 'a2', 'patient' => 1], ['id' => 'a2', 'branch' => 'roma'], ['id' => 'a2', 'patient' => 1, 'branch' => 'roma', 'chair' => 4]] as $overrides) {
            $payload['value']['visits'] = [$visit, array_replace($visit, $overrides)];
            $this->postJson(route('oncology.records.store'), $payload)->assertUnprocessable();
        }
        $payload['value'] = $schedule;
        $payload['value']['visits'] = ['not-a-list' => $visit];
        $this->postJson(route('oncology.records.store'), $payload)->assertUnprocessable();
        $payload['value'] = $schedule;
        $payload['value']['hours']['valle|2026-12-10'] = ['start' => 480, 'end' => 1080, 'closed' => true];
        $this->postJson(route('oncology.records.store'), $payload)->assertUnprocessable();
        $this->assertSame(1, OncologyRecord::firstOrFail()->version);
    }
}
