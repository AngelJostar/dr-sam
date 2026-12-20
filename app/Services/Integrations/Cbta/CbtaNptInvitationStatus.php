<?php

namespace App\Services\Integrations\Cbta;

use App\Models\CbtaNptInvitation;
use App\Models\MedicalUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CbtaNptInvitationStatus
{
    public function apply(CbtaNptInvitation $link, array $remote): string
    {
        $status = $remote['status'] ?? null;
        $direct = $link->remote_hospital_id !== null;
        abort_unless(($remote['id'] ?? null) === $link->id && ($remote['scope'] ?? null) === ($direct ? 'hospital' : 'npt')
            && ($remote['external_code'] ?? null) === ($direct && ! $link->enable_npt ? null : $link->external_code)
            && (! $direct || ((int) ($remote['hospital_id'] ?? 0) === (int) $link->remote_hospital_id
                && $status === 'accepted' && ($remote['hospital_link_id'] ?? null) === $link->id
                && ($remote['npt_enabled'] ?? null) === $link->enable_npt))
            && in_array($status, ['pending', 'accepted', 'rejected', 'expired'], true), 502, 'MezclasPro devolvió otra vinculación.');

        return DB::transaction(function () use ($link, $remote, $status): string {
            $unit = MedicalUnit::lockForUpdate()->findOrFail($link->medical_unit_id);
            $current = CbtaNptInvitation::lockForUpdate()->findOrFail($link->id);
            if (! in_array($current->status, ['pending', 'sending'], true)) {
                return $current->status;
            }
            if ($status === 'accepted') {
                $this->assertEligible($unit);
                if ($current->remote_hospital_id === null) {
                    abort_unless(filled($unit->clues) && strtoupper(trim($unit->clues)) === $link->clues, 409, 'El CLUES de Klini cambió.');
                } else {
                    DB::table('cbta_hospital_links')->insert([
                        'id' => $current->id, 'medical_unit_id' => $unit->id, 'remote_hospital_id' => $current->remote_hospital_id,
                        'linked_by' => $current->requested_by, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $this->assertAvailableCode($unit, $link->external_code);
                if ($current->remote_hospital_id === null || $current->enable_npt) {
                    $unit->update(['cbta_npt_external_code' => $link->external_code, 'cbta_npt_link_id' => $link->id]);
                }
            }
            $current->update(['status' => $status, 'expires_at' => $remote['expires_at'] ?? null, 'decided_at' => $remote['decided_at'] ?? null]);

            return $status;
        });
    }

    public function assertEligible(MedicalUnit $unit): void
    {
        abort_unless($unit->status === 'active' && ! $unit->nptExternalCode()
            && (! Schema::hasTable('cbta_hospital_links') || ! DB::table('cbta_hospital_links')->where('medical_unit_id', $unit->id)->exists()),
            409, 'Selecciona una unidad activa sin vínculo existente.');
    }

    public function assertAvailableCode(MedicalUnit $unit, string $code): void
    {
        abort_if(MedicalUnit::whereKeyNot($unit->id)->where(fn ($q) => $q->where('cbta_external_code', $code)
            ->orWhere('cbta_npt_external_code', $code))->exists(), 409, 'El hospital ya está vinculado a otra unidad de Klini.');
    }
}
