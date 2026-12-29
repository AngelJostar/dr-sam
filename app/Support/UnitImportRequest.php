<?php

namespace App\Support;

use App\Models\ProviderRequest;
use Illuminate\Support\Str;

final class UnitImportRequest
{
    public static function row(ProviderRequest $request): array
    {
        $payload = $request->payload ?? [];
        $priority = data_get($payload, 'expedient.priority') ?: data_get($payload, 'priority');
        [$priorityLabel, $priorityTone, $rank] = match (Str::lower(trim((string) $priority))) {
            'urgent', 'urgente' => ['Urgente', 'red', 4],
            'high', 'alta' => ['Alta', 'red', 3],
            'low', 'baja' => ['Baja', 'mint', 1],
            'estándar', 'estandar', 'standard' => ['Estándar', 'amber', 2],
            default => ['Media', 'amber', 2],
        };

        [$group, $status, $tone] = match ($request->status) {
            'draft' => ['pending', 'Borrador', 'gray'],
            'documentation' => ['pending', 'Documentación', 'blue'],
            'requested', 'pending' => ['pending', 'Pendiente', 'orange'],
            'accepted' => ['pending', 'Aceptada', 'blue'],
            'cofepris' => ['processing', 'Permiso COFEPRIS', 'blue'],
            'authorized' => ['processing', 'Autorizada', 'blue'],
            'preparing' => ['processing', 'En preparación', 'blue'],
            'ready' => ['processing', 'Lista', 'blue'],
            'in_progress' => ['processing', 'En proceso', 'blue'],
            'transit' => ['processing', 'En tránsito', 'blue'],
            'in_route' => ['processing', 'En ruta', 'blue'],
            'customs' => ['processing', 'En aduana', 'blue'],
            'dispensed' => ['processing', 'Dispensada', 'blue'],
            'completed' => ['completed', 'Completada', 'mint'],
            'delivered' => ['completed', 'Entregada', 'mint'],
            'cancelled', 'canceled' => ['history', 'Cancelada', 'gray'],
            'rejected' => ['history', 'Rechazada', 'red'],
            'expired' => ['history', 'Vencida', 'gray'],
            default => ['pending', Str::ucfirst(str_replace('_', ' ', $request->status ?: 'Sin estado')), 'gray'],
        };

        $items = data_get($payload, 'prescription_items') ?: data_get($payload, 'medications');
        $medications = collect($items)
            ->map(fn ($item) => is_string($item) ? $item : data_get($item, 'medication_name') ?? data_get($item, 'name'))
            ->filter(fn ($name) => is_string($name) && filled($name))
            ->unique();
        if ($medications->isEmpty()) {
            $name = data_get($payload, 'expedient.medication_name') ?: data_get($payload, 'medication_name') ?: data_get($payload, 'medication');
            if (is_string($name) && filled($name)) {
                $medications->push($name);
            }
        }

        return [
            'folio' => $request->external_id ?: 'IMP-'.str_pad((string) $request->id, 5, '0', STR_PAD_LEFT),
            'patient' => $request->patient?->full_name ?: data_get($payload, 'import_details.patient_name') ?: 'Paciente pendiente',
            'hospital' => $request->medicalUnit?->name,
            'date' => $request->requested_at,
            'required' => $request->required_at,
            'priority' => $priorityLabel,
            'priorityTone' => $priorityTone,
            'rank' => $rank,
            'responsible' => data_get($payload, 'responsible_name') ?: $request->provider?->name ?: 'Sin responsable',
            'group' => $group,
            'status' => $status,
            'tone' => $tone,
            'medications' => $medications,
            'operation' => $request->request_type === 'import' && $request->status !== 'draft' ? [
                'section' => in_array($request->status, ['delivered', 'cancelled', 'rejected'], true) ? 'history' : 'pending',
                'request' => $request->id,
                'search' => $request->external_id,
            ] : null,
        ];
    }
}
