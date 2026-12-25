<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CbtaNptInvitation;
use App\Models\MedicalUnit;
use App\Services\Integrations\Cbta\CbtaCatalogClient;
use App\Services\Integrations\Cbta\CbtaCluesMatcher;
use App\Services\Integrations\Cbta\CbtaNptInvitationStatus;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Throwable;

class CbtaNptInvitationController extends Controller
{
    public function __construct(private CbtaCatalogClient $client, private CbtaNptInvitationStatus $status) {}

    public function index(Request $request)
    {
        abort_unless($request->user()->status === 'active', 403);
        $data = $request->validate(['unit' => 'nullable|integer', 'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:1000']);
        $id = $data['unit'] ?? null;
        $unit = $id ? MedicalUnit::where('status', 'active')->findOrFail($id) : null;
        $directory = [];
        $connectionError = false;
        $setupRequired = ! Schema::hasTable('cbta_hospital_links') || blank(config('cbta.npt_link_admin_token'));
        $hospitalLink = $unit && Schema::hasTable('cbta_hospital_links')
            ? DB::table('cbta_hospital_links')->where('medical_unit_id', $unit->id)->first() : null;
        if (! $setupRequired) {
            try {
                $directory = $this->client->nptLink('GET', '/hospitals', [
                    'q' => $data['q'] ?? '', 'page' => (int) ($data['page'] ?? 1),
                ], admin: true);
            } catch (Throwable) {
                $connectionError = true;
            }
        }

        return view('superadmin.cbta-npt-links', [
            'unit' => $unit, 'directory' => $directory, 'connectionError' => $connectionError, 'hospitalLink' => $hospitalLink,
            'setupRequired' => $setupRequired,
            'query' => $data['q'] ?? '', 'page' => (int) ($data['page'] ?? 1),
            'units' => MedicalUnit::with('institution:id,name')->where('status', 'active')->orderBy('name')->get(),
            'invitations' => $unit && Schema::hasTable('cbta_npt_invitations')
                ? CbtaNptInvitation::where('medical_unit_id', $unit->id)->latest()->get() : collect(),
        ]);
    }

