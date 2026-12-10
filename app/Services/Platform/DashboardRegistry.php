<?php

namespace App\Services\Platform;

use App\Enums\UserRole;
use App\Models\PlatformModule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

class DashboardRegistry
{
    public function modulesFor(User $user): Collection
    {
        $role = UserRole::tryFrom($user->role);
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
            ->filter(fn (array $module) => $module['key'] !== 'oncology' || app(\App\Services\Oncology\OncologyAccessService::class)->canAccess($user));

        // Passwordless review only changes how demo users authenticate. It must
        // never broaden the modules that an authenticated role can access.
        if ($role?->canReviewAllModules()) {
            return $modules->values();
        }

        if ($user->isMedicineDistributor()) {
            $modules = $modules->whereIn('key', ['provider_medicines', 'oncology'])
                ->map(fn (array $module) => array_replace($module, [
                    'url' => $module['key'] === 'oncology' ? $module['url'] : route('provider.pharmacy.products'),
                ]));
        }

        return $modules
            ->filter(fn (array $module) => $module['key'] === 'oncology' || in_array($user->role, $module['roles'], true))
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
