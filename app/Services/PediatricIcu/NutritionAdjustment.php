<?php

namespace App\Services\PediatricIcu;

use App\Models\ProviderRequest;
use App\Models\ProviderRequestInteraction;
use App\Models\User;
use App\Support\MixtureAuthorizationPolicy;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class NutritionAdjustment
{
    /** Store a snapshot instead of treating a chat message as a change in the prescription. */
    public function propose(ProviderRequest $order, ProviderRequestInteraction $entry, array $input): void
    {
        $payload = $order->payload;
        $payload['adjustment_hold'] = true;
        $payload['current_adjustment'] = $entry->id;
        $format = $payload['clinical_format'];
        $before = Arr::only($format, ['products', 'total_volume']);
        $after = $before;
        if (isset($input['quantities'])) {
            if (MixtureAuthorizationPolicy::usesDirectPediatricDispatch($payload, $order->request_type)) {
                throw ValidationException::withMessages(['quantities' => 'Para cambiar la fórmula de una solicitud de envío directo, registra una nueva captura para revisión de MezclasPro.']);
            }
            if (! empty($payload['quotation']) || array_keys($input['quantities']) !== array_keys($before['products'])) {
                throw ValidationException::withMessages(['quantities' => 'Verifica la cotización y los componentes de la solicitud original.']);
            }
            $after['total_volume'] = $input['total_volume'];
            $sum = 0;
            foreach ($before['products'] as $index => $row) {
                $after['products'][$index]['quantity'] = $input['quantities'][$index];
                if ($row['unit'] === 'ml') {
                    $sum += (int) round($input['quantities'][$index] * 10000);
                }
            }
            if ($sum > (int) round($after['total_volume'] * 10000)) {
                throw ValidationException::withMessages(['quantities' => 'El ajuste supera el volumen total indicado.']);
            }
        }
        $payload['adjustments'][$entry->id] = [
            'before' => $before, 'after' => $after, 'changed' => $before != $after, 'author' => $entry->user_id,
        ];
        $order->update(['payload' => $payload]);
    }

    public function decide(ProviderRequest $order, ProviderRequestInteraction $entry): void
    {
        $payload = $order->payload;
        $version = $payload['adjustments'][$entry->id] ?? null;
        if (! $version || ($payload['current_adjustment'] ?? null) !== $entry->id || ! OrderBoard::cancellable($order)) {
            throw ValidationException::withMessages(['decision' => 'Esta propuesta ya no corresponde a la versión actual de la solicitud.']);
        }
        $payload['adjustment_hold'] = $entry->status !== 'approved' || $version['changed'];
        $order->update(['payload' => $payload]);
    }

    public function apply(ProviderRequest $order, ProviderRequestInteraction $entry, User $user): void
    {
        $payload = $order->payload;
        $version = $payload['adjustments'][$entry->id] ?? null;
        if (! $version || ! $version['changed'] || $entry->status !== 'approved'
            || $entry->resolved_by === $user->id || ($payload['current_adjustment'] ?? null) !== $entry->id
            || ! ($payload['adjustment_hold'] ?? false) || ! OrderBoard::cancellable($order)
            || $version['before'] != Arr::only($payload['clinical_format'], ['products', 'total_volume'])) {
            throw ValidationException::withMessages(['adjustment' => 'No hay una versión vigente aceptada por el hospital para aplicar.']);
        }
        $payload['clinical_format'] = array_replace($payload['clinical_format'], $version['after']);
        $payload['volume'] = $version['after']['total_volume'];
        foreach ($payload['integration_items'] ?? [] as $index => $item) {
            $payload['integration_items'][$index]['quantity'] = $version['after']['products'][$index]['quantity'];
        }
        $payload['adjustments'][$entry->id]['applied_by'] = $user->id;
        $payload['adjustments'][$entry->id]['applied_at'] = now()->toISOString();
        $payload['adjustment_hold'] = false;
        $order->update(['payload' => $payload]);
        $order->statusEvents()->create([
            'status' => 'adjusted', 'actor' => $user->name, 'occurred_at' => now(),
            'metadata' => ['interaction_id' => $entry->id],
        ]);
        // The existing synchronization service prevalidates the new quantities before dispatch.
    }
}
