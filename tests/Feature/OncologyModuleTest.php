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
        $this->get(route('superadmin.oncology.access'))->assertRedirect(route('login'));
        $this->postJson(route('oncology.records.store'), $this->payload())->assertUnauthorized();
        foreach (['operational', 'doctor', 'patient'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('oncology.dashboard'))->assertForbidden();
            $this->postJson(route('oncology.records.store'), $this->payload())->assertForbidden();
            $this->get(route('superadmin.oncology.access'))->assertForbidden();
            $this->assertFalse(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'oncology'));
        }
        $this->actingAs($this->user('admin'))->get(route('oncology.dashboard'))->assertOk()->assertSee('"canEdit":false', false);
        $this->postJson(route('oncology.records.store'), $this->payload())->assertForbidden();
        $this->get(route('superadmin.oncology.access'))->assertForbidden();
        $admin = $this->user('superadmin');
        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertOk()->assertSee('Centro oncológico')->assertSee(route('oncology.dashboard'));
        $this->assertDatabaseHas('platform_modules', ['key' => 'oncology', 'enabled' => true]);
        $page = $this->get(route('oncology.dashboard'))->assertOk()->assertSee('oncology-context')->assertSee('Datos de demostración')
            ->assertDontSee('oncology-demo-note')->assertDontSee('Tus cambios se guardan en Klini')
            ->assertSee('id="oncology-message"', false)->assertSee('Cerrar aviso')
            ->assertSee('Administrar accesos')->assertSee(route('superadmin.oncology.access'))
            ->assertDontSee('demo-andrea')->assertDontSee('<iframe', false)
            ->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
    }

    public function test_access_management_uses_the_oncology_workspace_and_filters_assignable_accounts(): void
    {
        $admin = $this->user('superadmin');
        $candidate = $this->user('doctor');
        $candidate->update(['name' => 'Equipo Infusión Norte']);
        $this->user('doctor', 'inactive')->update(['name' => 'Equipo Infusión Inactivo']);
        $operator = $this->user();
        $access = $this->grant($operator, 'operator');

        $page = $this->actingAs($admin)
            ->get(route('superadmin.oncology.access', ['q' => 'Equipo Infusión']))
            ->assertOk()
            ->assertSee('css/oncology-center.css')
            ->assertSee('css/oncology-access.css')
            ->assertDontSee('superadmin-native-screen')
            ->assertSeeInOrder([
                'Operación central', route('oncology.dashboard').'#sucursal', 'Mi sucursal', 'class="central-menu"',
                route('oncology.dashboard').'#administracion', 'Administración', route('superadmin.oncology.access'),
                'aria-current="page"', 'Usuarios y accesos', 'class="hero"', '<h1>Usuarios y accesos',
            ], false)
            ->assertSee('class="infusion-grid access-grid"', false)
            ->assertSee('name="q"', false)
            ->assertSee('action="'.route('superadmin.oncology.access.store').'"', false)
            ->assertSee('name="user_id"', false)
            ->assertSee('name="profile" form="access-'.$access->id.'"', false)
            ->assertSee('name="active" form="access-'.$access->id.'"', false)
            ->assertSee('id="access-'.$access->id.'" method="POST"', false)
            ->assertSee($candidate->username)
            ->assertDontSee('Equipo Infusión Inactivo')
            ->assertSee($operator->username)
            ->assertViewHas('candidates', fn ($accounts) => $accounts->modelKeys() === [$candidate->id]);

        $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
    }

    public function test_access_list_combines_account_profile_and_revocation_filters(): void
    {
        $revoked = $this->grant($this->user('doctor'), 'operator');
        $revoked->update(['active' => false]);
        $this->grant($this->user('doctor'), 'operator');
        $this->grant($this->user('doctor'), 'read')->update(['active' => false]);
        $this->grant($this->user('operational'), 'operator')->update(['active' => false]);

        $this->actingAs($this->user('superadmin'))
            ->get(route('superadmin.oncology.access', ['filter' => 'Usuario doctor', 'profile' => 'operator', 'active' => '0']))
            ->assertOk()
            ->assertSee('Limpiar')
            ->assertViewHas('accesses', fn ($accesses) => $accesses->getCollection()->modelKeys() === [$revoked->id]);
    }

    public function test_superadmin_can_assign_change_and_revoke_access_without_changing_the_account_role(): void
    {
        $user = $this->user('doctor');
        $this->actingAs($this->user('superadmin'))->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'read', 'active' => true])->assertSessionHasNoErrors();
        $this->assertSame('doctor', $user->fresh()->role);
        $this->assertDatabaseHas('oncology_accesses', ['user_id' => $user->id, 'profile' => 'read', 'active' => true]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'oncology.access.updated']);
        $this->get(route('superadmin.oncology.access'))->assertOk()->assertSee($user->username);
        $this->actingAs($user)->get(route('oncology.dashboard'))->assertOk()->assertSee('"canEdit":false', false)->assertDontSee('Administrar accesos');
        $this->assertTrue(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'oncology'));
        $this->postJson(route('oncology.records.store'), $this->payload())->assertForbidden();
        $this->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'operator', 'active' => true])->assertForbidden();
        $admin = $this->user('superadmin');
        $this->actingAs($admin)->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'operator', 'active' => true])->assertSessionHasNoErrors();
        $this->actingAs($user)->postJson(route('oncology.records.store'), $this->payload())->assertOk();
        $this->get(route('oncology.dashboard'))->assertOk()->assertDontSee(route('superadmin.oncology.access'));
        $this->get(route('superadmin.oncology.access'))->assertForbidden();
        $this->post(route('superadmin.oncology.access.store'), ['user_id' => $user->id, 'profile' => 'operator', 'active' => false])->assertForbidden();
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

    public function test_price_lists_and_assignments_persist_with_a_server_owned_creation_date(): void
    {
        $this->actingAs($this->user('superadmin'));
        $key = OncologyRecordValidator::PRICE_LIST_PREFIX.'lista-nueva';
        $value = ['id' => 'lista-nueva', 'name' => 'Convenio hospital', 'category' => 'Oncológicos',
            'type' => 'Convenio', 'active' => true, 'central' => 'CDMX', 'warehouse' => 'Almacén central',
            'institutions' => ['Institución de prueba'], 'hospitals' => ['Hospital de prueba'], 'createdAt' => '2001-01-01'];
        $this->postJson(route('oncology.records.store'), ['key' => $key, 'version' => 0, 'value' => $value])
            ->assertOk()->assertJsonPath('version', 1)->assertJsonPath('value.createdAt', now()->toDateString());
        $date = OncologyRecord::where('key', $key)->firstOrFail()->value['createdAt'];
        $value['name'] = 'Convenio actualizado';
        $value['active'] = false;
        $value['hospitals'] = ['Hospital uno', 'Hospital dos'];
        $value['createdAt'] = '2099-12-31';
        $this->postJson(route('oncology.records.store'), ['key' => $key, 'version' => 1, 'value' => $value])
            ->assertOk()->assertJsonPath('value.createdAt', $date)->assertJsonPath('value.hospitals.1', 'Hospital dos');
        $this->postJson(route('oncology.records.store'), ['key' => $key, 'version' => 1, 'value' => $value])->assertStatus(409);
        $reader = $this->user();
        $this->grant($reader);
        $this->actingAs($reader)->get(route('oncology.dashboard'))->assertOk()->assertSee('Convenio actualizado')->assertSee('Hospital dos');
        $this->postJson(route('oncology.records.store'), ['key' => $key, 'version' => 2, 'value' => $value])->assertForbidden();
        $this->assertSame(2, OncologyRecord::where('key', $key)->firstOrFail()->version);
    }

    public function test_prices_remain_independent_between_existing_and_new_lists(): void
    {
        $this->actingAs($this->user('superadmin'));
        $this->postJson(route('oncology.records.store'), $this->payload(['key' => 'klini.oncologia.precio.v1.no-existe.cat-001']))->assertUnprocessable();
        $value = ['id' => 'general', 'name' => 'Lista general actualizada', 'category' => 'Mixta',
            'type' => 'Principal', 'active' => true, 'institutions' => [], 'hospitals' => []];
        $this->postJson(route('oncology.records.store'), ['key' => OncologyRecordValidator::PRICE_LIST_PREFIX.'general', 'version' => 0, 'value' => $value])
            ->assertOk()->assertJsonPath('value.createdAt', null);
        $value['id'] = 'lista-prueba';
        $this->postJson(route('oncology.records.store'), ['key' => OncologyRecordValidator::PRICE_LIST_PREFIX.'lista-prueba', 'version' => 0, 'value' => $value])->assertOk();
        foreach (['general' => 48000, 'nube' => 45500, 'lista-prueba' => 51000] as $list => $cents) {
            $key = 'klini.oncologia.precio.v1.'.$list.'.cat-001';
            $this->postJson(route('oncology.records.store'), $this->payload(['key' => $key, 'value' => ['cents' => $cents, 'validFrom' => '2026-12-11']]))->assertOk();
            $this->assertSame($cents, OncologyRecord::where('key', $key)->firstOrFail()->value['cents']);
        }
    }

    public function test_price_list_validation_rejects_mismatched_ids_unknown_types_and_invalid_assignments(): void
    {
        $this->actingAs($this->user('superadmin'));
        $value = ['id' => 'prueba', 'name' => 'Lista prueba', 'category' => 'Oncológicos',
            'type' => 'Principal', 'active' => true, 'institutions' => [], 'hospitals' => []];
        foreach ([['id' => 'otra'], ['name' => ''], ['category' => 'Desconocida'], ['type' => 'Otro'],
            ['hospitals' => ['Hospital', 'hospital']], ['institutions' => ['one' => 'Institución']],
            ['institutions' => [str_repeat('x', 201)]], ['hospitals' => array_map(fn ($i) => 'Hospital '.$i, range(1, 101))]] as $changes) {
            $this->postJson(route('oncology.records.store'), ['key' => OncologyRecordValidator::PRICE_LIST_PREFIX.'prueba', 'version' => 0, 'value' => array_replace($value, $changes)])
                ->assertUnprocessable();
        }
        $this->assertDatabaseCount('oncology_records', 0);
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
