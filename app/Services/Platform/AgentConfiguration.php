<?php

namespace App\Services\Platform;

use App\Models\Institution;
use App\Models\MedicalUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AgentConfiguration
{
    public function __construct(private PlatformAuditService $audit) {}

    public static function agents(MedicalUnit|Institution $owner): Collection
    {
        $config = $owner instanceof MedicalUnit ? 'unit_agents.agents' : 'institution_agents.agents';
        $saved = collect($owner->metadata['agent_center'] ?? []);
        $templates = collect(config($config))->map(fn (array $agent, string $id) => ($saved->get($id) ?? []) + $agent + [
            'id' => $id, 'status' => 'inactive', 'version' => 1, 'updated_at' => null,
        ]);

        // A status-only override must not become a standalone agent if its template is removed.
        return $templates->union($saved->whereNotNull('id'))->values();
    }

    public function updateStatus(Request $request, MedicalUnit|Institution $owner, string $id): array
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:active,inactive'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        return DB::transaction(function () use ($request, $owner, $id, $data): array {
            $locked = $owner->newQuery()->lockForUpdate()->findOrFail($owner->getKey());
            $agent = self::agents($locked)->firstWhere('id', $id);
            abort_unless($agent, 404);
            abort_if($agent['version'] !== (int) $data['version'], 409, 'El agente cambió en otra sesión. Actualiza la página antes de continuar.');
            if ($agent['status'] === $data['status']) {
                return $agent;
            }

            $changes = ['status' => $data['status'], 'version' => $agent['version'] + 1];
            $metadata = $locked->metadata ?? [];
            $metadata['agent_center'][$id] = $changes + ($metadata['agent_center'][$id] ?? []);
            $locked->update(['metadata' => $metadata]);

            $module = $locked instanceof MedicalUnit ? 'unit' : 'institution';
            $this->audit->record($request, $module.'.agent.status_changed', $locked, $module, [
                'agent_id' => $id, 'previous_status' => $agent['status'], ...$changes,
            ]);

            return $changes + $agent;
        });
    }
}
