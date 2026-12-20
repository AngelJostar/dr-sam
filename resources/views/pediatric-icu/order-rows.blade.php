@use('App\Services\PediatricIcu\OrderBoard')
@use('App\Support\OncologyMixtureBoard')
@php
    $base = ['unit' => $unit->id];
@endphp
@forelse($orders as $order)
    @php
        $link = route('pediatric-icu.show', $base + ['order' => $order->id]);
        $folio = $order->external_id ?: '#'.$order->id;
        $approval = OrderBoard::approval($order);
        $approvalClass = match ($approval) {
            'Aprobada', 'Recibida en MezclasPro' => 'is-approved',
            'Rechazada', 'Error de integración', 'Envío no confirmado' => 'is-rejected',
            default => 'is-neutral',
        };
        $onHold = data_get($order->payload, 'adjustment_hold');
        $state = $onHold ? 'En ajuste' : OncologyMixtureBoard::statusLabel($order);
        $stateClass = match ($state) {
            'Pendiente', 'En ajuste' => 'is-pending',
            'Entregada' => 'is-neutral',
            'Cancelada', 'Rechazada', 'Error de integración' => 'is-rejected',
            default => 'is-progress',
        };
    @endphp
    <tr>
        <td><span class="icu-order-type">{{ data_get($order->payload, 'clinical_format.npt_mode') === 'ADULT' ? 'NPT adulto' : 'NPT pediátrica' }}</span></td>
        <td>{{ $order->mixtureIntegration?->cbta_request_id ?? '—' }}</td>
        <td><a class="icu-folio" href="{{ $link }}">{{ $folio }}</a></td>
        <td>{{ $unit->institution?->name ?? '—' }}</td>
        <td>{{ $unit->name }}</td>
        <td>{{ $order->patient?->full_name ?? '—' }}</td>
        @foreach ([$order->requested_at, $order->required_at] as $date)
            <td>
                @if ($date)
                    <time datetime="{{ $date->toIso8601String() }}">{{ $date->format('d/m/Y H:i') }}</time>
                @else
                    —
                @endif
            </td>
        @endforeach
        <td>{{ $order->payload['lot'] ?? $order->payload['batch'] ?? $order->payload['lot_number'] ?? '—' }}</td>
        <td data-drsam-table-filter-value="{{ $folio }}">
            <a class="icu-order-view" href="{{ $link }}" aria-label="Ver solicitud {{ $folio }}">Ver</a>
        </td>
        <td data-drsam-table-filter-value="{{ $order->unread_count ? 'Sin leer' : ($order->messages_count ? 'Leídos' : 'Sin mensajes') }}">
            <a class="icu-order-messages" href="{{ $link }}#mensajes" aria-label="Mensajes de {{ $folio }}, {{ $order->messages_count }} mensajes, {{ $order->unread_count }} sin leer">
                <x-klini-icon name="mensajes"/>
                {{ $order->messages_count }}
                @if($order->unread_count)<span class="icu-unread">{{ $order->unread_count }} sin leer</span>@endif
            </a>
        </td>
        <td><span class="icu-order-badge {{ $approvalClass }}">{{ $approval }}</span></td>
        <td>
            <a class="icu-order-badge {{ $onHold ? 'is-pending' : 'is-neutral' }}" href="{{ $link }}#ajustes">
                {{ $order->adjustments_count ? $order->adjustments_count.($order->adjustments_count === 1 ? ' ajuste' : ' ajustes') : 'Sin ajustes' }}
            </a>
        </td>
        <td><span class="icu-order-badge {{ $stateClass }}">{{ $state }}</span></td>
    </tr>
@empty
    <tr>
        <td colspan="14">
            <div class="icu-orders-empty">
                <x-klini-icon name="pediatric_icu"/>
                <strong>No hay solicitudes para esta selección</strong>
            </div>
        </td>
    </tr>
@endforelse
