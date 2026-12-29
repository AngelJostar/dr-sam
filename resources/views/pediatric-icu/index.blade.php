@extends('pediatric-icu.board')
@use('App\Services\PediatricIcu\OrderBoard')
@push('scripts')
    <script defer src="{{ asset('js/pediatric-icu-board-refresh.js') }}?v={{ filemtime(public_path('js/pediatric-icu-board-refresh.js')) }}"></script>
@endpush
@if($unit)
    @php
        $nutrition = $service === 'npt';
        $serviceName = OrderBoard::SERVICES[$service];
        $createRoute = $nutrition ? 'pediatric-icu.create' : 'pediatric-icu.service.create';
        $base = ['unit' => $unit->id] + ($nutrition ? [] : ['service' => $service]);
        $filters = $base + request()->only(OrderBoard::FILTER_KEYS);
        $liveUrl = route('pediatric-icu.board-status', $filters + request()->only('page'));
        $activeTab = OrderBoard::tabFor(request('state'));

        $title = $serviceName;
        $subtitle = 'Solicitudes pediátricas de '.$unit->name;
        $stats = [];
        foreach (['pending' => 'clock', 'preparing' => 'flask', 'delivered' => 'check'] as $key => $icon) {
            $stats[] = [
                'label' => OrderBoard::FILTERS[$key], 'value' => $counts[$key], 'icon' => $icon,
                'liveKey' => $key,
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
            'Ver', 'Mensajes', $nutrition ? 'Validación / envío' : 'Aprobación', 'Ajustes', 'Estado de proceso',
        ];
        $emptyIcon = 'pediatric_icu';
        $emptyMessage = 'No hay solicitudes para esta selección';
    @endphp
    @section('board-actions')
        @if($canWrite)
            @if(!$nutrition || $unit->nptExternalCode())
                <a class="ghost" href="{{ route($createRoute, $base + ['local_draft' => 1]) }}">Borrador local</a>
            @endif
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
        @include('pediatric-icu.order-rows')
    @endsection
@endif
