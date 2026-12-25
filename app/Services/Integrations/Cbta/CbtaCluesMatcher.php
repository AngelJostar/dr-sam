<?php

namespace App\Services\Integrations\Cbta;

use App\Models\CbtaNptInvitation;
use App\Models\MedicalUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Propone el hospital homólogo de MezclasPro para cada unidad de Klini usando la CLUES
 * como única clave de correspondencia. Solo calcula; vincular sigue siendo decisión de un superadmin.
 */
class CbtaCluesMatcher
{
    public const READY = 'ready';
    public const NO_CLUES = 'no_clues';
    public const NO_MATCH = 'no_match';
    public const AMBIGUOUS = 'ambiguous';
    public const DUPLICATE = 'duplicate';
    public const NO_NPT = 'no_npt';
    public const TAKEN = 'taken';

    private const CHUNK = 50;

    public function __construct(private CbtaCatalogClient $client) {}

    public static function normalize(?string $clues): string
    {
        return strtoupper(trim((string) $clues));
    }

    /**
     * @return array{error: bool, rows: list<array<string, mixed>>, skipped: int}
     */
    public function proposals(): array
    {
        $units = $this->candidateUnits();
        $skipped = MedicalUnit::where('status', 'active')->count() - $units->count();
        $clues = $units->map(fn (MedicalUnit $unit) => self::normalize($unit->clues))->filter()->unique()->values();
        $remote = [];
        try {
            foreach ($clues->chunk(self::CHUNK) as $chunk) {
                $directory = $this->client->nptLink('GET', '/hospitals', ['clues' => $chunk->values()->all()], admin: true);
                foreach ($directory['items'] ?? [] as $hospital) {
                    $key = self::normalize($hospital['clues'] ?? null);
                    if ($key !== '' && is_numeric($hospital['id'] ?? null)) {
                        $remote[$key][] = $hospital;
                    }
                }
            }
        } catch (Throwable) {
            return ['error' => true, 'rows' => [], 'skipped' => $skipped];
        }

        $taken = $this->linkedRemoteIds(collect($remote)->flatten(1)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $perClues = $units->countBy(fn (MedicalUnit $unit) => self::normalize($unit->clues));
        $rows = $units->map(function (MedicalUnit $unit) use ($remote, $taken, $perClues): array {
            $key = self::normalize($unit->clues);
            $matches = $remote[$key] ?? [];
            $hospital = count($matches) === 1 ? $matches[0] : null;
            $state = match (true) {
                $key === '' => self::NO_CLUES,
                ($perClues[$key] ?? 0) > 1 => self::DUPLICATE,
                $matches === [] => self::NO_MATCH,
                count($matches) > 1 => self::AMBIGUOUS,
                in_array((int) $hospital['id'], $taken, true) => self::TAKEN,
                ! ($hospital['npt_available'] ?? false) => self::NO_NPT,
                default => self::READY,
            };

            return [
                'unit_id' => $unit->id, 'unit_name' => $unit->name, 'institution' => $unit->institution?->name,
                'clues' => $key, 'state' => $state, 'hospital' => $hospital ? [
                    'id' => (int) $hospital['id'], 'name' => $hospital['name'] ?? '', 'municipality' => $hospital['municipality'] ?? null,
                ] : null, 'candidates' => count($matches),
            ];
        })->values()->all();

        return ['error' => false, 'rows' => $rows, 'skipped' => $skipped];
    }

    /** @return \Illuminate\Support\Collection<int, MedicalUnit> */
    private function candidateUnits()
    {
        $linked = Schema::hasTable('cbta_hospital_links')
            ? DB::table('cbta_hospital_links')->pluck('medical_unit_id')->all() : [];
        $pending = Schema::hasTable('cbta_npt_invitations')
            ? CbtaNptInvitation::whereIn('status', ['sending', 'pending'])->pluck('medical_unit_id')->all() : [];

        return MedicalUnit::with('institution:id,name')->where('status', 'active')
            ->whereNull('cbta_npt_external_code')
            ->whereNotIn('id', array_merge($linked, $pending))
            ->orderBy('name')->get()
            ->filter(fn (MedicalUnit $unit) => ! $unit->nptExternalCode())->values();
    }

    /** @param list<int> $ids @return list<int> */
    private function linkedRemoteIds(array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('cbta_hospital_links')) {
            return [];
        }

        return DB::table('cbta_hospital_links')->whereIn('remote_hospital_id', $ids)->pluck('remote_hospital_id')
            ->map(fn ($id) => (int) $id)->all();
    }
}
