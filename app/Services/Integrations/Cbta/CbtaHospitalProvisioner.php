<?php

namespace App\Services\Integrations\Cbta;

use App\Models\CbtaNptInvitation;
use App\Models\MedicalUnit;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Da de alta en MezclasPro la institución y el hospital de una unidad de Klini y guarda el vínculo.
 * Es repetible: MezclasPro reconoce la unidad y devuelve siempre el mismo hospital.
 */
final class CbtaHospitalProvisioner
{
    public function __construct(private CbtaCatalogClient $client, private CbtaNptInvitationStatus $status) {}

    public static function enabled(): bool
    {
        return (bool) config('cbta.auto_provision') && filled(config('cbta.npt_link_admin_token'))
            && Schema::hasTable('cbta_hospital_links');
    }

    /** Unidades sin vincular, más las dadas de alta desde aquí que aún esperan NPT. */
    public function candidates(int $limit = 20): Collection
    {
        $linked = DB::table('cbta_hospital_links')->pluck('medical_unit_id');
        $blocked = CbtaNptInvitation::whereIn('status', ['sending', 'pending', 'revoked'])->pluck('medical_unit_id');

        return MedicalUnit::where('status', 'active')->whereNotIn('id', $blocked)->orderBy('id')->get()
            ->filter(function (MedicalUnit $unit) use ($linked): bool {
                $checked = data_get($unit->metadata, 'cbta_checked_at');
                if ($checked && now()->subMinutes(5)->lt($checked)) {
                    return false;
                }
                if ($linked->contains($unit->id)) {
                    return (bool) data_get($unit->metadata, 'cbta_provisioned') && blank($unit->cbta_npt_link_id);
                }

                return ! $unit->nptExternalCode();
            })->take($limit)->values();
    }

    /** @return ?string mensaje de error, o null si quedó vinculada */
    public function provision(MedicalUnit $unit, ?int $actorId = null): ?string
    {
        $existing = DB::table('cbta_hospital_links')->where('medical_unit_id', $unit->id)->first();
        $id = $existing?->id ?? data_get($unit->metadata, 'cbta_link_id') ?? (string) Str::uuid();
        // El identificador se guarda antes de enviar para que un reintento use el mismo.
        $this->remember($unit, ['cbta_link_id' => $id, 'cbta_checked_at' => now()->toIso8601String()]);
        $institution = $unit->institution;

        try {
            $remote = $this->client->nptLink('POST', '/provision', [
                'id' => $id,
                'klini_unit_reference' => (string) $unit->id,
                'klini_unit_name' => Str::limit($unit->name, 250, ''),
                'klini_actor_reference' => (string) ($actorId ?? 'system'),
                'unit' => [
                    'clues' => $this->text($unit->clues, 30),
                    'unit_type' => $this->text($unit->typology ?: $unit->type, 100),
                    'care_level' => $this->text($unit->care_level, 100),
                    'state' => $this->text($unit->state ?: $unit->entity, 100),
                    'municipality' => $this->text($unit->municipality ?: $unit->city, 150),
                    'address' => $this->text($unit->address, 1000),
                    'latitude' => $unit->latitude,
                    'longitude' => $unit->longitude,
                ],
                'institution' => $institution ? [
                    'reference' => (string) $institution->id,
                    'name' => Str::limit($institution->name, 250, ''),
                    'legal_name' => $this->text($institution->legal_name, 255),
                ] : null,
            ], admin: true);

            $this->apply($unit, $remote, $actorId);
        } catch (RequestException $e) {
            return match ($e->response->status()) {
                401, 403 => 'MezclasPro no autorizó el alta. Revisa la credencial administrativa.',
                409 => $e->response->json('message') ?: 'MezclasPro detectó un vínculo o hospital en conflicto.',
                default => 'MezclasPro no confirmó el alta.',
            };
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $e->getMessage() ?: 'No se pudo guardar el vínculo.';
        } catch (Throwable $e) {
            report($e);

            return 'No se pudo conectar con MezclasPro.';
        }

        return null;
    }

    private function apply(MedicalUnit $unit, array $remote, ?int $actorId): void
    {
        $id = $remote['id'] ?? null;
        $hospitalId = (int) ($remote['hospital_id'] ?? 0);
        $npt = $remote['npt_enabled'] ?? null;
        $code = $remote['external_code'] ?? null;
        abort_unless(is_string($id) && Str::isUuid($id) && $hospitalId > 0 && is_bool($npt)
            && ($remote['status'] ?? null) === 'accepted' && ($remote['scope'] ?? null) === 'hospital'
            && (! $npt || filled($code)), 502, 'MezclasPro devolvió otra vinculación.');

        DB::transaction(function () use ($unit, $actorId, $id, $hospitalId, $npt, $code): void {
            $current = MedicalUnit::lockForUpdate()->findOrFail($unit->id);
            $link = DB::table('cbta_hospital_links')->where('medical_unit_id', $current->id)->first();
            abort_if($link && ($link->id !== $id || (int) $link->remote_hospital_id !== $hospitalId), 409, 'La unidad ya tiene otro vínculo.');
            if (! $link) {
                abort_if(DB::table('cbta_hospital_links')->where('remote_hospital_id', $hospitalId)->exists(), 409, 'El destino ya tiene un vínculo hospitalario.');
                DB::table('cbta_hospital_links')->insert([
                    'id' => $id, 'medical_unit_id' => $current->id, 'remote_hospital_id' => $hospitalId,
                    'linked_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $invitation = CbtaNptInvitation::find($id) ?? new CbtaNptInvitation([
                'id' => $id, 'medical_unit_id' => $current->id, 'requested_by' => $actorId,
                'remote_hospital_id' => $hospitalId, 'unit_name' => $current->name, 'clues' => '',
            ]);
            $external = $npt ? $code : 'KL-NPT-'.strtoupper($id);
            $invitation->fill([
                'external_code' => $external, 'status' => 'accepted', 'enable_npt' => $npt, 'decided_at' => now(),
            ])->save();
            if ($npt) {
                $this->status->assertAvailableCode($current, $code);
                $current->update(['cbta_npt_external_code' => $code, 'cbta_npt_link_id' => $id]);
            }
        });

        $this->remember($unit, ['cbta_provisioned' => true]);
    }

    private function remember(MedicalUnit $unit, array $values): void
    {
        $unit->refresh();
        $unit->forceFill(['metadata' => array_merge((array) $unit->metadata, $values)])->save();
    }

    private function text(mixed $value, int $length): ?string
    {
        return filled($value) ? Str::limit(trim((string) $value), $length, '') : null;
    }
}
