<?php

namespace App\Services\PediatricIcu;

use App\Models\ProviderRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class OrderInbox
{
    private const TYPES = ['message', 'adjustment'];

    /** @param Builder<ProviderRequest> $query */
    public function withUnread(Builder $query, User $user): Builder
    {
        // A decision updates the original adjustment in place. Count its latest state only.
        return $query->withCount([
            'interactions as unread_count' => fn ($interactions) => $interactions
                ->whereIn('type', self::TYPES)
                ->whereRaw('COALESCE(CASE WHEN resolved_at IS NULL THEN user_id ELSE resolved_by END, 0) <> ?', [$user->id])
                ->whereNotExists(fn ($reads) => $reads->selectRaw('1')
                    ->from('pediatric_interaction_reads')
                    ->where('user_id', $user->id)
                    ->whereColumn('interaction_id', 'provider_request_interactions.id')
                    ->whereRaw('is_resolution = CASE WHEN provider_request_interactions.resolved_at IS NULL THEN 0 ELSE 1 END')),
        ]);
    }

    public function markRead(ProviderRequest $order, User $user): void
    {
        if (! $order->relationLoaded('interactions')) {
            return;
        }

        // Never re-query the conversation. New arrivals must remain unread.
        $readAt = now();
        $receipts = [];
        foreach ($order->getRelation('interactions') as $entry) {
            $resolved = $entry->resolved_at !== null;
            $actor = $resolved ? $entry->resolved_by : $entry->user_id;
            if ((int) $actor === (int) $user->id || (int) $entry->provider_request_id !== (int) $order->id
                || ! in_array($entry->type, self::TYPES, true)) {
                continue;
            }
            $receipts[] = [
                'user_id' => $user->id,
                'interaction_id' => $entry->id,
                'is_resolution' => $resolved,
                'read_at' => $readAt,
            ];
        }

        foreach (array_chunk($receipts, 200) as $chunk) {
            DB::table('pediatric_interaction_reads')->insertOrIgnore($chunk);
        }
    }
}
