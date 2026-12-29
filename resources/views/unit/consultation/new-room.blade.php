@push('styles')
    <link rel="stylesheet" href="{{ asset('css/unit-new-room.css') }}?v={{ filemtime(public_path('css/unit-new-room.css')) }}">
@endpush
@push('scripts')
    <script src="{{ asset('js/unit-new-room.js') }}?v={{ filemtime(public_path('js/unit-new-room.js')) }}" defer></script>
@endpush

@php
    $days = ['monday' => 'Lunes', 'tuesday' => 'Martes', 'wednesday' => 'Miércoles', 'thursday' => 'Jueves',
        'friday' => 'Viernes', 'saturday' => 'Sábado', 'sunday' => 'Domingo'];
    $roomInput = fn ($key, $default = null) => $roomFormErrors ? old($key, $default) : $default;
@endphp

<dialog id="unit-new-room" aria-labelledby="new-room-title" @if ($openNewRoom) data-open-on-load @endif>
    <form method="post" action="{{ route('unit.procedure-areas.store') }}">
        @csrf
        <input type="hidden" name="unit" value="{{ $unit->id }}">
        <input type="hidden" name="type" value="consulting">
        <input type="hidden" name="_consulting_room_form" value="{{ $section === 'services' ? 'consultation' : 'catalog' }}">
        <header>
            <span class="room-symbol">@include('unit.consultation.icon', ['icon' => 'door'])</span>
            <h2 id="new-room-title">Nuevo consultorio</h2>
            <button type="button" data-close-room aria-label="Cerrar formulario">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>

        <div class="room-body">
            @if ($roomFormErrors)
                <p role="alert">{{ $errors->first() }}</p>
            @endif
            <div class="room-fields">
                <label>Número de consultorio
                    <input name="unit_number" value="{{ $roomInput('unit_number') }}" placeholder="Ej. C-02" maxlength="80" autocomplete="off" required autofocus>
                </label>
                <label>Capacidad simultánea
                    <input type="number" name="capacity" value="{{ $roomInput('capacity') }}" placeholder="Número de pacientes" min="1" max="999" inputmode="numeric" required>
                </label>
                <label>Ubicación
                    <input name="location" value="{{ $roomInput('location') }}" placeholder="Ej. Torre A" maxlength="180" autocomplete="off" required>
                </label>
                <label>Piso
                    <input name="floor" value="{{ $roomInput('floor') }}" placeholder="Ej. Planta baja" maxlength="40" autocomplete="off" required>
                </label>
                <label class="room-owner">Responsable (opcional)
                    <select name="responsible">
                        <option value="">Sin asignar</option>
                        @foreach ($unit->operationalProfiles as $profile)
                            @if ($profile->user?->name)
                                <option @selected($roomInput('responsible') === $profile->user->name)>{{ $profile->user->name }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
            </div>

            <section aria-labelledby="room-hours-title">
                <div class="room-hours-head">
                    <h3 id="room-hours-title">Horario de atención</h3>
                    <label class="room-mode">
                        <input type="checkbox" name="daily_hours" value="1" @checked($roomInput('daily_hours'))>
                        <span aria-hidden="true"></span>Por día
                    </label>
                </div>
                <div class="room-days" role="group" aria-label="Días de atención">
                    @foreach ($days as $key => $day)
                        <label>
                            <input type="checkbox" data-day="{{ $key }}" name="schedule[{{ $key }}][enabled]" value="1"
                                   aria-label="{{ $day }}" @checked($roomInput("schedule.$key.enabled", !$roomFormErrors && $loop->iteration <= 5))>
                            <span>{{ mb_substr($day, 0, 3) }}</span>
                        </label>
                    @endforeach
                </div>
                <p data-no-day role="alert" hidden>Selecciona al menos un día de atención.</p>
                <div class="room-fields" data-common-hours>
                    <label>Hora de inicio<input type="time" name="opening" value="{{ $roomInput('opening', '08:00') }}" required></label>
                    <label>Hora de fin<input type="time" name="closing" value="{{ $roomInput('closing', '16:00') }}" required></label>
                </div>
                <div data-daily-hours hidden>
                    @foreach ($days as $key => $day)
                        <div data-hours="{{ $key }}">
                            <span>{{ $day }}</span>
                            <input type="time" aria-label="{{ $day }}, hora de inicio" name="schedule[{{ $key }}][start]"
                                   value="{{ $roomInput("schedule.$key.start", '08:00') }}" required disabled>
                            <span aria-hidden="true">–</span>
                            <input type="time" aria-label="{{ $day }}, hora de fin" name="schedule[{{ $key }}][end]"
                                   value="{{ $roomInput("schedule.$key.end", '16:00') }}" required disabled>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <footer>
            <button type="button" data-close-room>Cancelar</button>
            <button type="submit">Guardar consultorio</button>
        </footer>
    </form>
</dialog>
