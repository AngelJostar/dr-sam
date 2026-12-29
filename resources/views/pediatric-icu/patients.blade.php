@extends('pediatric-icu.board')

@if($unit)
    @php
        $base = ['unit' => $unit->id];
        $title = 'Pacientes';
        $subtitle = 'Pacientes activos menores de 18 años de '.$unit->name;
        $tabLabel = 'Directorio pediátrico';
        $tabs = ['all' => 'Todos', 'linked' => 'Con ID Klini', 'unlinked' => 'Sin ID Klini'];
        $activeTab = $filters['link'];
        $tabParam = 'link';
        $tabFilters = $filters;
        $stats = [];
        foreach (['all' => 'paciente', 'linked' => 'user-check', 'unlinked' => 'user-minus'] as $key => $icon) {
            $stats[] = [
                'label' => $key === 'all' ? 'Pacientes activos' : $tabs[$key], 'value' => $counts[$key], 'icon' => $icon,
                'url' => route('pediatric-icu.patients', $base + ['link' => $key] + $filters),
                'active' => $key !== 'all' && $key === $activeTab,
            ];
        }
        $panelTitle = 'Directorio pediátrico';
        $rows = $patients;
        $columns = ['Paciente', 'Registro', 'Nacimiento', 'Solicitudes', 'Usuario Klini'];
        $emptyIcon = 'paciente';
        $emptyMessage = 'No hay pacientes para esta selección.';
    @endphp

    @section('board-actions')
        @if($canWrite)
            <button class="primary" data-icu-open="new-patient"><span class="icu-plus">+</span> Nuevo paciente</button>
        @endif
    @endsection

    @section('board-filters')
        <form class="icu-filters icu-directory-filters" method="get" action="{{ route('pediatric-icu.patients') }}">
            <input type="hidden" name="unit" value="{{ $unit->id }}">
            <input type="hidden" name="link" value="{{ $activeTab }}">
            <label class="icu-field icu-search">Buscar paciente
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nombre, registro o ID Klini">
            </label>
            <button class="soft">Filtrar</button>
            <a class="ghost" href="{{ route('pediatric-icu.patients', $base) }}">Limpiar</a>
        </form>
    @endsection

    @section('board-rows')
        @foreach($patients as $patient)
            <tr>
                <td class="name">{{ $patient->full_name }}</td>
                <td>{{ data_get($patient->metadata, 'registration') ?: $patient->platform_number }}</td>
                <td>{{ $patient->birth_date->format('d/m/Y') }}</td>
                <td data-drsam-table-filter-value="{{ data_get($patient->metadata, 'registration') ?: $patient->platform_number }}">
                    <div class="cluster">
                        <a class="icu-order-view" href="{{ route('pediatric-icu.dashboard', $base + ['patient' => $patient->id]) }}">Historial</a>
                        @if($canWrite)<a class="mini" href="{{ route('pediatric-icu.create', $base + ['patient' => $patient->id]) }}">+ Solicitar nutrición</a>@endif
                        @if($canWrite && $unit->nptLinkId())<a class="mini" href="{{ route('pediatric-icu.quotes.create', $base + ['patient' => $patient->id]) }}">+ Cotizar NPT</a>@endif
                    </div>
                </td>
                <td>{{ $patient->user?->klini_member_id ?: '—' }}</td>
            </tr>
        @endforeach
    @endsection

    @section('after-board')
        @if($canWrite)@include('pediatric-icu.patient-form')@endif
    @endsection
@endif
