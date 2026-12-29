<?php

namespace App\Services\Patient;

use App\Models\AuditLog;
use App\Models\DeliveryReport;
use App\Models\MobileWalletMovement;
use App\Models\Patient;
use App\Models\PatientOrder;
use App\Models\PharmacyStoreOrder;
use App\Models\User;
use App\Services\Wallet\MobileWalletService;
use App\Services\Wallet\WalletPaymentException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PatientNotificationFeed
{
    private const LIMIT = 60;

    private const ORDER_STAGES = [
        'created' => ['registered', 'Pedido registrado', 'Recibimos tu pedido de farmacia.'],
        'received' => ['processing', 'Pedido en curso', 'La farmacia está procesando tu pedido.'],
        'preparing' => ['processing', 'Pedido en curso', 'La farmacia está preparando tu pedido.'],
        'picked_up' => ['sent', 'Pedido enviado', 'Tu pedido salió de la farmacia.'],
        'in_route' => ['sent', 'Pedido enviado', 'Tu pedido está en camino.'],
        'delivered' => ['delivered', 'Pedido entregado', 'Se confirmó la entrega de tu pedido.'],
        'cancelled' => ['cancelled', 'Pedido cancelado', 'Se canceló tu pedido de farmacia.'],
    ];

    private const STORE_STAGES = [
        'submitted' => ['Solicitud de pedido enviada', 'Enviamos tu solicitud a la farmacia para su revisión.'],
        'reviewing' => ['Pedido en curso', 'La farmacia está revisando tu solicitud.'],
        'ready' => ['Pedido listo', 'La farmacia marcó tu pedido como listo.'],
        'cancelled' => ['Pedido cancelado', 'Se canceló tu solicitud de farmacia.'],
    ];

    private const MOVEMENTS = [
        'recharge' => ['Recarga acreditada', 'Se acreditó una recarga en tu billetera.'],
        'refund' => ['Recarga reembolsada', 'Se registró un reembolso de tu recarga.'],
        'service_payment' => ['Pago con billetera', 'Se registró un pago con tu saldo.'],
        'service_reversal' => ['Pago revertido', 'Se devolvió el saldo de un pago a tu billetera.'],
    ];

    /** @return list<array{id: string, type: string, title: string, message: string, occurred_at: string}> */
    public function forPatient(Patient $patient, User $user): array
    {
        if (! $user->exists || ! $patient->exists || $user->role !== 'patient' || $user->status !== 'active'
            || ! $user->patient()->whereKey($patient->id)->where('status', 'active')->exists()) {
            return [];
        }

        $notices = [
            ...$this->appointments($patient),
            ...$this->orders($patient),
            ...$this->storeOrders($user),
            ...$this->wallet($user),
        ];

        return collect($notices)->sortByDesc('occurred_at')->take(self::LIMIT)->values()->all();
    }

    private function appointments(Patient $patient): array
    {
        $query = $patient->appointments()->select(['id', 'medical_unit_id', 'status', 'starts_at', 'created_at', 'updated_at']);
        $hasAreas = Schema::hasTable('procedure_areas') && Schema::hasColumn('appointments', 'procedure_area_id');
        if ($hasAreas) {
            $query->addSelect('procedure_area_id')->with('procedureArea:id,medical_unit_id,type');
        }
        $hasEvents = Schema::hasTable('appointment_status_events');
        $query->where(function ($appointments) use ($hasEvents) {
            $appointments->whereIn('status', ['scheduled', 'confirmed', 'cancelled']);
            if ($hasEvents) {
                $appointments->orWhereHas('statusEvents', fn ($events) => $events->whereIn('to_status', ['scheduled', 'cancelled']));
            }
        });
        if ($hasEvents) {
            foreach (['scheduled', 'cancelled'] as $status) {
                $query->withMin([
                    'statusEvents as '.$status.'_at' => fn ($events) => $events->where('to_status', $status)
                        ->where(fn ($from) => $from->whereNull('from_status')->orWhere('from_status', '!=', $status)),
                ], 'created_at')->withCasts([$status.'_at' => 'datetime']);
            }
        }

        $notices = [];
        foreach ($query->latest('updated_at')->latest('id')->limit(self::LIMIT)->get() as $appointment) {
            $area = $hasAreas ? $appointment->procedureArea : null;
            if ($area && $area->medical_unit_id !== $appointment->medical_unit_id) {
                continue;
            }
            $surgery = $area?->type === 'operating';
            $type = $surgery ? 'surgery' : 'appointment';
            $id = $type.'-'.$appointment->id;
            $date = $appointment->starts_at?->format('d/m/Y \a \l\a\s H:i');
            $label = $surgery ? 'tu procedimiento quirúrgico' : 'tu consulta médica';
            $scheduled = $appointment->scheduled_at ?? (in_array($appointment->status, ['scheduled', 'confirmed'], true)
                ? $appointment->created_at : null);
            $cancelled = $appointment->cancelled_at ?? ($appointment->status === 'cancelled' ? $appointment->updated_at : null);
            if ($cancelled) {
                $notices[] = $this->notice($id.'-cancelled', $type, $cancelled,
                    $surgery ? 'Procedimiento quirúrgico cancelado' : 'Consulta cancelada',
                    $date ? "Se canceló {$label} del {$date}." : "Se canceló {$label}.");
            }
            if ($scheduled) {
                $notices[] = $this->notice($id.'-scheduled', $type, $scheduled,
                    $surgery ? 'Procedimiento quirúrgico programado' : 'Consulta agendada',
                    $date ? "Se programó {$label} para el {$date}." : 'Se agregó un evento a tu calendario.');
            }
        }

        return $notices;
    }

    private function orders(Patient $patient): array
    {
        if (! Schema::hasTable('patient_orders')) {
            return [];
        }

        $orders = $patient->orders()->latest('updated_at')->latest('id')->limit(self::LIMIT)
            ->get(['id', 'status', 'ordered_at', 'created_at', 'updated_at']);
        if ($orders->isEmpty()) {
            return [];
        }

        // The pharmacy and courier can both report the same stage. Keep its first recorded time.
        $history = collect();
        if (Schema::hasTable('audit_logs')) {
            $history = AuditLog::query()->where('auditable_type', PatientOrder::class)
                ->whereIn('auditable_id', $orders->modelKeys())
                ->whereIn('event', ['pharmacy.order.status_updated', 'external_pharmacy.order.status_updated'])
                ->whereIn('payload->context->status', array_keys(self::ORDER_STAGES))
                ->select(['auditable_id as order_id', 'payload->context->status as stage'])
                ->selectRaw('MIN(created_at) as occurred_at')->groupBy('auditable_id', 'stage')
                ->withCasts(['occurred_at' => 'datetime'])->get();
        }
        if (Schema::hasTable('delivery_routes') && Schema::hasTable('delivery_reports')) {
            $reports = DeliveryReport::query()->join('delivery_routes', 'delivery_routes.id', '=', 'delivery_reports.delivery_route_id')
                ->whereIn('delivery_routes.patient_order_id', $orders->modelKeys())
                ->whereIn('delivery_reports.status', ['picked_up', 'in_route', 'delivered'])
                ->select(['delivery_routes.patient_order_id as order_id', 'delivery_reports.status as stage'])
                ->selectRaw('MIN(delivery_reports.reported_at) as occurred_at')
                ->groupBy('delivery_routes.patient_order_id', 'delivery_reports.status')
                ->withCasts(['occurred_at' => 'datetime'])->get();
            $history = $history->concat($reports);
        }

        $notices = [];
        foreach ($history->sortBy('occurred_at') as $event) {
            if ($event->occurred_at && isset(self::ORDER_STAGES[$event->stage])) {
                [$stage, $title, $message] = self::ORDER_STAGES[$event->stage];
                $id = 'order-'.$event->order_id.'-'.$stage;
                $notices[$id] ??= $this->notice($id, 'order', $event->occurred_at, $title, $message);
            }
        }
        foreach ($orders as $order) {
            $at = $order->status === 'created' ? ($order->ordered_at ?? $order->created_at) : $order->updated_at;
            if ($at && isset(self::ORDER_STAGES[$order->status])) {
                [$stage, $title, $message] = self::ORDER_STAGES[$order->status];
                $id = 'order-'.$order->id.'-'.$stage;
                $notices[$id] ??= $this->notice($id, 'order', $at, $title, $message);
            }
        }

        return array_values($notices);
    }

    private function storeOrders(User $user): array
    {
        if (! Schema::hasTable('pharmacy_store_orders')) {
            return [];
        }

        $orders = PharmacyStoreOrder::query()->where('user_id', $user->id)
            ->whereIn('status', array_keys(self::STORE_STAGES))->latest('updated_at')->latest('id')
            ->limit(self::LIMIT)->get(['id', 'status', 'created_at', 'updated_at']);
        $notices = [];
        foreach ($orders as $order) {
            $at = $order->status === 'submitted' ? $order->created_at : $order->updated_at;
            if ($at && isset(self::STORE_STAGES[$order->status])) {
                $notices[] = $this->notice('store-order-'.$order->id.'-'.$order->status, 'order', $at, ...self::STORE_STAGES[$order->status]);
            }
        }

        return $notices;
    }

    private function wallet(User $user): array
    {
        $notices = [];
        if (Schema::hasTable('wallet_token_entries')) {
            $tokens = DB::table('wallet_token_entries')->where('user_id', $user->id)->where('amount', '>', 0)
                ->latest('created_at')->latest('id')->limit(self::LIMIT)->get(['id', 'created_at']);
            foreach ($tokens as $token) {
                $notices[] = $this->notice('wallet-token-'.$token->id, 'wallet', Carbon::parse($token->created_at),
                    'Tokens acreditados', 'Se acreditaron tokens en tu billetera.');
            }
        }

        if (! Schema::hasTable('mobile_wallet_accounts') || ! Schema::hasTable('mobile_wallet_movements')) {
            return $notices;
        }
        $wallet = app(MobileWalletService::class);
        try {
            $wallet->guardTransport(request());
            $mode = $wallet->mode();
            if ($mode === 'live' && ($user->is_demo || ! $wallet->preflightConfiguration()['credentials_binding_ready'])) {
                return $notices;
            }
        } catch (WalletPaymentException) {
            return $notices;
        }

        $movements = MobileWalletMovement::query()
            ->whereHas('account', fn ($account) => $account->where('user_id', $user->id)->where('mode', $mode)
                ->where('currency', MobileWalletService::CURRENCY)->where('scope', MobileWalletService::SCOPE))
            ->whereIn('type', array_keys(self::MOVEMENTS))->latest('created_at')->latest('id')
            ->limit(self::LIMIT)->get(['id', 'type', 'created_at']);
        foreach ($movements as $movement) {
            if (isset(self::MOVEMENTS[$movement->type])) {
                $notices[] = $this->notice('wallet-'.$movement->id, 'wallet', $movement->created_at, ...self::MOVEMENTS[$movement->type]);
            }
        }

        return $notices;
    }

    private function notice(string $id, string $type, Carbon $at, string $title, string $message): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'occurred_at' => $at->toIso8601String(),
        ];
    }
}
