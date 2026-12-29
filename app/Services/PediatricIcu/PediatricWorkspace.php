<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\ProviderRequest;
use App\Support\UnitPatientCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class PediatricWorkspace
{
    public function __construct(private PediatricIcuAccessService $access) {}

    public function context(Request $request, bool $write = false): array
    {
        $user = $request->user();
        abort_unless($this->access->canAccess($user, $write), 403);
        $id = $request->input('unit');
        abort_if(($write && ! $id) || ($id !== null && (! is_scalar($id) || ! ctype_digit((string) $id))), 403);
        $units = $this->access->units($user)->orderBy('name')->get();
        $unit = $id !== null ? $units->find((int) $id) : $units->first();
        abort_if($id !== null && ! $unit, 403);

        $canWrite = $unit && $this->access->units($user, true)->whereKey($unit->id)->exists();
        abort_if($write && ! $canWrite, 403);

        return compact('units', 'unit', 'canWrite');
    }

    public function patients(MedicalUnit $unit): Builder
    {
        return UnitPatientCatalog::query($unit)->without('appointments')
            ->where('status', 'active')->whereDate('birth_date', '>', today()->subYears(18))
            ->whereDate('birth_date', '<=', today());
    }

    public function nutritionPatients(MedicalUnit $unit, ?string $mode = null): Builder
    {
        return UnitPatientCatalog::query($unit)->without('appointments')
            ->where('status', 'active')->whereDate('birth_date', '<=', today())
            ->when($mode === 'INF', fn ($q) => $q->whereDate('birth_date', '>', today()->subYears(18)))
            ->when($mode === 'ADULT', fn ($q) => $q->whereDate('birth_date', '<=', today()->subYears(18)));
    }

    public function orders(MedicalUnit $unit, string $service = 'npt'): Builder
    {
        abort_unless(isset(OrderBoard::SERVICES[$service]), 404);

        return ProviderRequest::query()->where('medical_unit_id', $unit->id)
            ->where('request_type', $service)->where('payload->source', 'pediatric_icu');
    }
}
