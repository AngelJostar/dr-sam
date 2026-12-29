@foreach ($unit->doctors as $doctor)
    <article class="ce-card" data-ce-item>
        <header class="ce-identity">
            <span class="ce-avatar" aria-hidden="true">{{ $initials($doctor->full_name) }}</span>
            <div class="ce-name">
                <h3>{{ $doctor->full_name }}</h3>
                <p>{{ $doctor->user?->email ?: 'Sin correo asociado' }}</p>
            </div>
            <span class="ce-badge" data-tone="{{ $statusTone($doctor->status) }}">{{ $statusText($doctor->status) }}</span>
        </header>
        @include('unit.consultation.metrics', ['metrics' => [
            ['mint', 'id', 'Cédula', $doctor->professional_license ?: 'Sin cédula'],
            ['blue', 'stethoscope', 'Especialidad', $doctor->specialty ?: 'Sin especialidad'],
            ['green', 'layers', 'Subespecialidad', $doctor->subspecialty ?: 'Sin subespecialidad'],
            ['purple', 'hospital', 'Servicio', $doctor->service_name ?: 'Consulta externa'],
        ]])
    </article>
@endforeach
