<?php

namespace Tests\Feature\Api\Mobile;

use App\Models\AuditLog;
use App\Models\MedicalUnit;
use App\Models\MobileWalletAccount;
use App\Models\Patient;
use App\Models\PatientOrder;
use App\Models\PharmacyStoreOrder;
use App\Models\User;
use App\Services\Wallet\TokenWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientNotificationFeedTest extends TestCase
{
    use RefreshDatabase;

    private const MOBILE = '/api/mobile/v1/patient/notifications';

    public function test_notifications_require_an_authenticated_patient(): void
    {
        $this->getJson(route('patient.notifications.index'))->assertUnauthorized();
        $this->getJson(self::MOBILE)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

        $doctor = $this->user('doctor');
        $this->authorizeMobile($doctor);
        $this->getJson(self::MOBILE)->assertForbidden()->assertJsonPath('error.code', 'role_not_allowed');
        $this->withoutToken()->actingAs($doctor, 'web')->getJson(route('patient.notifications.index'))->assertForbidden();
    }

    public function test_patient_without_activity_gets_an_empty_list_without_creating_a_wallet(): void
    {
        config(['wallet-payments.enabled' => true, 'wallet-payments.mode' => 'test']);
        $this->authorizeMobile($this->patient()->user);

        $this->getJson(route('api.mobile.v1.patient.notifications.index'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.notifications', []);

        $this->assertDatabaseCount('mobile_wallet_accounts', 0);
    }

    public function test_mobile_and_web_share_the_same_private_appointment_and_surgery_history(): void
    {
        $this->freezeSecond();
        $patient = $this->patient();
        $other = $this->patient();
        $other->appointments()->create(['status' => 'scheduled', 'starts_at' => now()->addDay()]);
        $appointment = $patient->appointments()->create([
            'status' => 'cancelled',
            'starts_at' => now()->addDays(3),
            'reason' => 'CONFIDENCIAL-motivo',
            'created_at' => now()->subHours(3),
        ]);
        $appointment->statusEvents()->create(['to_status' => 'scheduled', 'created_at' => now()->subHours(3)]);
        $appointment->statusEvents()->create([
            'from_status' => 'scheduled',
            'to_status' => 'cancelled',
            'notes' => 'CONFIDENCIAL-cancelacion',
            'created_at' => now()->subHour(),
        ]);
        $unit = MedicalUnit::query()->create(['name' => 'Unidad de prueba', 'status' => 'active']);
        $room = $unit->procedureAreas()->create(['type' => 'operating']);
        $patient->appointments()->create([
            'medical_unit_id' => $unit->id,
            'procedure_area_id' => $room->id,
            'status' => 'scheduled',
            'starts_at' => now()->addDays(5),
            'created_at' => now()->subHours(2),
            'metadata' => ['procedure_name' => 'CONFIDENCIAL-procedimiento'],
        ]);

        $this->authorizeMobile($patient->user);
        $response = $this->getJson(self::MOBILE.'?patient_id='.$other->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertExactJsonStructure([
                'success',
                'data' => ['notifications' => ['*' => ['id', 'type', 'title', 'message', 'occurred_at']]],
            ])
            ->assertDontSee('CONFIDENCIAL');

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $items = $response->json('data.notifications');
        $this->assertSame(['appointment', 'surgery', 'appointment'], array_column($items, 'type'));
        $this->assertSame([
            now()->subHour()->toIso8601String(),
            now()->subHours(2)->toIso8601String(),
            now()->subHours(3)->toIso8601String(),
        ], array_column($items, 'occurred_at'));
        $this->assertStringContainsString('cancelada', $items[0]['title']);
        $this->assertStringContainsString(now()->addDays(3)->format('d/m/Y'), $items[0]['message']);
        $this->assertStringContainsString(now()->addDays(5)->format('d/m/Y'), $items[1]['message']);
        $this->assertStringContainsString('agendada', $items[2]['title']);
        $this->assertCount(3, array_unique(array_column($items, 'id')));
        foreach ($items as $item) {
            foreach (['id', 'title', 'message'] as $field) {
                $this->assertIsString($item[$field]);
                $this->assertNotSame('', trim($item[$field]));
            }
        }

        Auth::forgetGuards();
        $this->withoutToken()->actingAs($patient->user, 'web')
            ->getJson(route('patient.notifications.index', ['patient_id' => $other->id]))
            ->assertOk()
            ->assertExactJson($response->json());
        $this->assertDatabaseCount('appointment_status_events', 2);
        $this->assertSame('cancelled', $appointment->fresh()->status);
    }

    public function test_order_history_uses_pharmacy_and_delivery_events_without_repeating_the_current_status(): void
    {
        $this->freezeSecond();
        $patient = $this->patient();
        $other = $this->patient();
        $other->orders()->create(['status' => 'preparing', 'ordered_at' => now()]);
        $order = $patient->orders()->create([
            'status' => 'delivered',
            'ordered_at' => now()->subHours(4),
            'metadata' => ['messenger_last_note' => 'CONFIDENCIAL-entrega'],
        ]);
        AuditLog::query()->create([
            'auditable_type' => PatientOrder::class,
            'auditable_id' => $order->id,
            'event' => 'pharmacy.order.status_updated',
            'payload' => ['context' => ['status' => 'preparing', 'notes' => 'CONFIDENCIAL-farmacia']],
            'created_at' => now()->subHours(3),
        ]);
        $route = $order->deliveryRoutes()->create(['status' => 'delivered']);
        $route->reports()->create(['status' => 'in_route', 'reported_at' => now()->subHours(2)]);
        $route->reports()->create(['status' => 'delivered', 'reported_at' => now()->subHour(), 'notes' => 'CONFIDENCIAL-reporte']);

        $this->authorizeMobile($patient->user);
        $items = $this->getJson(self::MOBILE)->assertOk()->assertDontSee('CONFIDENCIAL')->json('data.notifications');

        $this->assertSame(['order', 'order', 'order'], array_column($items, 'type'));
        $this->assertSame(['Pedido entregado', 'Pedido enviado', 'Pedido en curso'], array_column($items, 'title'));
        $this->assertSame([
            now()->subHour()->toIso8601String(),
            now()->subHours(2)->toIso8601String(),
            now()->subHours(3)->toIso8601String(),
        ], array_column($items, 'occurred_at'));
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertDatabaseCount('delivery_reports', 2);
    }

    public function test_store_orders_are_scoped_to_the_user_and_omit_items_and_delivery_details(): void
    {
        $this->freezeSecond();
        $this->user('doctor'); // User and patient IDs must differ to detect filtering by the wrong key.
        $patient = $this->patient();
        foreach ([$patient, $this->patient()] as $owner) {
            $submittedAt = $owner->is($patient) ? now()->subHour() : now();
            PharmacyStoreOrder::query()->create([
                'user_id' => $owner->user_id,
                'client_request_id' => (string) Str::uuid(),
                'status' => 'submitted',
                'subtotal' => 25,
                'total' => 25,
                'items' => [['name' => 'CONFIDENCIAL-medicamento']],
                'address' => ['street' => 'CONFIDENCIAL-direccion'],
                'terms_accepted_at' => $submittedAt,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
            ]);
        }

        $this->authorizeMobile($patient->user);
        $this->getJson(self::MOBILE)
            ->assertOk()
            ->assertJsonCount(1, 'data.notifications')
            ->assertJsonPath('data.notifications.0.type', 'order')
            ->assertJsonPath('data.notifications.0.occurred_at', now()->subHour()->toIso8601String())
            ->assertDontSee('CONFIDENCIAL');
    }

    public function test_wallet_notifications_are_read_only_and_scoped_to_owner_mode_currency_and_service(): void
    {
        $this->freezeSecond();
        config(['wallet-payments.enabled' => true, 'wallet-payments.mode' => 'test']);
        $patient = $this->patient();
        $account = [
            'user_id' => $patient->user_id,
            'mode' => 'test',
            'currency' => 'MXN',
            'scope' => 'health_services',
        ];
        $wallet = $this->creditWallet($account, 1);
        $this->creditWallet(['user_id' => $this->patient()->user_id] + $account);
        $this->creditWallet(['mode' => 'live'] + $account);
        $this->creditWallet(['currency' => 'USD'] + $account);
        $this->creditWallet(['scope' => 'other'] + $account);

        $this->authorizeMobile($patient->user);
        $this->getJson('https://localhost'.self::MOBILE)
            ->assertOk()
            ->assertJsonCount(1, 'data.notifications')
            ->assertJsonPath('data.notifications.0.type', 'wallet')
            ->assertJsonPath('data.notifications.0.occurred_at', now()->subHour()->toIso8601String())
            ->assertJsonMissingPath('data.notifications.0.amount_cents')
            ->assertDontSee('CONFIDENCIAL')
            ->assertDontSee('987.65');

        $this->assertSame(98765, $wallet->balanceCents());
        $this->assertDatabaseCount('mobile_wallet_movements', 5);
    }

    public function test_web_sorts_community_rewards_and_orders_without_history_by_event_time(): void
    {
        $patient = $this->patient();
        $patient->orders()->create(['status' => 'in_route', 'updated_at' => now()->subHour()]);
        $wallet = app(TokenWallet::class);
        foreach ([$patient, $this->patient()] as $owner) {
            $activityId = DB::table('community_activities')->insertGetId([
                'user_id' => $owner->user_id,
                'community_key' => 'demo',
                'community_name' => 'Comunidad de prueba',
                'kind' => 'event',
                'title' => 'CONFIDENCIAL-evento',
                'starts_at' => now()->addDay(),
            ]);
            $wallet->creditEvent($owner->user_id, $activityId, 'CONFIDENCIAL-evento');
        }

        $this->actingAs($patient->user)->getJson(route('patient.notifications.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data.notifications')
            ->assertJsonPath('data.notifications.0.type', 'wallet')
            ->assertJsonPath('data.notifications.1.type', 'order')
            ->assertDontSee('CONFIDENCIAL');
        $this->assertSame(1, $wallet->balance($patient->user_id));
    }

    private function creditWallet(array $attributes, int $hoursAgo = 0): MobileWalletAccount
    {
        $account = MobileWalletAccount::query()->create($attributes);
        $recharge = $account->recharges()->create([
            'id' => (string) Str::uuid(),
            'client_request_id' => (string) Str::uuid(),
            'amount_cents' => 98765,
            'status' => 'succeeded',
        ]);
        $account->movements()->create([
            'id' => (string) Str::uuid(),
            'recharge_id' => $recharge->id,
            'type' => 'recharge',
            'amount_cents' => 98765,
            'source_key' => 'CONFIDENCIAL-origen-'.$recharge->id,
            'created_at' => now()->subHours($hoursAgo),
        ]);

        return $account;
    }

    private function patient(): Patient
    {
        return $this->user('patient')->patient()->create(['full_name' => 'CONFIDENCIAL-paciente', 'status' => 'active']);
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'name' => 'CONFIDENCIAL-usuario',
            'username' => (string) Str::uuid(),
            'role' => $role,
            'module' => $role,
            'status' => 'active',
        ]);
    }

    private function authorizeMobile(User $user): void
    {
        $this->withToken($user->createToken('notifications', ['mobile:access', 'role:'.$user->role], now()->addHour())->plainTextToken);
    }
}
