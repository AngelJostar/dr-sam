@extends('pediatric-icu.layout')
@use('App\Services\PediatricIcu\OrderBoard')
@use('App\Support\OncologyMixtureBoard')
@section('content')
@if($unit)
    @php
        $base = ['unit' => $unit->id];
        $filters = $base + request()->only('q', 'state', 'from', 'to', 'patient');
    @endphp
    <header class="hero">
        <div>
            <p class="kicker">Operación hospitalaria</p>
            <h1>Nutrición parenteral<i>.</i></h1>
            <p class="sub">Solicitudes pediátricas de {{ $unit->name }}</p>
        </div>
        @if($canWrite)
            <div class="cluster">
                @if($unit->cbta_external_code)
                    <a class="ghost" href="{{ route('pediatric-icu.create', $base + ['local_draft' => 1]) }}">Borrador local</a>
                @endif
                <a href="{{ route('pediatric-icu.create', $base) }}" class="primary"><span class="icu-plus">+</span> Nueva solicitud</a>
            </div>
        @endif
    </header>
    <div class="cards">
        @foreach(['pending' => 'M12 6v6l4 2 M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0', 'preparing' => 'M9 3h6M10 3v6l-7 10q-1 2 2 2h14q3 0 2-2L14 9V3 M7 14h10', 'delivered' => 'M8 12l3 3 5-6 M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0'] as $key => $path)
            <a class="sitecard icu-stat" href="{{ route('pediatric-icu.dashboard', ['state' => $key] + $filters) }}" @if(request('state') === $key) aria-current="true" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
                <span>{{ OrderBoard::FILTERS[$key] }}<strong>{{ $counts[$key] }}</strong></span>
            </a>
        @endforeach
    </div>
    @if($drafts->isNotEmpty())
        <details class="box icu-pad" open>
            <summary>Mis borradores ({{ $drafts->count() }})</summary>
            @foreach($drafts as $draft)
                <div class="icu-entry cluster">
                    <strong>{{ $draft->patient?->full_name }}</strong>
                    <span>{{ $draft->mode === 'quote' ? 'Cotización' : 'Solicitud' }} · {{ $draft->updated_at->format('d/m/Y H:i') }}</span>
                    <a class="mini" href="{{ route('pediatric-icu.create', $base + ['draft' => $draft->id]) }}">Continuar</a>
                </div>
            @endforeach
        </details>
    @endif
    <form class="icu-filters" method="get" action="{{ route('pediatric-icu.dashboard') }}">
        <input type="hidden" name="unit" value="{{ $unit->id }}">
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
    <section class="box">
        <div class="sectionhead">
            <h2>Solicitudes <small>{{ $orders->total() }}</small></h2>
            <div class="cluster"><a class="ghost" href="{{ route('pediatric-icu.export', $filters + ['format' => 'xlsx']) }}">Excel</a>
                <a class="ghost" href="{{ route('pediatric-icu.export', $filters) }}"><svg viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>Exportar CSV</a></div>
        </div>
        <div class="tablewrap icu-orders-wrap">
            <table class="icu-orders" aria-label="Solicitudes de nutrición parenteral" data-drsam-table-filter-empty>
                <thead>
                    <tr>
                        <th scope="col">Tipo</th>
                        <th scope="col">ID mezcla</th>
                        <th scope="col">No. solicitud</th>
                        <th scope="col">Institución</th>
                        <th scope="col">Hospital</th>
                        <th scope="col">Paciente</th>
                        <th scope="col">Fecha y hora de solicitud</th>
                        <th scope="col">Fecha y hora programada de entrega</th>
                        <th scope="col">Lote</th>
                        <th scope="col">Ver</th>
                        <th scope="col">Mensajes</th>
                        <th scope="col">Aprobación</th>
                        <th scope="col">Ajustes</th>
                        <th scope="col">Estado de proceso</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($orders as $order)
                    @php
                        $link = route('pediatric-icu.show', $base + ['order' => $order->id]);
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
                        <td><span class="icu-order-type">NPT pediátrica</span></td>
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
                </tbody>
            </table>
        </div>
        @include('pediatric-icu.pager', ['pages' => $orders])
    </section>
@endif
@endsection
