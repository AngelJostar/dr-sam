<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuAccess;
use App\Models\PlatformModule;
use App\Models\User;
use App\Services\PediatricIcu\PediatricIcuAccessService;
use App\Services\Platform\DashboardRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PediatricIcuAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'operational', string $status = 'active'): User
    {
        return User::create([
            'name' => 'Usuario '.$role,
            'username' => fake()->unique()->userName(),
            'role' => $role,
            'module' => 'operational',
            'status' => $status,
        ]);
    }

    public function test_module_is_registered_and_administration_only_has_read_access(): void
    {
        $this->assertDatabaseHas('platform_modules', [
            'key' => 'pediatric_icu', 'target' => 'pediatric-icu.dashboard', 'enabled' => true,
        ]);
        $superadmin = $this->user('superadmin');
        $admin = $this->user('admin');
        $service = app(PediatricIcuAccessService::class);
        $registry = app(DashboardRegistry::class);
        $this->assertSame(route('pediatric-icu.dashboard'), $registry->modulesFor($superadmin)->firstWhere('key', 'pediatric_icu')['url']);
        $this->assertTrue($registry->modulesFor($admin)->contains('key', 'pediatric_icu'));
        $this->assertFalse($registry->modulesFor($this->user())->contains('key', 'pediatric_icu'));
        $this->actingAs($superadmin)->get(route('superadmin.dashboard'))->assertOk()
            ->assertSee('UCI Pediátrica')->assertSee(route('pediatric-icu.dashboard'));
        $this->get(route('superadmin.catalog', ['section' => 'modules', 'selected_module' => 'pediatric_icu']))
            ->assertOk()->assertSee('UCI Pediátrica');

        $unit = MedicalUnit::create(['name' => 'Hospital Norte']);
        MedicalUnit::create(['name' => 'Hospital Sur', 'status' => 'inactive']);
        $this->assertSame([$unit->id], $service->units($superadmin, true)->pluck('id')->all());
        $this->assertSame([$unit->id], $service->units($admin)->pluck('id')->all());
        $this->assertFalse($service->canAccess($admin, true));
        $this->assertFalse($service->units($admin, true)->exists());
        $this->assertFalse($service->canAccess(null));
    }

    public function test_only_an_active_superadmin_can_administer_hospital_permissions(): void
    {
        $this->get(route('superadmin.pediatric-icu.access'))->assertRedirect(route('login'));
        foreach ([$this->user(), $this->user('admin'), $this->user('superadmin', 'inactive')] as $user) {
            $this->actingAs($user)->get(route('superadmin.pediatric-icu.access'))->assertForbidden();
            $this->post(route('superadmin.pediatric-icu.access.store'))->assertForbidden();
        }
        $this->actingAs($this->user('superadmin'));
        $url = route('superadmin.pediatric-icu.access.store');
        $valid = ['user_id' => $this->user()->id, 'medical_unit_id' => MedicalUnit::create(['name' => 'Norte'])->id,
            'profile' => 'read', 'active' => 1];
        $this->post($url, ['profile' => 'superadmin'] + $valid)->assertSessionHasErrors('profile');
        $this->post($url, ['user_id' => $this->user('admin')->id] + $valid)->assertSessionHasErrors('user_id');
        $this->post($url, ['user_id' => $this->user('doctor', 'inactive')->id] + $valid)->assertSessionHasErrors('user_id');
        $inactive = MedicalUnit::create(['name' => 'Cerrado', 'status' => 'inactive']);
        $this->post($url, ['medical_unit_id' => $inactive->id] + $valid)->assertSessionHasErrors('medical_unit_id');
        $this->post($url, ['active' => 0] + $valid)->assertSessionHasErrors('user_id');
        $this->assertDatabaseCount('pediatric_icu_accesses', 0);
    }

    public function test_read_write_revocation_and_module_status_are_enforced_by_hospital(): void
    {
        $superadmin = $this->user('superadmin');
        $user = $this->user();
        $a = MedicalUnit::create(['name' => 'Hospital Norte', 'clues' => 'NORTE123']);
        $b = MedicalUnit::create(['name' => 'Hospital Sur']);
        MedicalUnit::create(['name' => 'Otro hospital']);
        $service = app(PediatricIcuAccessService::class);
        $url = route('superadmin.pediatric-icu.access.store');
        $read = ['user_id' => $user->id, 'medical_unit_id' => $a->id, 'profile' => 'read', 'active' => 1];
        $operator = ['medical_unit_id' => $b->id, 'profile' => 'operator'] + $read;
        $this->actingAs($superadmin)->post($url, $read)->assertSessionHasNoErrors();
        $this->assertFalse($service->canAccess($user, true));
        $this->post($url, $operator)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['event' => 'pediatric_icu.access.updated', 'user_id' => $superadmin->id]);
        $this->get(route('superadmin.pediatric-icu.access', ['q' => $user->username, 'hospital' => 'NORTE123']))
            ->assertOk()->assertSee('Hospital Norte')->assertDontSee('Hospital Sur')->assertSee($user->username);
        $this->assertTrue(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'pediatric_icu'));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $service->units($user)->pluck('id')->all());
        $this->assertSame([$b->id], $service->units($user, true)->pluck('id')->all());
        $this->post($url, ['profile' => 'read'] + $operator)->assertSessionHasNoErrors();
        $this->assertFalse($service->canAccess($user, true));
        $this->post($url, ['active' => 0] + $read)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pediatric_icu_accesses', 2);
        $this->assertSame([$b->id], $service->units($user)->pluck('id')->all());
        $this->assertSame('operational', $user->fresh()->role);
        $user->update(['status' => 'inactive']);
        $this->assertFalse($service->canAccess($user));
        $user->update(['status' => 'active']);
        $b->update(['status' => 'inactive']);
        $this->assertFalse($service->canAccess($user));
        $this->assertFalse(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'pediatric_icu'));
        $b->update(['status' => 'active']);
        PlatformModule::where('key', 'pediatric_icu')->update(['enabled' => false]);
        $this->assertFalse($service->canAccess($superadmin));
        $this->assertFalse($service->units($user)->exists());
        $this->assertTrue(PediatricIcuAccess::where('medical_unit_id', $b->id)->firstOrFail()->active);
    }
}
