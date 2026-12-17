<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuAccess;
use App\Models\PlatformModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PediatricIcuAccessService
{
    public function canAccess(?User $user, bool $write = false): bool
    {
        if (! $user || ! $this->enabledFor($user, $write)) {
            return false;
        }

        // Administrators can open the panel before the first hospital is registered.
        return in_array($user->role, PediatricIcuAccess::BUILT_IN_ROLES, true)
            || $this->permittedUnits($user, $write)->exists();
    }

    /** @return Builder<MedicalUnit> */
    public function units(User $user, bool $write = false): Builder
    {
        $units = $this->permittedUnits($user, $write);

        return $this->enabledFor($user, $write) ? $units : $units->whereRaw('1 = 0');
    }

    private function enabledFor(User $user, bool $write): bool
    {
        return $user->status === 'active'
            && (! $write || $user->role !== 'admin')
            && PlatformModule::query()->where('key', 'pediatric_icu')->where('enabled', true)->exists();
    }

    /** @return Builder<MedicalUnit> */
    private function permittedUnits(User $user, bool $write): Builder
    {
        $units = MedicalUnit::query()->where('medical_units.status', 'active');
        if (in_array($user->role, PediatricIcuAccess::BUILT_IN_ROLES, true)) {
            return $units;
        }

        return $units->whereIn('medical_units.id', PediatricIcuAccess::query()
            ->select('medical_unit_id')
            ->where('user_id', $user->id)
            ->where('active', true)
            ->whereIn('profile', $write ? ['operator'] : array_keys(PediatricIcuAccess::PROFILES)));
    }
}
