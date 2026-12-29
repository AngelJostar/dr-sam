@extends('pediatric-icu.board')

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
                'url' => route('pediatric-icu.quotes', $base + ['status' => $key] + $filters),
                'active' => $activeTab === $key,
            ];
        }
        $panelTitle = 'Cotizaciones';
        $rows = $quotes;
        $columns = ['Folio', 'Paciente', 'Registro', 'Estado', 'Importe', 'Acción'];
        $emptyIcon = 'admin-subscription';
        $emptyMessage = array_filter($filters) ? 'No hay cotizaciones con estos filtros.' : 'Todavía no hay cotizaciones en este hospital.';
    @endphp

    @section('board-actions')
        @if($canWrite)
            <a class="primary" href="{{ route('pediatric-icu.create', $base + ['mode' => 'quote']) }}"><span class="icu-plus">+</span> Nueva cotización</a>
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
        @foreach($quotes as $quote)
            <tr>
                <td class="name">{{ $quote->folio }}</td>
                <td class="name">{{ $quote->patient?->full_name ?? 'Sin registro' }}</td>
                <td>{{ $quote->created_at->format('d/m/Y H:i') }}</td>
                <td>
                    <span @class(['icu-order-badge', 'is-pending' => $quote->status === 'pending',
                        'is-approved' => $quote->status === 'approved', 'is-rejected' => $quote->status === 'rejected',
                        'is-progress' => $quote->status === 'converted'])>{{ $states[$quote->status] }}</span>
                </td>
                <td>{{ $quote->amountLabel() }}</td>
                <td data-drsam-table-filter-value="{{ $quote->folio }}">
                    <a class="icu-order-view" href="{{ route('pediatric-icu.quotes.show', $base + ['quote' => $quote]) }}"
                       aria-label="Ver cotización {{ $quote->folio }}">Ver detalle</a>
                </td>
            </tr>
        @endforeach
    @endsection
@endif
