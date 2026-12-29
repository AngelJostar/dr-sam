@php
    $today = now();
    $newRoomUrl = route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'create' => 'consulting']);
    $roomCatalogUrl = route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'catalog' => 'consulting']);
@endphp
<div class="ce-view ce-rooms" data-unit-consultation-view="rooms" data-unit-consultation-rooms
     data-default-date="{{ $today->toDateString() }}" hidden>
    @if ($registeredConsultationRooms->isEmpty())
        <section class="ce-room-empty" data-unit-room-empty>
            <span class="ce-symbol">@include('unit.consultation.icon', ['icon' => 'door'])</span>
            <h3>Sin consultorios registrados</h3>
            <p>Agrega el primer consultorio para comenzar a organizar la agenda de Consulta externa.</p>
            <a class="ce-pill ce-room-new" href="{{ $newRoomUrl }}" data-room-create aria-haspopup="dialog" aria-controls="unit-new-room">
                @include('unit.consultation.icon', ['icon' => 'plus']) Nuevo consultorio
            </a>
        </section>
    @else
        @php
            $todayCounts = $consultationCalendarAppointments
                ->where('date', $today->toDateString())->where('status', '!=', 'cancelled')->countBy('room_id');
        @endphp
        <header class="ce-toolbar ce-room-toolbar">
            <h2>Consultorios <span data-room-count-visible aria-live="polite">{{ $registeredConsultationRooms->count() }}</span></h2>
            <div class="ce-tools">
                <label class="ce-search">
                    @include('unit.consultation.icon', ['icon' => 'search'])
                    <input type="search" data-room-search placeholder="Buscar consultorio o médico" aria-label="Buscar consultorio o médico">
                </label>
                <button type="button" class="ce-pill" data-room-options aria-controls="ce-room-options" aria-expanded="false">
                    @include('unit.consultation.icon', ['icon' => 'filters']) Filtros <span data-room-filter-count hidden></span>
                </button>
                <a href="{{ $newRoomUrl }}" class="ce-pill ce-room-new" data-room-create aria-haspopup="dialog" aria-controls="unit-new-room">
                    @include('unit.consultation.icon', ['icon' => 'plus']) Nuevo consultorio
                </a>
            </div>
        </header>
        <div class="ce-room-filters" id="ce-room-options" hidden>
            <label>Especialidad
                <select data-room-filter-specialty>
                    <option value="">Todas</option>
                    @foreach ($registeredConsultationRooms->pluck('specialty')->unique()->sort() as $specialty)
                        <option>{{ $specialty }}</option>
                    @endforeach
                </select>
            </label>
            <label>Estado
                <select data-room-filter-status>
                    <option value="">Todos</option>
                    <option value="active">Activo</option>
                    <option value="inactive">Inactivo</option>
                </select>
            </label>
            <button type="button" class="ce-link" data-room-clear>Limpiar filtros</button>
        </div>
        <div class="ce-room-browser">
            <div class="ce-room-overview">
                <div class="ce-room-grid" data-unit-room-list>
                    @foreach ($registeredConsultationRooms as $room)
                        @php
                            $specialtyKey = str($room['specialty'])->lower()->ascii();
                            $symbol = match (true) {
                                $specialtyKey->contains('cardio') => 'heart',
                                $specialtyKey->contains('pediatr') => 'baby',
                                $specialtyKey->contains('oftalmo') => 'eye',
                                $specialtyKey->contains(['traumato', 'ortoped']) => 'bone',
                                $specialtyKey->contains('consulta externa') => 'door',
                                default => 'stethoscope',
                            };
                            $floor = trim($room['floor']);
                            $floor = $floor === 'Sin piso' ? $room['location'] : (preg_match('/^piso\b/i', $floor) ? $floor : 'Piso '.$floor);
                            $hours = collect($room['schedules'])->where('day', $today->dayOfWeek)->sortBy('start')
                                ->map(fn ($shift) => $shift['start'].' – '.$shift['end'])->join(' · ');
                            $count = $todayCounts->get($room['id'], 0);
                        @endphp
                        <button type="button" class="ce-room-card" data-room-card="{{ $room['id'] }}"
                                aria-haspopup="dialog" aria-controls="ce-room-detail" aria-expanded="false">
                            <span class="ce-room-symbol" data-symbol="{{ $symbol }}">@include('unit.consultation.icon', ['icon' => $symbol])</span>
                            <span class="ce-room-card-title">
                                <strong>{{ preg_match('/^consultorio\b/i', $room['number']) ? $room['number'] : 'Consultorio '.$room['number'] }}</strong>
                                <span class="ce-badge" data-tone="{{ $room['schedulable'] ? 'mint' : 'gray' }}">{{ $room['status_label'] }}</span>
                            </span>
                            <span class="ce-room-place">@include('unit.consultation.icon', ['icon' => 'pin']) {{ $floor }}</span>
                            <strong class="ce-room-specialty">{{ $room['specialty'] }}</strong>
                            <span class="ce-room-doctor">{{ $room['doctor_name'] }}</span>
                            <span class="ce-room-hours">
                                @include('unit.consultation.icon', ['icon' => 'clock'])
                                {{ $hours ?: ($room['has_schedule'] ? 'Sin atención hoy' : '08:00 – 16:00') }}
                            </span>
                            <span class="ce-room-card-bottom">
                                @include('unit.consultation.icon', ['icon' => 'calendar'])
                                {{ $count }} {{ $count === 1 ? 'cita' : 'citas' }} hoy
                                <strong>Ver detalle @include('unit.consultation.icon', ['icon' => 'right'])</strong>
                            </span>
                        </button>
                    @endforeach
                </div>
                <p class="ce-room-no-results" data-room-no-match hidden>No hay consultorios que coincidan con tu búsqueda.</p>
            </div>
            <dialog id="ce-room-detail" data-unit-room-detail aria-labelledby="ce-room-title" closedby="any">
                <header class="ce-toolbar ce-room-header">
                    <div class="ce-room-info">
                        <span data-room-detail-symbol aria-hidden="true"></span>
                        <div>
                            <div class="ce-room-title">
                                <h2 aria-labelledby="ce-room-title">
                                    <span id="ce-room-title" data-unit-room-field="name">Consultorio</span>
                                    @include('unit.consultation.icon', ['icon' => 'down'])
                                    <select data-unit-room-select aria-label="Seleccionar consultorio">
                                        @foreach ($registeredConsultationRooms as $room)
                                            <option value="{{ $room['id'] }}">{{ $room['name'] }}</option>
                                        @endforeach
                                    </select>
                                </h2>
                                <span class="ce-badge" data-unit-room-status></span>
                            </div>
                            <p>@include('unit.consultation.icon', ['icon' => 'pin'])<span data-unit-room-field="location"></span></p>
                        </div>
                    </div>
                    <div class="ce-room-actions">
                        <div class="unit-consultation-room-more">
                            <button type="button" class="ce-room-icon" data-unit-room-more aria-expanded="false" aria-label="Más acciones del consultorio">
                                @include('unit.consultation.icon', ['icon' => 'more'])
                            </button>
                            <div data-unit-room-more-menu hidden>
                                <button type="button" data-unit-room-show-calendar>
                                    @include('unit.consultation.icon', ['icon' => 'calendar']) Ver en calendario
                                </button>
                                <a href="{{ $roomCatalogUrl }}">
                                    @include('unit.consultation.icon', ['icon' => 'door']) Administrar catálogo
                                </a>
                            </div>
                        </div>
                        <button type="button" class="ce-room-icon" data-room-close aria-label="Cerrar detalle" autofocus>
                            @include('unit.consultation.icon', ['icon' => 'close'])
                        </button>
                    </div>
                </header>

                <dl class="ce-room-facts">
                    <div>
                        <dt>@include('unit.consultation.icon', ['icon' => 'stethoscope']) Especialidad</dt>
                        <dd data-unit-room-metric="specialty"></dd>
                    </div>
                    <div>
                        <dt>@include('unit.consultation.icon', ['icon' => 'doctor']) Médico</dt>
                        <dd><span data-unit-room-metric="doctor"></span><small data-unit-room-metric="license"></small></dd>
                    </div>
                    <div>
                        <dt>@include('unit.consultation.icon', ['icon' => 'clock']) Horario</dt>
                        <dd><span data-unit-room-metric="schedule"></span><small data-unit-room-metric="days"></small></dd>
                    </div>
                    <div>
                        <dt>@include('unit.consultation.icon', ['icon' => 'users']) Capacidad</dt>
                        <dd data-unit-room-metric="capacity"></dd>
                    </div>
                </dl>

                <section class="ce-room-agenda" data-drsam-table-filter-skip>
                    <header class="ce-room-agenda-header">
                        <div class="ce-room-day" aria-live="polite">
                            <h3><span data-unit-room-agenda-heading>Agenda de hoy</span> <span data-unit-room-metric="appointments"></span></h3>
                            <time data-unit-room-agenda-date></time>
                        </div>
                        <div class="ce-room-actions">
                            <button type="button" class="ce-room-icon" data-unit-room-filters aria-label="Filtrar citas por especialidad" title="Filtrar citas por especialidad" aria-expanded="false" aria-controls="ce-room-filters">
                                @include('unit.consultation.icon', ['icon' => 'filters'])
                            </button>
                            <div class="ce-room-dates" role="group" aria-label="Navegación de fecha">
                                <button type="button" data-unit-room-date-previous aria-label="Día anterior">
                                    @include('unit.consultation.icon', ['icon' => 'left'])
                                </button>
                                <button type="button" data-unit-room-date-today>
                                    @include('unit.consultation.icon', ['icon' => 'calendar']) Hoy
                                </button>
                                <button type="button" data-unit-room-date-next aria-label="Día siguiente">
                                    @include('unit.consultation.icon', ['icon' => 'right'])
                                </button>
                            </div>
                        </div>
                    </header>
                    <div class="ce-room-filters" id="ce-room-filters" hidden>
                        <label>Especialidad
                            <select data-unit-room-specialty>
                                <option value="">Todas</option>
                                @foreach ($consultationRoomSpecialties as $roomSpecialty)
                                    <option value="{{ $roomSpecialty }}">{{ $roomSpecialty }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <ul class="ce-room-appointments" data-unit-room-agenda-body aria-label="Citas del consultorio"></ul>
                    <p class="ce-room-no-results" data-unit-room-no-results hidden>
                        @include('unit.consultation.icon', ['icon' => 'calendar'])
                        <span>Sin citas para este día</span>
                    </p>
                    <template data-unit-room-appointment>
                        <li data-unit-room-agenda-row>
                            <time></time>
                            <div class="ce-room-patient">
                                <strong></strong><small></small>
                            </div>
                            <span class="ce-room-reason"></span>
                            <span class="ce-badge"></span>
                            <div class="ce-room-actions">
                                <button type="button" class="ce-link" data-unit-room-appointment-view>
                                    Ver @include('unit.consultation.icon', ['icon' => 'right'])
                                </button>
                                <div class="unit-consultation-room-row-more">
                                    <button type="button" class="ce-room-icon" data-unit-room-appointment-menu aria-expanded="false">
                                        @include('unit.consultation.icon', ['icon' => 'more'])
                                    </button>
                                    <div data-unit-room-row-menu hidden>
                                        <button type="button" data-unit-room-appointment-action="edit">Editar cita</button>
                                        <button type="button" data-unit-room-appointment-action="reschedule">Reprogramar</button>
                                        <button type="button" class="is-danger" data-unit-room-appointment-action="cancel">Cancelar cita</button>
                                    </div>
                                </div>
                            </div>
                        </li>
                    </template>
                </section>
                <div class="ce-room-footer">
                    <a href="{{ $roomCatalogUrl }}" class="ce-link" data-unit-room-edit>
                        @include('unit.consultation.icon', ['icon' => 'edit']) Editar consultorio
                    </a>
                    <button type="button" class="ce-pill ce-room-calendar" data-unit-room-show-calendar>
                        @include('unit.consultation.icon', ['icon' => 'calendar']) Ver agenda completa
                    </button>
                </div>
            </dialog>
        </div>
    @endif
</div>
