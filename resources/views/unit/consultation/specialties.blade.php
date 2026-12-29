@php
    $doctorsBySpecialty = $unit->doctors->countBy('specialty');
    $appointmentsBySpecialty = $consultationAppointments->groupBy('specialty');
@endphp
@foreach ($consultationSpecialties as $specialty)
    @php $visits = $appointmentsBySpecialty->get($specialty, collect()); @endphp
    <details class="ce-card ce-specialty" data-ce-item open>
        <summary class="ce-identity">
            <span class="ce-symbol">@include('unit.consultation.icon', ['icon' => 'stethoscope'])</span>
            <strong class="ce-name">{{ $specialty }}</strong>
            <span class="ce-badge">Activa</span>
            <span class="ce-end">@include('unit.consultation.icon', ['icon' => 'down'])</span>
        </summary>
        @include('unit.consultation.metrics', ['metrics' => [
            ['mint', 'users', 'Médicos adscritos', $doctorsBySpecialty->get($specialty, 0)],
            ['blue', 'calendar', 'Citas registradas', $visits->count()],
            ['green', 'calendar-check', 'Citas de hoy', $visits->filter(fn ($visit) => $visit->starts_at?->isToday())->count()],
        ]])
    </details>
@endforeach
