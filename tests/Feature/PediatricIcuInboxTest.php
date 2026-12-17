<?php

namespace Tests\Feature;

use App\Models\ProviderRequest;
use App\Models\User;
use App\Services\PediatricIcu\OrderInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PediatricIcuInboxTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name): User
    {
        return User::create(['name' => $name, 'username' => $name, 'role' => 'operational', 'status' => 'active']);
    }

    private function order(): ProviderRequest
    {
        return ProviderRequest::create(['request_type' => 'npt', 'payload' => ['source' => 'pediatric_icu']]);
    }

    private function unread(ProviderRequest $order, User $user): int
    {
        $query = ProviderRequest::query()->whereKey($order->id)->withCount('interactions');

        return app(OrderInbox::class)->withUnread($query, $user)->sole()->unread_count;
    }

    public function test_receipts_are_per_reader_and_order_and_only_cover_loaded_interactions(): void
    {
        $inbox = app(OrderInbox::class);
        $reader = $this->user('lector');
        $sender = $this->user('autor');
        $order = $this->order();
        $other = $this->order();
        $message = ['user_id' => $sender->id, 'type' => 'message', 'body' => 'Mensaje'];
        $order->interactions()->create($message);
        $order->interactions()->create(['user_id' => $reader->id] + $message);
        $other->interactions()->create($message);
        $inbox->markRead($order, $reader);
        $this->assertSame(1, $this->unread($order, $reader));
        $order->load('interactions');
        $order->interactions()->create(['type' => 'adjustment', 'status' => 'open'] + $message);
        $this->assertSame(2, $this->unread($order, $reader));
        $inbox->markRead($order, $reader);
        $inbox->markRead($order, $reader);
        $this->assertDatabaseCount('pediatric_interaction_reads', 1);
        $this->assertSame(1, $this->unread($order, $reader));
        $this->assertSame(1, $this->unread($other, $reader));
        $this->assertSame(1, $this->unread($order, $sender));
        $inbox->markRead($order->load('interactions'), $reader);
        $this->assertSame(0, $this->unread($order, $reader));
        $this->assertSame(3, $this->unread($order, $this->user('tercero')));
    }

    public function test_an_adjustment_decision_is_new_for_the_proposer_and_not_for_the_resolver(): void
    {
        $inbox = app(OrderInbox::class);
        $proposer = $this->user('proponente');
        $resolver = $this->user('responsable');
        $observer = $this->user('observador');
        $order = $this->order();
        $proposal = $order->interactions()->create([
            'type' => 'adjustment', 'status' => 'open', 'user_id' => $proposer->id, 'body' => 'Revisar',
        ]);
        $this->assertSame(0, $this->unread($order, $proposer));
        $this->assertSame(1, $this->unread($order, $resolver));
        $order->load('interactions');
        $proposal->update(['status' => 'approved', 'resolved_by' => $resolver->id, 'resolved_at' => now()]);
        $inbox->markRead($order, $observer);
        $this->assertSame(1, $this->unread($order, $observer));
        $this->assertSame(1, $this->unread($order, $proposer));
        $this->assertSame(0, $this->unread($order, $resolver));
        $inbox->markRead($order->load('interactions'), $proposer);
        $this->assertSame(0, $this->unread($order, $proposer));
    }
}
