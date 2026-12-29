@php
    $percentage = fn (int $count) => round($count * 100 / max(1, $operationTotal), 1).' %';
    $indicators = [
        ['mint', 'clipboard', 'Solicitudes hoy', $operationToday, $operationTotal === 1 ? '1 registrada' : $operationTotal.' registradas'],
        ['blue', 'refresh', 'En proceso', $operationInProcess, $percentage($operationInProcess)],
        ['green', 'check', 'Completadas', $operationCompleted, $percentage($operationCompleted)],
        ['amber', 'clock', 'Pendientes', $operationPending, $percentage($operationPending)],
        ['purple', 'timer', 'Tiempo promedio', $averageMinutes === null ? '—' : $averageTimeLabel, null],
    ];
    $filters = [
        ['hospital', 'Hospital', 'Todos', [$unit->name]],
        ['type', 'Tipo de solicitud', 'Todos', $operationTypeOptions],
        ['priority', 'Prioridad', 'Todas', $operationPriorityOptions],
        ['status', 'Estado', 'Todos', $operationStatusOptions],
    ];
@endphp

<section class="ce-view ce-home" data-unit-service-operation data-unit-consultation-view="home"
         data-operation-url="{{ $operationHref }}" hidden>
    <div class="ce-toolbar">
        <h2>Operación en tiempo real</h2>
        <div class="ce-home-updated">
            <span>Actualizado el {{ now()->locale('es')->isoFormat('D MMM YYYY · HH:mm') }}</span>
            <a class="ce-link" href="{{ $operationHref }}">
                Abrir módulo operativo @include('unit.consultation.icon', ['icon' => 'external'])
            </a>
        </div>
    </div>

    @include('unit.consultation.metrics', ['metrics' => $indicators, 'metricsLabel' => 'Resumen operativo de '.$serviceName])

    <div class="ce-home-tools" data-unit-operation-filters>
        <label class="ce-search">
            @include('unit.consultation.icon', ['icon' => 'search'])
            <input type="search" data-unit-operation-filter="search"
                   placeholder="Buscar por folio, paciente o responsable" aria-label="Buscar por folio, paciente o responsable">
        </label>
        <label class="ce-pill ce-home-date">
            @include('unit.consultation.icon', ['icon' => 'calendar'])
            <span data-unit-operation-date>Fecha</span>
            @include('unit.consultation.icon', ['icon' => 'down'])
            <input type="date" data-unit-operation-filter="date" aria-label="Fecha de la solicitud">
        </label>
        <button type="button" class="ce-pill" data-unit-operation-toggle-filters
                aria-controls="ce-home-filters-{{ $contract->id }}" aria-expanded="false">
            @include('unit.consultation.icon', ['icon' => 'filters'])
            Filtros <span data-unit-operation-filter-count hidden></span>
        </button>
        <button type="button" class="ce-link" data-unit-operation-clear hidden>Limpiar filtros</button>
        <div id="ce-home-filters-{{ $contract->id }}" class="ce-home-filters" hidden>
            @foreach ($filters as [$key, $label, $all, $options])
                <label>{{ $label }}
                    <select data-unit-operation-filter="{{ $key }}">
                        <option value="">{{ $all }}</option>
                        @foreach ($options as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
    </div>

    <span class="sr-only" role="status">
        Mostrando <span data-unit-operation-visible-count>{{ $operationTotal }}</span> de {{ $operationTotal }} solicitudes
    </span>
    <table class="ce-home-list" data-drsam-table-filter-skip aria-label="Solicitudes de consulta externa">
        <thead>
            <tr>
                <th scope="col">Solicitud</th>
                <th scope="col">Paciente</th>
                <th scope="col">Responsable</th>
                <th scope="col">Prioridad</th>
                <th scope="col">Estado</th>
                <th scope="col">Actualización</th>
                <th scope="col" aria-label="Acciones"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($consultationAppointments as $appointment)
                @php
                    $folioYear = ($appointment->starts_at ?? $appointment->created_at ?? now())->format('Y');
                    $folio = data_get($appointment->metadata, 'folio') ?: 'CE-'.$folioYear.'-'.str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT);
                    $appointmentType = $consultationRequestType($appointment);
                    [$priority, $priorityClass] = $consultationPriority($appointment);
                    [$status, $statusClass] = $consultationStatus($appointment->status);
                    $statusTone = match ($statusClass) {
                        'attention', 'validation' => 'blue',
                        'pending' => 'amber',
                        'cancelled' => 'red',
                        default => 'mint',
                    };
                    $patient = $appointment->patient?->full_name;
                    $doctor = $appointment->doctor?->full_name;
                    $appointmentRoute = route('outpatient.dashboard', ['unit' => $unit->id, 'search' => $patient ?? $folio]);
                @endphp
                <tr data-unit-operation-row
                    data-date="{{ $appointment->starts_at?->toDateString() }}"
                    data-hospital="{{ $appointment->medicalUnit?->name ?? $unit->name }}"
                    data-type="{{ $appointmentType }}"
                    data-priority="{{ $priority }}"
                    data-status="{{ $status }}"
                    data-search="{{ implode(' ', [$folio, $patient, $appointment->patient?->curp, $doctor, $appointmentType]) }}">
                    <td>
                        <a href="{{ $appointmentRoute }}" class="ce-home-folio" title="Abrir en el módulo operativo">{{ $folio }}</a>
                        <small>{{ $appointment->starts_at?->locale('es')->isoFormat('D MMM YYYY · HH:mm') ?? 'Sin fecha' }}</small>
                    </td>
                    <td><strong>{{ $patient ?? 'Paciente pendiente' }}</strong><small>{{ $appointmentType }}</small></td>
                    <td data-label="Responsable">{{ $doctor ?? 'Sin responsable' }}</td>
                    <td><span class="ce-badge" data-tone="{{ ['high' => 'red', 'medium' => 'amber', 'low' => 'blue'][$priorityClass] }}">{{ $priority }}</span></td>
                    <td>
                        <button type="button" class="ce-badge" data-tone="{{ $statusTone }}"
                                title="Filtrar por este estado" data-unit-status-filter="{{ $status }}">{{ $status }}</button>
                    </td>
                    <td data-label="Actualización">{{ $appointment->updated_at?->locale('es')->isoFormat('D MMM · HH:mm') ?? '—' }}</td>
                    <td>
                        <a class="ce-link" href="{{ $appointmentRoute }}" aria-label="Ver solicitud {{ $folio }}"
                           @if ($appointment->starts_at) data-unit-operation-appointment="{{ $appointment->id }}" @endif>
                            Ver @include('unit.consultation.icon', ['icon' => 'right'])
                        </a>
                    </td>
                </tr>
            @empty
                <tr data-unit-operation-empty><td colspan="7">Sin consultas externas registradas.</td></tr>
            @endforelse
            @if ($consultationAppointments->isNotEmpty())
                <tr data-unit-operation-no-results hidden><td colspan="7">No hay solicitudes que coincidan con los filtros.</td></tr>
            @endif
        </tbody>
    </table>
</section>
