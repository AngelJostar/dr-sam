@php
    $rxCatalogUrl = route('outpatient.dashboard', ['unit' => $unit->id, 'section' => 'prescriptions']);
    $rxStatus = fn ($status) => match ($status) {
        'active' => ['Activa', 'mint'],
        'filled', 'dispensed' => ['Surtida', 'blue'],
        'inactive' => ['Inactiva', 'gray'],
        'expired' => ['Vencida', 'gray'],
        'cancelled', 'canceled' => ['Cancelada', 'red'],
        'pending' => ['Pendiente', 'amber'],
        default => [$statusText($status), 'gray'],
    };
    $rxDoctors = $consultationPrescriptions->mapWithKeys(fn ($rx) => [
        $rx->doctor_id ?? 0 => $rx->doctor?->full_name ?: 'Sin médico',
    ])->sort(SORT_NATURAL | SORT_FLAG_CASE);
    $rxMedications = $consultationPrescriptions->pluck('items')->flatten(1)->pluck('medication_name')
        ->map(fn ($name) => trim($name))->filter()->unique(fn ($name) => mb_strtolower($name))->sort(SORT_NATURAL | SORT_FLAG_CASE);
    $rxStates = $consultationPrescriptions->pluck('status')->map(fn ($status) => $rxStatus($status)[0])->unique()->sort();
@endphp
<section class="ce-view ce-prescriptions" data-unit-consultation-view="prescriptions" data-rx-directory hidden>
    <header class="ce-toolbar">
        <h2>Recetas <span data-rx-count aria-live="polite">{{ $consultationPrescriptions->count() }}</span></h2>
        <a class="ce-link" href="{{ $rxCatalogUrl }}">
            Abrir módulo de recetas @include('unit.consultation.icon', ['icon' => 'external'])
        </a>
    </header>

    <form class="ce-rx-filters" data-rx-filters role="search" aria-label="Filtrar recetas" autocomplete="off">
        <label>Buscar
            <span class="ce-rx-control">
                @include('unit.consultation.icon', ['icon' => 'search'])
                <input type="search" name="search" placeholder="Folio o paciente" aria-label="Buscar receta por folio o paciente">
            </span>
        </label>
        @foreach (['doctor' => ['Médico', $rxDoctors], 'medication' => ['Medicamento', $rxMedications], 'status' => ['Estado', $rxStates]] as $field => [$label, $choices])
            <label>{{ $label }}
                <span class="ce-rx-control">
                    <select name="{{ $field }}">
                        <option value="">Todos</option>
                        @foreach ($choices as $value => $choice)
                            <option value="{{ $field === 'doctor' ? $value : $choice }}">{{ $choice }}</option>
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
                    <input type="date" name="{{ $field }}">
                </span>
            </label>
        @endforeach
        <button class="ce-pill" type="reset">
            @include('unit.consultation.icon', ['icon' => 'refresh']) Limpiar
        </button>
    </form>

    <table class="ce-rx-list" aria-label="Recetas de consulta externa" data-drsam-table-filter-empty>
        <thead>
            <tr>
                <th scope="col">Folio</th>
                <th scope="col">Fecha y hora</th>
                <th scope="col">Paciente</th>
                <th scope="col">Médico</th>
                <th scope="col">Medicamentos</th>
                <th scope="col">Estado</th>
                <th scope="col" data-drsam-table-filter-skip-column>Detalle</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($consultationPrescriptions as $rx)
                @php
                    $folio = $rx->code ?: 'REC-'.str_pad((string) $rx->id, 5, '0', STR_PAD_LEFT);
                    $patientName = $rx->patient?->full_name ?: 'Sin paciente';
                    [$state, $tone] = $rxStatus($rx->status);
                    $medications = $rx->items->map(fn ($item) => [
                        'name' => trim($item->medication_name),
                        'label' => collect([$item->medication_name, data_get($item->metadata, 'presentation') ?: $item->medication?->presentation])
                            ->filter()->join(' · '),
                    ]);
                @endphp
                <tr data-rx-row data-search="{{ $folio }} {{ $patientName }}" data-date="{{ $rx->issued_at?->toDateString() }}"
                    data-doctor="{{ $rx->doctor_id ?? 0 }}" data-status="{{ $state }}">
                    <th scope="row">
                        <span class="ce-rx-folio">
                            <span class="ce-symbol">@include('unit.consultation.icon', ['icon' => 'rx'])</span>
                            {{ $folio }}
                        </span>
                    </th>
                    <td>
                        @if ($rx->issued_at)
                            <time datetime="{{ $rx->issued_at->toIso8601String() }}">
                                {{ $rx->issued_at->copy()->locale('es')->isoFormat('D MMM YYYY') }}
                                <span>{{ $rx->issued_at->format('H:i') }}</span>
                            </time>
                        @else
                            Sin fecha
                        @endif
                    </td>
                    <td data-label="Paciente"><strong>{{ $patientName }}</strong></td>
                    <td data-label="Médico">{{ $rxDoctors[$rx->doctor_id ?? 0] }}</td>
                    <td data-label="Medicamentos" data-drsam-table-filter-multiple>
                        @if ($medications->count() > 1)
                            <details>
                                <summary>
                                    {{ $medications->first()['name'] }}
                                    <span class="ce-rx-extra">+{{ $medications->count() - 1 }}</span>
                                </summary>
                                <ul>
                                    @foreach ($medications as $drug)
                                        <li data-drsam-table-filter-item="{{ $drug['name'] }}">{{ $drug['label'] }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        @elseif ($medications->isNotEmpty())
                            <span data-drsam-table-filter-item="{{ $medications->first()['name'] }}" title="{{ $medications->first()['label'] }}">{{ $medications->first()['name'] }}</span>
                        @else
                            Sin medicamentos
                        @endif
                    </td>
                    <td><span class="ce-badge" data-tone="{{ $tone }}">{{ $state }}</span></td>
                    <td>
                        <a class="ce-link" href="{{ $rxCatalogUrl }}&amp;view={{ $rx->id }}#receta" aria-label="Ver receta {{ $folio }}">
                            Ver receta @include('unit.consultation.icon', ['icon' => 'right'])
                        </a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="ce-empty" role="status" data-rx-empty @if ($consultationPrescriptions->isNotEmpty()) hidden @endif>Sin recetas emitidas en esta unidad.</p>
</section>
