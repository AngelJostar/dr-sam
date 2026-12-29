@extends('pediatric-icu.board')

@push('scripts')
    <script defer src="{{ asset('js/pediatric-icu-board-refresh.js') }}?v={{ filemtime(public_path('js/pediatric-icu-board-refresh.js')) }}"></script>
@endpush
@isset($quoteModal)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/pediatric-icu-quote.css') }}?v={{ filemtime(public_path('css/pediatric-icu-quote.css')) }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('js/pediatric-icu-quote.js') }}?v={{ filemtime(public_path('js/pediatric-icu-quote.js')) }}"></script>
    @endpush
@endisset

@if($unit)
    @php
        $base = ['unit' => $unit->id];
        $title = 'Cotizaciones';
        $subtitle = 'Nutrición parenteral · '.$unit->name;
        $tabLabel = 'Estado de las cotizaciones';
        $tabs = ['' => 'Todas', 'pending' => 'Pendientes', 'approved' => 'Autorizadas', 'rejected' => 'Rechazadas', 'converted' => 'Convertidas'];
        $activeTab = $filters['status'] ?? '';
        $tabParam = 'status';
        $tabFilters = $filters;
        $stats = [];
        foreach (['pending' => 'clock', 'approved' => 'check', 'rejected' => 'cross'] as $key => $icon) {
            $stats[] = [
                'label' => $tabs[$key], 'value' => $counts[$key], 'icon' => $icon,
                'liveKey' => $key,
                'url' => route('pediatric-icu.quotes', $base + ['status' => $key] + $filters),
                'active' => $activeTab === $key,
            ];
        }
        $panelTitle = 'Cotizaciones';
        $rows = $quotes;
        $liveUrl = route('pediatric-icu.quotes.status', $base + $filters + request()->only('page'));
        $liveTotal = $quotes->total().' '.($quotes->total() === 1 ? 'cotización' : 'cotizaciones');
        $columns = ['Folio', 'Paciente', 'Registro', 'Estado', 'Importe', 'Acción'];
        $emptyIcon = 'admin-subscription';
        $emptyMessage = array_filter($filters) ? 'No hay cotizaciones con estos filtros.' : 'Todavía no hay cotizaciones en este hospital.';
    @endphp

    @section('board-actions')
        @if($canWrite)
            <a class="primary" href="{{ route('pediatric-icu.quotes.create', $base + $filters) }}"><span class="icu-plus">+</span> Nueva cotización</a>
        @endif
    @endsection

    @section('board-filters')
        <form class="icu-filters" method="get" action="{{ route('pediatric-icu.quotes') }}">
            <input type="hidden" name="unit" value="{{ $unit->id }}">
            <label class="icu-field">Registro desde<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label class="icu-field">Hasta<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <label class="icu-field icu-search">Buscar cotización
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Folio o paciente">
            </label>
            <label class="icu-field">Estado
                <select name="status">
                    <option value="">Todos los estados</option>
                    @foreach($states as $value => $label)
                        <option value="{{ $value }}" @selected($activeTab === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="soft">Filtrar</button>
            <a class="ghost" href="{{ route('pediatric-icu.quotes', $base) }}">Limpiar</a>
        </form>
    @endsection

    @section('board-rows')
        @include('pediatric-icu.quotes-rows')
    @endsection

    @section('after-board')
        @isset($quoteModal)
            <dialog class="icu-dialog icu-large npt-quote-dialog" id="npt-quote-dialog" data-icu-auto data-quotes-url="{{ route('pediatric-icu.quotes', $base + $filters) }}"
                    aria-labelledby="npt-quote-title">
                <div class="dialog-head">
                    <div><h2 id="npt-quote-title">Nueva cotización</h2><p>Receta o solicitud de mezcla · {{ $unit->name }}</p></div>
                    <button class="icon-button" type="button" data-icu-close aria-label="Cerrar">×</button>
                </div>
                <div class="dialog-body">
                    @include('pediatric-icu.partials.quote-form', $quoteModal)
                </div>
            </dialog>
            <script>
                document.getElementById('npt-quote-dialog')?.addEventListener('close', event => {
                    history.replaceState(null, '', event.target.dataset.quotesUrl);
                });
            </script>
        @endisset
    @endsection
@endif
