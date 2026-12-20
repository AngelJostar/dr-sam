@extends('pediatric-icu.layout')
@use('App\Services\PediatricIcu\OrderBoard')
@push('scripts')
    <script defer src="{{ asset('js/pediatric-icu-board-refresh.js') }}?v={{ filemtime(public_path('js/pediatric-icu-board-refresh.js')) }}"></script>
@endpush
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
                @if($unit->nptExternalCode())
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
                <span>{{ OrderBoard::FILTERS[$key] }}<strong data-icu-live-count="{{ $key }}">{{ $counts[$key] }}</strong></span>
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
    <section class="box" data-icu-live-board="{{ route('pediatric-icu.board-status', $filters + request()->only('page')) }}">
        <div class="sectionhead">
            <h2>Solicitudes <small data-icu-live-total>{{ $orders->total() }}</small></h2>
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
                        <th scope="col">Validación / envío</th>
                        <th scope="col">Ajustes</th>
                        <th scope="col">Estado de proceso</th>
                    </tr>
                </thead>
                <tbody data-icu-live-rows>
                    @include('pediatric-icu.order-rows')
                </tbody>
            </table>
        </div>
        <div data-icu-live-pager>@include('pediatric-icu.pager', ['pages' => $orders])</div>
    </section>
@endif
@endsection
