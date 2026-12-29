<div class="ce-patient-filters" id="ce-patient-filters-{{ $contract->id }}" data-ce-options hidden>
    <label>Estado
        <select data-ce-filter="status">
            <option value="">Todos</option>
            @foreach ($patients->pluck('status')->filter()->unique() as $status)
                <option value="{{ $status }}">{{ $statusText($status) }}</option>
            @endforeach
        </select>
    </label>
    <label>Citas
        <select data-ce-filter="visits">
            <option value="">Todos</option>
            <option value="yes">Con cita</option>
            <option value="no">Sin cita</option>
        </select>
    </label>
    <button type="button" class="ce-link" data-ce-reset>Limpiar filtros</button>
</div>
<table class="ce-patients" aria-label="Pacientes de la unidad" data-drsam-table-filter-skip>
    <thead>
        <tr>
            <th scope="col">Paciente</th>
            <th scope="col">CURP</th>
            <th scope="col">Contacto</th>
            <th scope="col">Última cita</th>
            <th scope="col">Estado</th>
            <th scope="col" aria-label="Abrir ficha"></th>
        </tr>
    </thead>
    <tbody>
        @foreach ($patients as $patient)
            @php
                $lastVisit = $patient->appointments->first()?->starts_at;
                $record = $patient->platform_number ?: $patient->record_number ?: 'Sin número de plataforma';
            @endphp
            <tr data-ce-item data-status="{{ $patient->status }}" data-visits="{{ $lastVisit ? 'yes' : 'no' }}"
                data-record="{{ $patient->record_number }}" @if ($loop->iteration > 5) hidden @endif>
                <td>
                    <div class="ce-person">
                        <span class="ce-avatar" aria-hidden="true">{{ $initials($patient->full_name) }}</span>
                        <div><strong>{{ $patient->full_name }}</strong><small>{{ $record }}</small></div>
                    </div>
                </td>
                <td data-label="CURP">{{ $patient->curp ?: data_get($patient->metadata, 'curp') ?: '—' }}</td>
                <td data-label="Contacto">
                    @if ($patient->phone)
                        <span class="ce-contact">@include('unit.consultation.icon', ['icon' => 'phone']) {{ $patient->phone }}</span>
                    @endif
                    @if ($patient->email)
                        <span class="ce-contact">@include('unit.consultation.icon', ['icon' => 'mail']) {{ $patient->email }}</span>
                    @endif
                    @if (!$patient->email && !$patient->phone) — @endif
                </td>
                <td data-label="Última cita">{{ $shortDate($lastVisit) ?? '—' }}</td>
                <td><span class="ce-badge" data-tone="{{ $statusTone($patient->status) }}">{{ $statusText($patient->status) }}</span></td>
                <td>
                    <a class="ce-patient-link" href="{{ $catalogUrl }}&amp;edit_patient={{ $patient->id }}" aria-label="Abrir ficha de {{ $patient->full_name }}, {{ $record }}">
                        @include('unit.consultation.icon', ['icon' => 'right'])
                    </a>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
<button type="button" class="ce-link ce-more" data-ce-more @if ($patients->count() <= 5) hidden @endif>
    Ver más pacientes @include('unit.consultation.icon', ['icon' => 'down'])
</button>
