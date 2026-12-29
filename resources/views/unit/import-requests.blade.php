@php
    $prefix = 'imports-'.$contract->id;
    $rows = $serviceProviderRequests->map(fn ($item) => \App\Support\UnitImportRequest::row($item));
    $totals = $rows->countBy('group');
    $tabs = [
        'all' => ['Todas', 'package'],
        'pending' => ['Pendientes', 'clock'],
        'processing' => ['En proceso', 'refresh'],
        'completed' => ['Completadas', 'check'],
        'history' => ['Historial', 'clipboard'],
    ];
    $columns = [
        'folio' => 'Solicitud', 'patient' => 'Paciente', 'hospital' => 'Hospital', 'date' => 'Fecha y hora',
        'priority' => 'Prioridad', 'responsible' => 'Responsable', 'status' => 'Estado',
    ];
    $filters = [
        'priority' => ['Prioridad', 'Todas', $rows->sortByDesc('rank')->pluck('priority')->unique()],
        'responsible' => ['Responsable', 'Todos', $rows->pluck('responsible')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)],
    ];
@endphp

<section class="ce-view unit-imports" data-import-requests>
    <div class="imports-bar" data-unit-service-controls>
        <div role="tablist" aria-label="Estado de las solicitudes">
            @foreach ($tabs as $key => [$label, $icon])
                <button type="button" role="tab" class="ce-pill" id="{{ $prefix }}-{{ $key }}" data-import-tab="{{ $key }}"
                    aria-controls="{{ $prefix }}-list" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}">
                    @include('unit.consultation.icon', ['icon' => $icon])
                    {{ $label }}
                    <span data-import-count>{{ $loop->first ? $rows->count() : $totals->get($key, 0) }}</span>
                </button>
            @endforeach
        </div>
        <a class="ce-pill imports-action" href="{{ $operationHref }}">
            @include('unit.consultation.icon', ['icon' => 'clipboard'])
            {{ $serviceActionLabel }}
        </a>
    </div>

    <div id="{{ $prefix }}-list" role="tabpanel" aria-labelledby="{{ $prefix }}-all" data-unit-service-content>
        <div class="ce-toolbar">
            <h2 aria-live="polite" aria-atomic="true">Solicitudes <span data-import-total>{{ $rows->count() }}</span></h2>
        </div>
        <form class="ce-rx-filters" data-import-filters role="search" aria-label="Filtrar solicitudes" novalidate>
            <label>Buscar
                <span class="ce-rx-control">
                    @include('unit.consultation.icon', ['icon' => 'search'])
                    <input type="search" name="search" placeholder="Folio o paciente" aria-label="Buscar por folio o paciente">
                </span>
            </label>
            @foreach ($filters as $field => [$label, $all, $choices])
                <label>{{ $label }}
                    <span class="ce-rx-control">
                        <select name="{{ $field }}">
                            <option value="">{{ $all }}</option>
                            @foreach ($choices as $choice)
                                <option value="{{ $choice }}">{{ $choice }}</option>
                            @endforeach
                        </select>
                        @include('unit.consultation.icon', ['icon' => 'down'])
                    </span>
                </label>
            @endforeach
            @foreach (['from' => 'Desde', 'to' => 'Hasta'] as $field => $label)
                <label>{{ $label }}
                    <span class="ce-rx-control">
                        @include('unit.consultation.icon', ['icon' => 'calendar'])
                        <input type="date" name="{{ $field }}" aria-describedby="{{ $prefix }}-error">
                    </span>
                </label>
            @endforeach
            <button type="reset" class="ce-pill">
                @include('unit.consultation.icon', ['icon' => 'refresh'])
                Limpiar
            </button>
        </form>
        <p id="{{ $prefix }}-error" data-import-error role="alert" hidden>La fecha de inicio debe ser anterior o igual a la fecha final.</p>

        <table data-import-table data-drsam-table-filter-empty aria-label="Solicitudes de importación">
            <thead>
                <tr>
                    @foreach ($columns as $key => $label)
                        <th scope="col" data-drsam-table-filter-label="{{ $label }}" @if ($key === 'date') aria-sort="descending" @endif>
                            <button type="button" data-import-sort="{{ $key }}" title="Ordenar por {{ mb_strtolower($label) }}">
                                {{ $label }}
                                <svg viewBox="0 0 12 16" width="12" height="16" aria-hidden="true">
                                    <path d="M2 6l4-4 4 4"/><path d="M2 10l4 4 4-4"/>
                                </svg>
                            </button>
                        </th>
                    @endforeach
                    <th scope="col" data-drsam-table-filter-skip-column>Detalle</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @php
                        $hospital = $row['hospital'] ?: $unit->name;
                        $date = $row['date']?->locale('es')->isoFormat('D MMM YYYY');
                        $detailFields = [
                            ['user', 'Paciente', $row['patient']],
                            ['hospital', 'Hospital', $hospital],
                            ['calendar', 'Fecha y hora', $date ? $date.' · '.$row['date']->format('H:i') : 'Sin fecha'],
                            ['clock', 'Fecha requerida', $row['required']?->locale('es')->isoFormat('D MMM YYYY · HH:mm')],
                            ['users', 'Responsable', $row['responsible']],
                        ];
                    @endphp
                    <tr data-import-row data-group="{{ $row['group'] }}" data-priority="{{ $row['priority'] }}" data-date="{{ $row['date']?->format('Y-m-d') }}">
                        <td data-label="Solicitud" data-drsam-table-filter-value="{{ $row['folio'] }}">
                            <div class="imports-id">
                                <span class="ce-symbol">@include('unit.consultation.icon', ['icon' => 'package'])</span>
                                <div><strong>{{ $row['folio'] }}</strong><span>Importación</span></div>
                            </div>
                        </td>
                        <td data-label="Paciente"><strong>{{ $row['patient'] }}</strong></td>
                        <td data-label="Hospital">{{ $hospital }}</td>
                        <td data-label="Fecha y hora" data-value="{{ $row['date']?->format('Y-m-d H:i:s') }}">
                            {{ $date ?? 'Sin fecha' }} <span class="imports-time">{{ $row['date']?->format('H:i') }}</span>
                        </td>
                        <td data-label="Prioridad" data-value="{{ $row['rank'] }}">
                            <span class="ce-badge" data-tone="{{ $row['priorityTone'] }}">{{ $row['priority'] }}</span>
                        </td>
                        <td data-label="Responsable">{{ $row['responsible'] }}</td>
                        <td data-label="Estado"><span class="ce-badge" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></td>
                        <td>
                            <button type="button" class="ce-link" data-import-open aria-haspopup="dialog" aria-controls="{{ $prefix }}-detail" aria-label="Ver solicitud {{ $row['folio'] }}">
                                Ver @include('unit.consultation.icon', ['icon' => 'right'])
                            </button>
                            <template>
                                <div class="imports-id">
                                    <span class="ce-symbol">@include('unit.consultation.icon', ['icon' => 'package'])</span>
                                    <div>
                                        <span>Solicitud de importación</span>
                                        <h2 id="{{ $prefix }}-title">{{ $row['folio'] }}</h2>
                                    </div>
                                </div>
                                <div class="imports-tags">
                                    <span class="ce-badge" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
                                    <span class="ce-badge" data-tone="{{ $row['priorityTone'] }}">{{ $row['priority'] }}</span>
                                </div>
                                <dl>
                                    @foreach ($detailFields as [$icon, $label, $value])
                                        @if (filled($value))
                                            <div>
                                                <dt>@include('unit.consultation.icon', ['icon' => $icon]) {{ $label }}</dt>
                                                <dd>{{ $value }}</dd>
                                            </div>
                                        @endif
                                    @endforeach
                                </dl>
                                <h3>@include('unit.consultation.icon', ['icon' => 'pill']) Medicamentos</h3>
                                <ul>
                                    @forelse ($row['medications'] as $medicine)
                                        <li>{{ $medicine }}</li>
                                    @empty
                                        <li>Sin medicamentos registrados.</li>
                                    @endforelse
                                </ul>
                                @if ($row['operation'])
                                    <a class="ce-pill imports-action" href="{{ route('operational.dashboard', $row['operation'] + ['area' => $operationArea, 'unit' => $unit->id, 'service' => $contract->service_id]) }}">
                                        Ver en operación @include('unit.consultation.icon', ['icon' => 'external'])
                                    </a>
                                @endif
                            </template>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p data-import-empty role="status" @if ($rows->isNotEmpty()) hidden @endif>
            {{ $rows->isEmpty() ? 'Aún no hay solicitudes de importación.' : 'No hay solicitudes que coincidan con los filtros.' }}
        </p>
    </div>
    <dialog id="{{ $prefix }}-detail" data-import-detail aria-labelledby="{{ $prefix }}-title">
        <button type="button" class="imports-close" aria-label="Cerrar detalle" autofocus>
            @include('unit.consultation.icon', ['icon' => 'close'])
        </button>
        <div data-import-body></div>
    </dialog>
</section>
