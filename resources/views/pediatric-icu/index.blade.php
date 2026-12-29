@extends('pediatric-icu.board')
@use('App\Services\PediatricIcu\OrderBoard')
@use('App\Support\OncologyMixtureBoard')
@if($unit)
    @php
        $nutrition = $service === 'npt';
        $serviceName = OrderBoard::SERVICES[$service];
        $createRoute = $nutrition ? 'pediatric-icu.create' : 'pediatric-icu.service.create';
        $showRoute = $nutrition ? 'pediatric-icu.show' : 'pediatric-icu.service.show';
        $base = ['unit' => $unit->id] + ($nutrition ? [] : ['service' => $service]);
        $filters = $base + request()->only(OrderBoard::FILTER_KEYS);
        $activeTab = OrderBoard::tabFor(request('state'));

        $title = $serviceName;
        $subtitle = 'Solicitudes pediátricas de '.$unit->name;
        $stats = [];
        foreach (['pending' => 'clock', 'preparing' => 'flask', 'delivered' => 'check'] as $key => $icon) {
            $stats[] = [
                'label' => OrderBoard::FILTERS[$key], 'value' => $counts[$key], 'icon' => $icon,
                'url' => route('pediatric-icu.dashboard', ['state' => $key] + $filters),
                'active' => request('state') === $key,
            ];
        }
        $tabLabel = 'Operación';
        $tabs = OrderBoard::TABS;
        $tabParam = 'state';
        $tabFilters = $filters;
        $panelTitle = $tabs[$activeTab];
        $tableLabel = 'Solicitudes de '.mb_strtolower($serviceName);
        $rows = $orders;
        $columns = [
            'Tipo', 'ID solicitud', 'No. solicitud', 'Institución', 'Hospital', 'Paciente',
            'Fecha y hora de solicitud', 'Fecha y hora programada de entrega', 'Lote',
            'Ver', 'Mensajes', 'Aprobación', 'Ajustes', 'Estado de proceso',
        ];
        $emptyIcon = 'pediatric_icu';
        $emptyMessage = 'No hay solicitudes para esta selección';
    @endphp
    @section('board-actions')
        @if($canWrite)
            <a class="ghost" href="{{ route($createRoute, $base + ['local_draft' => 1]) }}">Borrador local</a>
            <a href="{{ route($createRoute, $base) }}" class="primary"><span class="icu-plus">+</span> Nueva solicitud</a>
        @endif
    @endsection

    @section('before-tabs')
        @if($drafts->isNotEmpty())
            <details class="box icu-pad" open>
                <summary>Mis borradores ({{ $drafts->count() }})</summary>
                @foreach($drafts as $draft)
                    <div class="icu-entry cluster">
                        <strong>{{ $draft->patient?->full_name }}</strong>
                        <span>{{ $draft->mode === 'quote' ? 'Cotización' : 'Solicitud' }} · {{ $draft->updated_at->format('d/m/Y H:i') }}</span>
                        <a class="mini" href="{{ route($createRoute, $base + ['draft' => $draft->id]) }}">Continuar</a>
                    </div>
                @endforeach
            </details>
        @endif
    @endsection

    @section('board-filters')
        <form class="icu-filters" method="get" action="{{ route('pediatric-icu.dashboard') }}">
            <input type="hidden" name="unit" value="{{ $unit->id }}">
            <input type="hidden" name="service" value="{{ $service }}">
            @if(request('patient'))<input type="hidden" name="patient" value="{{ request('patient') }}">@endif
            <label class="icu-field">Entrega desde<input type="date" name="from" value="{{ request('from') }}"></label>
            <label class="icu-field">Hasta<input type="date" name="to" value="{{ request('to') }}"></label>
            <label class="icu-field icu-search">Buscar solicitud<input type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Folio, paciente o registro"></label>
            <label class="icu-field">Estado
                <select name="state">@foreach(OrderBoard::FILTERS as $key => $label)<option value="{{ $key }}" @selected(request('state') === $key)>{{ $label }}</option>@endforeach</select>
            </label>
            <button class="soft">Filtrar</button>
            <a class="ghost" href="{{ route('pediatric-icu.dashboard', $base) }}">Limpiar</a>
        </form>
    @endsection

    @section('board-export')
        <div class="cluster">
            <a class="ghost" href="{{ route('pediatric-icu.export', $filters + ['format' => 'xlsx']) }}">Excel</a>
            <a class="ghost" href="{{ route('pediatric-icu.export', $filters) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>Exportar CSV</a>
        </div>
    @endsection

    @section('board-rows')
        @foreach($orders as $order)
            @php
                $link = route($showRoute, ['order' => $order->id] + $filters);
                $folio = $order->external_id ?: '#'.$order->id;
                $approval = OrderBoard::approval($order);
                $approvalClass = match ($approval) {
                    'Aprobada' => 'is-approved',
                    'Rechazada' => 'is-rejected',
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
                <td><span class="icu-order-type">{{ $nutrition ? 'NPT pediátrica' : $serviceName }}</span></td>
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
        @endforeach
    @endsection
@endif
