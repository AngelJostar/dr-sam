<?php

namespace App\Services\Oncology;

use App\Models\{OncologyAccess, PlatformModule, User};

class OncologyAccessService
{
    public function canAccess(?User $user, bool $write = false): bool
    {
        if (!$user || $user->status !== 'active') return false;
        $module = PlatformModule::where('key', 'oncology')->first();
        if ($module && !$module->enabled) return false;
        if ($user->role === 'superadmin') return true;
        // Preserve Klini's existing general-administration review access.
        if ($user->role === 'admin' && !$write) return true;

        return OncologyAccess::where('user_id', $user->id)->where('active', true)
            ->when($write, fn ($query) => $query->where('profile', 'operator'))->exists();
    }

    public function authorize(?User $user, bool $write = false): void
    {
        abort_unless($this->canAccess($user, $write), 403, 'No tienes acceso autorizado a esta acción del Centro oncológico.');
    }
}
