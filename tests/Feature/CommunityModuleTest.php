<?php

namespace Tests\Feature;

use App\Models\PlatformModule;
use App\Models\User;
use App\Services\Platform\DashboardRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityModuleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::query()->create([
            'name' => 'Usuario de prueba', 'username' => 'community.'.$role,
            'email' => $role.'@community.test', 'role' => $role,
            'module' => $role === 'patient' ? 'patient' : 'superadmin', 'status' => 'active',
        ]);
    }

    public function test_retired_module_is_not_exposed_even_with_existing_configuration(): void
    {
        PlatformModule::query()->create([
            'key' => 'community_admin', 'label' => 'Administrador de Comunidades',
            'target' => 'community.dashboard', 'enabled' => true, 'roles' => ['superadmin'],
        ]);
        $user = $this->user('superadmin');
        $this->actingAs($user)->get('/superadmin')->assertOk()->assertDontSee('Administrador de Comunidades');
        $this->get('/superadmin/catalogo/modules?selected_module=community_admin')->assertOk()->assertDontSee('Administrador de Comunidades');
        $this->get('/communities/admin')->assertNotFound();
        $this->get('/communities')->assertNotFound();
        $this->getJson('/communities/activities')->assertNotFound();
        $this->postJson('/communities/activities')->assertNotFound();
        $this->assertFalse(app(DashboardRegistry::class)->modulesFor($user)->contains('key', 'community_admin'));
        $this->assertDatabaseHas('platform_modules', ['key' => 'community_admin']);
    }
}