    public function searchHospitals(Request $request)
    {
        abort_unless($request->user()->status === 'active', 403);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:1000']);
        try {
            $directory = $this->client->nptLink('GET', '/hospitals', ['q' => $data['q'] ?? '', 'page' => (int) ($data['page'] ?? 1)], admin: true);
        } catch (Throwable) {
            return response()->json(['message' => 'No se pudo consultar MezclasPro.'], 502);
        }

        return response()->json([
            'items' => array_map(fn (array $hospital) => Arr::only($hospital, ['id', 'name', 'municipality', 'institutions', 'npt_available']), $directory['items'] ?? []),
            'more' => (bool) ($directory['more'] ?? false),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, MedicalUnit $unit)
    {
        abort_unless($request->user()->status === 'active', 403);
        abort_unless(Schema::hasTable('cbta_hospital_links') && filled(config('cbta.npt_link_admin_token')),
            503, 'La vinculación directa todavía no está configurada.');
        $hospitalId = (int) $request->validate(['hospital_id' => 'required|integer|min:1', 'confirm' => 'accepted'])['hospital_id'];
        $enableNpt = $request->boolean('enable_npt');
        $this->status->assertEligible($unit);
        $existing = CbtaNptInvitation::where('medical_unit_id', $unit->id)->whereIn('status', ['sending', 'pending'])->first();
        if ($existing) {
            abort_unless((int) $existing->remote_hospital_id === $hospitalId && $existing->enable_npt === $enableNpt,
                409, 'Esta unidad ya tiene una vinculación en proceso. Actualiza su estado primero.');

            return $this->refreshLink($existing);
        }
        try {
            $link = $this->startDirectLink($request, $unit, $hospitalId, $enableNpt);
        } catch (\DomainException $e) {
            return $this->backToUnit($unit->id)->withErrors(['hospital_id' => $e->getMessage()]);
        }

        return $this->refreshLink($link);
    }

    /**
     * Pantalla de coincidencias: propone el hospital de MezclasPro para cada unidad según su CLUES.
     */
    public function matches(Request $request, CbtaCluesMatcher $matcher)
    {
        abort_unless($request->user()->status === 'active', 403);
        $setupRequired = ! Schema::hasTable('cbta_hospital_links') || blank(config('cbta.npt_link_admin_token'));
        $result = $setupRequired ? ['error' => false, 'rows' => [], 'skipped' => 0] : $matcher->proposals();

        return view('superadmin.cbta-npt-clues', [
            'setupRequired' => $setupRequired, 'connectionError' => $result['error'], 'rows' => $result['rows'],
            'skipped' => $result['skipped'], 'batch' => session('batch'),
        ]);
    }

    /**
     * Vincula en lote las unidades seleccionadas. El hospital se vuelve a calcular aquí por CLUES:
     * nunca se confía en el destino enviado por el navegador.
     */
    public function confirmMatches(Request $request, CbtaCluesMatcher $matcher)
    {
        abort_unless($request->user()->status === 'active', 403);
        abort_unless(Schema::hasTable('cbta_hospital_links') && filled(config('cbta.npt_link_admin_token')),
            503, 'La vinculación directa todavía no está configurada.');
        $data = $request->validate(['units' => 'required|array|min:1|max:200', 'units.*' => 'integer|min:1', 'confirm' => 'accepted']);
        $current = $matcher->proposals();
        abort_if($current['error'], 502, 'No se pudo consultar MezclasPro.');
        $ready = collect($current['rows'])->where('state', CbtaCluesMatcher::READY)->keyBy('unit_id');
        $summary = ['linked' => [], 'pending' => [], 'failed' => [], 'skipped' => []];
        foreach (array_unique(array_map('intval', $data['units'])) as $unitId) {
            $row = $ready->get($unitId);
            if (! $row) {
                $summary['skipped'][] = ['unit_id' => $unitId, 'message' => 'Ya no cumple las condiciones para vincularse.'];
                continue;
            }
            $unit = MedicalUnit::find($unitId);
            try {
                $this->status->assertEligible($unit);
                $link = $this->startDirectLink($request, $unit, (int) $row['hospital']['id'], true);
                $error = $this->syncLink($link)['error'];
                $status = $link->fresh()->status;
                if ($status === 'accepted') {
                    $summary['linked'][] = ['unit_id' => $unitId, 'name' => $row['unit_name'], 'hospital' => $row['hospital']['name']];
                    app(PlatformAuditService::class)->record($request, 'cbta.hospital_link.by_clues', $unit, 'superadmin', [
                        'link_id' => $link->id, 'remote_hospital_id' => (int) $row['hospital']['id'], 'clues' => $row['clues'],
                    ]);
                } elseif ($error === null) {
                    $summary['pending'][] = ['unit_id' => $unitId, 'name' => $row['unit_name']];
                } else {
                    $summary['failed'][] = ['unit_id' => $unitId, 'name' => $row['unit_name'], 'message' => $error];
                }
            } catch (\DomainException|\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $summary['failed'][] = ['unit_id' => $unitId, 'name' => $row['unit_name'], 'message' => $e->getMessage() ?: 'No se pudo vincular.'];
            } catch (Throwable) {
                $summary['failed'][] = ['unit_id' => $unitId, 'name' => $row['unit_name'], 'message' => 'No se pudo consultar MezclasPro.'];
            }
        }
        return redirect()->route('superadmin.cbta-npt-links.matches')->with('batch', $summary);
    }

    /** Crea (o reutiliza) la invitación de vínculo directo hacia un hospital de MezclasPro. */
    private function startDirectLink(Request $request, MedicalUnit $unit, int $hospitalId, bool $enableNpt): CbtaNptInvitation
    {
        try {
            $hospital = $this->client->nptLink('GET', '/hospitals/'.$hospitalId, admin: true);
        } catch (Throwable) {
            throw new \DomainException('No se pudo consultar el hospital en MezclasPro.');
        }
        abort_unless((int) ($hospital['id'] ?? 0) === $hospitalId, 502);
        $id = (string) Str::uuid();
        $code = filled($hospital['external_code'] ?? null) ? $hospital['external_code'] : 'KL-NPT-'.strtoupper($id);

        return DB::transaction(function () use ($request, $unit, $code, $hospitalId, $id, $enableNpt) {
            $unit = MedicalUnit::lockForUpdate()->findOrFail($unit->id);
            $this->status->assertEligible($unit);
            // Also protect historical mappings when the new relationship enables no services.
            $this->status->assertAvailableCode($unit, $code);
            abort_if(DB::table('cbta_hospital_links')->where('remote_hospital_id', $hospitalId)->exists(), 409, 'El destino ya tiene un vínculo hospitalario.');
            $pending = CbtaNptInvitation::where('medical_unit_id', $unit->id)
                ->whereIn('status', ['sending', 'pending'])->first();
            if ($pending) {
                abort_unless((int) $pending->remote_hospital_id === $hospitalId && $pending->enable_npt === $enableNpt, 409, 'Hay otro vínculo pendiente para esta unidad.');
                return $pending;
            }
            return CbtaNptInvitation::create([
                'id' => $id, 'medical_unit_id' => $unit->id, 'requested_by' => $request->user()->id, 'remote_hospital_id' => $hospitalId,
                'external_code' => $code, 'unit_name' => $unit->name,
                'clues' => '', 'status' => 'sending', 'enable_npt' => $enableNpt,
            ]);
        });
    }

    public function refresh(Request $request, CbtaNptInvitation $invitation)
    {
        abort_unless($request->user()->status === 'active', 403);
        if (! in_array($invitation->status, ['sending', 'pending'], true)) {
            return redirect()->route('superadmin.cbta-npt-links.index', ['unit' => $invitation->medical_unit_id]);
        }
        return $this->refreshLink($invitation);
    }

    public function revoke(Request $request, CbtaNptInvitation $invitation, PlatformAuditService $audit)
    {
        abort_unless($request->user()->role === 'superadmin' && $request->user()->status === 'active', 403);
        $request->validate(['confirm_revoke' => 'accepted']);
        abort_unless($invitation->remote_hospital_id && in_array($invitation->status, ['accepted', 'revoked'], true), 409,
            'Solo se pueden desvincular relaciones hospitalarias directas.');

        return DB::transaction(function () use ($request, $invitation, $audit) {
            $unit = MedicalUnit::lockForUpdate()->findOrFail($invitation->medical_unit_id);
            $current = CbtaNptInvitation::lockForUpdate()->findOrFail($invitation->id);
            if ($current->status === 'revoked') {
                return $this->backToUnit($unit->id)->with('status', 'El hospital ya está desvinculado.');
            }
            abort_unless($current->status === 'accepted' && DB::table('cbta_hospital_links')->where('id', $current->id)
                ->where('medical_unit_id', $unit->id)->where('remote_hospital_id', $current->remote_hospital_id)->exists(), 409);
            try {
                $remote = $this->client->nptLink('POST', '/'.$current->id.'/revoke', [
                    'hospital_id' => $current->remote_hospital_id, 'klini_unit_reference' => (string) $unit->id,
                    'klini_actor_reference' => (string) $request->user()->id,
                ], admin: true);
                if (($remote['id'] ?? null) !== $current->id || ($remote['status'] ?? null) !== 'revoked'
                    || ($remote['scope'] ?? null) !== 'hospital' || (int) ($remote['hospital_id'] ?? 0) !== (int) $current->remote_hospital_id) {
                    throw new \RuntimeException('Respuesta de revocación no válida.');
                }
            } catch (Throwable) {
                return $this->backToUnit($unit->id)->withErrors(['hospital_id' => 'MezclasPro no confirmó la desvinculación. Puedes reintentar el mismo vínculo sin duplicar cambios.']);
            }

            if ($unit->cbta_npt_link_id === $current->id) {
                $unit->update(['cbta_npt_external_code' => null, 'cbta_npt_link_id' => null]);
            }
            DB::table('cbta_hospital_links')->where('id', $current->id)->delete();
            $current->update(['status' => 'revoked']);
            $audit->record($request, 'cbta.hospital_link.revoked', $unit, 'superadmin', [
                'link_id' => $current->id, 'remote_hospital_id' => $current->remote_hospital_id,
            ]);

            return $this->backToUnit($unit->id)->with('status', 'Hospital desvinculado. Los pedidos anteriores se conservaron.');
        });
    }

    private function refreshLink(CbtaNptInvitation $link)
    {
        $result = $this->syncLink($link);

        return $result['error'] !== null
            ? $this->backToUnit($link->medical_unit_id)->withErrors(['hospital_id' => $result['error']])
            : $this->backToUnit($link->medical_unit_id)->with('status', $result['status']);
    }

    /** @return array{error: ?string, status: ?string} */
    private function syncLink(CbtaNptInvitation $link): array
    {
        $send = $link->status === 'sending';
        $direct = $link->remote_hospital_id !== null;
        try {
            $data = ['id' => $link->id,
                'klini_unit_reference' => (string) $link->medical_unit_id, 'klini_unit_name' => $link->unit_name,
            ];
            $remote = match (true) {
                $send && $direct => $this->client->nptLink('POST', '/activate', $data + [
                    'hospital_id' => $link->remote_hospital_id, 'klini_actor_reference' => (string) $link->requested_by,
                    'expected_external_code' => $link->enable_npt ? $link->external_code : null, 'enable_npt' => $link->enable_npt,
                ], admin: true),
                $send => $this->client->nptLink('POST', '', $data + ['external_code' => $link->external_code, 'clues' => $link->clues]),
                default => $this->client->nptLink('GET', '/'.$link->id),
            };
            if ($direct && $link->enable_npt) {
                try {
                    $operational = $this->client->nptLink('GET', '/'.$link->id);
                    if (($operational['id'] ?? null) !== $link->id || ($operational['status'] ?? null) !== 'accepted'
                        || ($operational['external_code'] ?? null) !== $link->external_code) {
                        throw new \RuntimeException('El vínculo NPT no coincide con la respuesta operativa.');
                    }
                } catch (Throwable) {
                    // MezclasPro may already have committed. Keep the same UUID for a safe retry.
                    return ['error' => 'No se pudo confirmar el acceso NPT. Verifica que las dos credenciales pertenezcan al mismo usuario técnico y reintenta el mismo vínculo.', 'status' => null];
                }
            }
        } catch (\Illuminate\Http\Client\RequestException $e) {
            if ($send && in_array($e->response->status(), [404, 409, 422], true)) {
                $link->newQuery()->whereKey($link->id)->where('status', 'sending')->update(['status' => 'failed']);
            }
            return ['status' => null, 'error' => match ($e->response->status()) {
                401, 403 => 'MezclasPro no autorizó esta vinculación. Revisa la credencial administrativa de NPT.',
                409 => 'MezclasPro detectó un vínculo existente, una invitación pendiente o un cambio de código. No se sobrescribió ningún vínculo.',
                404, 422 => 'El hospital no está disponible para vincular NPT en MezclasPro.',
                default => 'MezclasPro no confirmó el vínculo. Consulta o reintenta el mismo registro.',
            }];
        } catch (Throwable) {
            return ['error' => 'No se pudo consultar MezclasPro. Reintenta desde el mismo registro.', 'status' => null];
        }

        $status = $this->status->apply($link, $remote);

        return ['error' => null,
            'status' => $status === 'accepted' ? ($direct ? 'Vínculo hospitalario activo.' : 'Vínculo NPT activo.') : 'Estado del vínculo actualizado.'];
    }

    private function backToUnit(int $id)
    {
        return redirect()->route('superadmin.cbta-npt-links.index', ['unit' => $id]);
    }
}
