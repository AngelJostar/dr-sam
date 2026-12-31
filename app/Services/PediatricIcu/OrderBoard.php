<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\ProviderRequest;
use App\Support\MixtureAuthorizationPolicy;
use App\Support\OncologyMixtureBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OrderBoard
{
    public const SERVICES = [
        'npt' => 'Nutrición parenteral', 'nitric' => 'Óxido nítrico',
        'biomed' => 'Biomédica', 'lab' => 'Laboratorio',
    ];

    public const FILTER_KEYS = ['state', 'q', 'from', 'to', 'patient'];

    public const TABS = [
        'all' => 'Solicitudes', 'approvals' => 'Aprobaciones', 'adjustment' => 'Ajustes',
        'tracking' => 'Seguimiento', 'delivered' => 'Entregas', 'history' => 'Historial',
    ];

    public const FILTERS = [
        'all' => 'Todas', 'pending' => 'Pendientes', 'approvals' => 'Por aprobar',
        'messages' => 'Mensajería', 'adjustment' => 'En ajuste',
        'tracking' => 'En seguimiento', 'preparing' => 'En preparación',
        'route' => 'En ruta', 'delivered' => 'Entregadas', 'history' => 'Historial',
    ];

    public function __construct(private PediatricWorkspace $workspace) {}

    public static function tabFor(?string $state): string
    {
        return match ($state) {
            'preparing', 'route' => 'tracking',
            default => isset(self::TABS[$state]) ? $state : 'all',
        };
    }

    public function query(MedicalUnit $unit, Request $request, string $service = 'npt'): Builder
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:100', 'state' => ['nullable', Rule::in(array_keys(self::FILTERS))],
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'patient' => 'nullable|integer',
        ]);

        return $this->workspace->orders($unit, $service)
            ->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('required_at', '>=', $date))
            ->when($data['to'] ?? null, fn ($q, $date) => $q->whereDate('required_at', '<=', $date))
            ->when($data['patient'] ?? null, fn ($q, $patient) => $q->where('patient_id', $patient))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($search) => $search
                ->where('external_id', 'like', "%$term%")->orWhere('payload->clinical_format->registration', 'like', "%$term%")
                ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%$term%")
                    ->orWhere('platform_number', 'like', "%$term%"))));
    }

    public function filtered(Builder $query, ?string $state): Builder
    {
        $query = clone $query;

        return match ($state) {
            'pending' => $query->whereNotIn('status', [...OncologyMixtureBoard::CLOSED, 'preparing', 'dispensed', 'ready', 'in_route']),
            'approvals', 'adjustment', 'tracking' => $this->filterProgress($query, $state),
            'messages' => $query->whereHas('interactions', fn ($q) => $q->where('type', 'message')),
            'preparing' => $query->whereIn('status', ['preparing', 'dispensed', 'ready']),
            'route' => $query->where('status', 'in_route'),
            'delivered' => $query->whereIn('status', ['delivered', 'completed']),
            'history' => $query->whereIn('status', OncologyMixtureBoard::CLOSED),
            default => $query,
        };
    }

    private function filterProgress(Builder $query, string $state): Builder
    {
        $query->whereNotIn('status', OncologyMixtureBoard::CLOSED);
        $inAdjustment = fn (Builder $q) => $q
            ->whereNotNull('payload->adjustment_hold')->where('payload->adjustment_hold', true)
            ->orWhereHas('interactions', fn ($entries) => $entries->where('type', 'adjustment')->where('status', 'open'))
            ->orWhere(fn (Builder $central) => $central
                ->whereNotNull('payload->central_adjustment')->where('payload->central_adjustment', true));
        if ($state === 'adjustment') {
            return $query->where($inAdjustment);
        }
        $query->whereNot($inAdjustment);

        // Una solicitud local puede seguir en "requested" después de ambas autorizaciones.
        $grammar = $query->getQuery()->getGrammar();
        $nursing = $grammar->wrap('payload->authorizations->nursing');
        $legacy = $grammar->wrap('payload->authorizations->operational');
        $pharmacy = $grammar->wrap('payload->authorizations->pharmacy');
        $awaiting = fn (Builder $q) => $q->whereIn('status', ['requested', 'pending'])
            ->whereRaw("(COALESCE($nursing, $legacy, 'pending') = 'pending' OR COALESCE($pharmacy, 'pending') = 'pending')");

        return $state === 'approvals' ? $query->where($awaiting) : $query->whereNot($awaiting);
    }

    public static function approval(ProviderRequest $order): string
    {
        if (in_array($order->status, ['cancelled', 'rejected'], true) || in_array('rejected', $order->payload['authorizations'] ?? [], true)) {
            return 'No aprobada';
        }

        if (MixtureAuthorizationPolicy::usesDirectPediatricDispatch($order->payload, $order->request_type)) {
            return match (true) {
                $order->mixtureIntegration?->remote_status === 'materialization_failed' => 'Error de integración',
                $order->mixtureIntegration?->cbta_request_id !== null => 'Recibida en MezclasPro',
                $order->mixtureIntegration?->sync_status === 'failed' => 'Envío no confirmado',
                default => 'Pendiente de envío',
            };
        }
        if ($order->request_type !== 'npt') {
            return in_array($order->status, ['requested', 'pending'], true) ? 'Pendiente' : '—';
        }

        return MixtureAuthorizationPolicy::allApproved($order->payload, 'npt') ? 'Aprobada' : 'Pendiente';
    }

    public static function cancellable(ProviderRequest $order): bool
    {
        // Direct dispatch can already have reached the central even if the response was lost.
        return ! MixtureAuthorizationPolicy::usesDirectPediatricDispatch($order->payload, $order->request_type)
            && $order->status === 'requested' && ! $order->mixtureIntegration?->cbta_request_id
            && ! in_array('approved', $order->payload['authorizations'] ?? [], true);
    }
}
