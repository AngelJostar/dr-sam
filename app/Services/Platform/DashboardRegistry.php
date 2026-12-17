<?php

namespace App\Services\Platform;

use App\Enums\UserRole;
use App\Models\PlatformModule;
use App\Models\User;
use App\Services\Oncology\OncologyAccessService;
use App\Services\PediatricIcu\PediatricIcuAccessService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

class DashboardRegistry
{
    public function modulesFor(User $user): Collection
    {
        $role = UserRole::tryFrom($user->role);
        $accessServices = [
            'oncology' => OncologyAccessService::class,
            'pediatric_icu' => PediatricIcuAccessService::class,
        ];
        $moduleRows = PlatformModule::query()
            ->get()
            ->keyBy('key');

        $modules = collect(config('drsam.modules', []))
            ->filter(fn (array $module, string $key) => $moduleRows->get($key)?->enabled ?? true)
            ->map(fn (array $module, string $key) => [
                'key' => $key,
                'label' => $moduleRows->get($key)?->label ?? $module['label'],
                'target' => $moduleRows->get($key)?->target ?? $module['target'],
                'roles' => $moduleRows->get($key)?->roles ?? $module['roles'] ?? [],
                'priority' => config("drsam.module_priorities.{$key}"),
                'url' => isset($module['route']) && Route::has($module['route'])
                    ? route($module['route'])
                    : '#',
            ])
            ->filter(fn (array $module) => ! isset($accessServices[$module['key']])
                || app($accessServices[$module['key']])->canAccess($user));

        // Passwordless review only changes how demo users authenticate. It must
        // never broaden the modules that an authenticated role can access.
        if ($role?->canReviewAllModules()) {
            return $modules->values();
        }

        if ($user->isMedicineDistributor()) {
            $modules = $modules->whereIn('key', ['provider_medicines', ...array_keys($accessServices)])
                ->map(fn (array $module) => array_replace($module, [
                    'url' => $module['key'] === 'provider_medicines' ? route('provider.pharmacy.products') : $module['url'],
                ]));
        }

        return $modules
            ->filter(fn (array $module) => isset($accessServices[$module['key']]) || in_array($user->role, $module['roles'], true))
            ->values();
    }

    public function allDemoUsers(): Collection
    {
        return collect(config('drsam.demo_users', []))
            ->map(fn (array $user) => [
                'username' => $user['username'],
                'name' => $user['name'],
                'role' => $user['role'],
                'module' => $user['module'],
            ]);
    }
}
