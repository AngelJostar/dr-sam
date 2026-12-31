@use('App\Services\PediatricIcu\OrderBoard')
@use('App\Support\OncologyMixtureBoard')
@php
    $nutrition = $service === 'npt';
    $base = ['unit' => $unit->id] + ($nutrition ? [] : ['service' => $service]) + request()->only(OrderBoard::FILTER_KEYS);
@endphp
@forelse($orders as $order)
    @php
        $link = route($nutrition ? 'pediatric-icu.show' : 'pediatric-icu.service.show', ['order' => $order->id] + $base);
        $folio = $order->external_id ?: '#'.$order->id;
        $approval = OrderBoard::approval($order);
        $approvalClass = match ($approval) {
            'Aprobada', 'Recibida en MezclasPro' => 'is-approved',
            'No aprobada', 'Error de integración', 'Envío no confirmado' => 'is-rejected',
            default => 'is-neutral',
        };
        $onHold = data_get($order->payload, 'adjustment_hold');
        $state = $onHold ? 'En ajuste' : OncologyMixtureBoard::statusLabel($order);
        $stateClass = match ($state) {
            'Pendiente', 'En ajuste' => 'is-pending',
            'Entregada' => 'is-neutral',
            'Cancelada', 'No aprobada', 'Error de integración' => 'is-rejected',
            default => 'is-progress',
        };
    @endphp
    <tr>
        <td><span class="icu-order-type">{{ $nutrition ? (data_get($order->payload, 'clinical_format.npt_mode') === 'ADULT' ? 'NPT adulto' : 'NPT pediátrica') : OrderBoard::SERVICES[$service] }}</span></td>
        <td>{{ $nutrition ? ($order->mixtureIntegration?->cbta_request_id ?? '—') : $order->id }}</td>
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
            @if($nutrition)
            <a class="icu-order-messages" href="{{ $link }}#mensajes" aria-label="Mensajes de {{ $folio }}, {{ $order->messages_count }} mensajes, {{ $order->unread_count }} sin leer">
                <x-klini-icon name="mensajes"/>
                {{ $order->messages_count }}
                @if($order->unread_count)<span class="icu-unread">{{ $order->unread_count }} sin leer</span>@endif
            </a>
            @else
                {{ $order->messages_count }}
            @endif
        </td>
        <td><span class="icu-order-badge {{ $approvalClass }}">{{ $approval }}</span></td>
        <td>
            @if($nutrition)
            <a class="icu-order-badge {{ $onHold ? 'is-pending' : 'is-neutral' }}" href="{{ $link }}#ajustes">
                {{ $order->adjustments_count ? $order->adjustments_count.($order->adjustments_count === 1 ? ' ajuste' : ' ajustes') : 'Sin ajustes' }}
            </a>
            @else
                {{ $order->adjustments_count ?: 'Sin ajustes' }}
            @endif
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
