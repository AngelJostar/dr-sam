@extends('layouts.app', ['title' => 'Unidad médica'])

@section('body_class', 'unit-native-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/unit-workspace.css') }}?v={{ filemtime(public_path('css/unit-workspace.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/unit-catalogs.css') }}?v={{ filemtime(public_path('css/unit-catalogs.css')) }}">
  @if ($section === 'services')
    <link rel="stylesheet" href="{{ asset('css/unit-agenda.css') }}?v={{ filemtime(public_path('css/unit-agenda.css')) }}">
    @foreach (['unit-consultation', 'unit-consultation-rooms', 'unit-consultation-home', 'unit-consultation-prescriptions', 'unit-import-requests'] as $sheet)
      <link rel="stylesheet" href="{{ asset("css/{$sheet}.css") }}?v={{ filemtime(public_path("css/{$sheet}.css")) }}">
    @endforeach
  @endif
@endpush

@push('scripts')
  @if ($section === 'services')
    <script src="{{ asset('js/unit-import-requests.js') }}?v={{ filemtime(public_path('js/unit-import-requests.js')) }}" defer></script>
  @endif
  <script src="{{ asset('js/unit-request-interactions.js') }}?v={{ filemtime(public_path('js/unit-request-interactions.js')) }}" defer></script>
@endpush

@php
  $statusLabels = [
    'active' => 'Activo',
    'inactive' => 'Inactivo',
    'available' => 'Disponible',
    'scheduled' => 'Programada',
    'completed' => 'Completada',
    'requested' => 'Solicitada',
    'accepted' => 'Aceptada',
    'delivered' => 'Entregada',
    'rejected' => 'Rechazada',
    'pending' => 'Pendiente',
  ];

  $statusText = fn (?string $value) => $statusLabels[$value ?? ''] ?? ($value ? ucfirst(str_replace('_', ' ', $value)) : 'Sin estatus');
  $unitCode = $unit->code ?? $unit->clues ?? 'Sin clave';
  $unitLocation = collect([$unit->city, $unit->municipality, $unit->state])->filter()->implode(', ') ?: 'Sin ubicacion';
  $sectionLabels = [
    'profile' => 'Perfil',
    'services' => 'Servicios integrales',
    'catalog' => 'Catalogo de la unidad',
    'users' => 'Usuarios',
    'patients' => 'Pacientes',
    'doctors' => 'Medicos',
    'specialties' => 'Especialidades',
    'external-pharmacy' => 'Farmacia Externa',
    'procedure-areas' => 'Áreas operativas y equipamiento',
    'medications' => 'Medicamentos',
    'administration' => 'Administración',
    'personnel-services' => 'Personal, mantenimientos y servicios',
  ];
  $sectionEyebrow = strtoupper($sectionLabels[$section] ?? 'Servicios integrales');
  $catalogSections = ['catalog', 'users', 'patients', 'doctors', 'specialties', 'external-pharmacy', 'procedure-areas', 'medications'];
  $unitFeedbackStatus = $section !== 'medications' ? session('status') : null;
  $roomFormErrors = old('_consulting_room_form') && $errors->any();
  $unitFeedbackErrors = $section !== 'medications' && !($section === 'patients' && old('_patient_form')) && !($section === 'doctors' && old('_doctor_form')) && !old('_validation_form') && !($section === 'users' && old('_operational_user_form')) && !$roomFormErrors && $errors->any();
  $serviceChoices = ['Nutricion enteral', 'Nutricion parenteral', 'Quimioterapias', 'Hemodinamia', 'Analisis Clinicos', 'Histopatologia', 'Tomografia y resonancia', 'Hemodialisis', 'Mantenimiento', 'RPBI', 'Limpieza', 'Lavanderia', 'Dietas', 'Traslado terrestre y aereo'];
  $areaChoices = [
    'Enfermeria' => 'Seguimiento clinico y operativo del servicio.',
    'Farmacia intrahospitalaria' => 'Gestion de medicamentos, mezclas y soporte farmaceutico.',
    'Farmacia Externa' => 'Inventario, recetas, movimientos y almacenes de farmacia externa.',
    'Centro Oncologico' => 'Operacion y seguimiento de servicios oncologicos.',
    'Consulta Externa' => 'Atencion ambulatoria y coordinacion de servicios externos.',
  ];
@endphp

@section('content')
  <div class="unit-native-screen">
    @include('unit._navigation')

    <section class="unit-native-workspace" data-unit-section="{{ $section }}">
      @if ($section === 'profile')
        @php
          $profileSections = [
            'general' => ['Información general', 'M5 3h14v18H5ZM8 7h8M8 11h8M8 15h5'],
            'image' => ['Imagen y papelería', 'M3 3h18v18H3ZM3 17l5-5 4 4 3-3 6 6M7 7h2'],
            'services' => ['Servicios', 'M3 3h7v7H3ZM14 3h7v7h-7ZM3 14h7v7H3ZM14 14h7v7h-7Z'],
            'news' => ['Novedades', 'M4 6h16v15H4ZM7 3v6M17 3v6M4 11h16M8 15h3M8 18h6'],
            'social' => ['Redes sociales', 'M9 7a3 3 0 1 0-6 0 3 3 0 0 0 6 0ZM21 4a3 3 0 1 0-6 0 3 3 0 0 0 6 0ZM21 19a3 3 0 1 0-6 0 3 3 0 0 0 6 0ZM9 6l6-2M8 9l8 8'],
            'preview' => ['Vista previa', 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12ZM15 12a3 3 0 1 0-6 0 3 3 0 0 0 6 0Z'],
          ];
        @endphp
        @include('unit.carousels.profile')
        <header class="unit-native-header">
          <div>
            <h1>{{ $unit->name }}</h1>
            <p>{{ $unitCode }} - {{ $unitLocation }}</p>
            <div class="unit-service-panel-badges"><span>{{ $sectionLabels[$section] }}</span></div>
          </div>
          <div class="unit-native-selector">
            <label>
              Unidad
              <select>
                <option>{{ $unit->name }} - {{ $unitCode }}</option>
              </select>
            </label>
            <time>{{ now()->format('d M Y') }}</time>
          </div>
        </header>
        <div class="unit-catalog-toolbar" data-unit-profile-navigation>
          <div class="unit-nutrition-request-tabs" role="group" aria-label="Accesos del perfil">
            @foreach ($profileSections as $key => [$label, $icon])
              <button type="button" @class(['is-active' => $key === 'general']) data-profile-section="{{ $key }}" aria-pressed="{{ $key === 'general' ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
          </div>
        </div>
      @endif

      @if (in_array($section, $catalogSections, true))
        @include('unit.carousels.'.$section)
      @endif
      @if (in_array($section, ['administration', 'personnel-services'], true))
        @include('unit._management-workspace')
      @endif

      @if ($section === 'profile')
        @php
          $profile = $unit->metadata['profile'] ?? [];
          $profileImage = $profile['image_path'] ?? null;
          $profileName = $profile['public_name'] ?? $unit->name;
          $profileInfo = $profile['general_info'] ?? '';
          $profileServices = $profile['services'] ?? $unit->contractedServices->pluck('service.name')->filter()->implode(', ');
          $profileNews = $profile['news'] ?? '';
          $profileSocial = $profile['social_text'] ?? '';
          $profileStationery = $profile['stationery_note'] ?? '';
          $initials = str($profileName)->explode(' ')->filter()->take(2)->map(fn ($word) => str($word)->substr(0, 1))->implode('');
        @endphp
        <div class="unit-profile-layout" data-unit-profile>
          <section class="unit-profile-card" data-profile-editor>
            <header><h2>Perfil de la unidad</h2><p>Imagen, servicios y novedades</p></header>
            <form method="post" action="{{ route('unit.profile.update') }}" enctype="multipart/form-data" class="unit-profile-form">
              @csrf
              @method('patch')
              <input type="hidden" name="unit" value="{{ $unit->id }}">
              <label data-profile-panel="image">Imagen de perfil y papelería</label>
              <div class="unit-profile-image-row" data-profile-panel="image">
                <div class="unit-profile-image-box" data-profile-image-preview>@if ($profileImage)<img src="{{ asset('storage/'.$profileImage) }}" alt="Imagen de {{ $profileName }}">@else<span>Sin imagen</span>@endif</div>
                <div><input type="file" name="profile_image" accept="image/png,image/jpeg,image/webp" data-profile-image-input><label class="unit-profile-remove"><input type="checkbox" name="remove_image" value="1"> Quitar imagen</label></div>
              </div>
              <label data-profile-panel="general">Nombre público de la unidad<input name="public_name" value="{{ old('public_name', $profileName) }}" data-profile-name required></label>
              <label data-profile-panel="general">Información general<textarea name="general_info" data-profile-info>{{ old('general_info', $profileInfo) }}</textarea></label>
              <label data-profile-panel="services">Servicios de la unidad<textarea name="services" data-profile-services>{{ old('services', $profileServices) }}</textarea></label>
              <label data-profile-panel="news">Novedades<textarea name="news" data-profile-news>{{ old('news', $profileNews) }}</textarea></label>
              <label data-profile-panel="social">Texto para redes sociales<textarea name="social_text" data-profile-social>{{ old('social_text', $profileSocial) }}</textarea></label>
              <label data-profile-panel="image">Nota para papelería<textarea name="stationery_note" data-profile-stationery>{{ old('stationery_note', $profileStationery) }}</textarea></label>
              <button type="submit">Guardar perfil</button>
            </form>
          </section>
          <section class="unit-profile-card unit-profile-preview-card">
            <header><h2>Vista previa</h2><p>Redes sociales y papelería</p></header>
            <div class="unit-profile-preview">
              <div class="unit-profile-cover"><strong data-profile-initials>{{ strtoupper($initials) }}</strong></div>
              <div class="unit-profile-preview-copy">
                <small>{{ $unitCode }} - {{ strtoupper($unitLocation) }}</small><h2 data-profile-preview-name>{{ $profileName }}</h2>
                <p data-profile-preview-info>{{ $profileInfo ?: 'Información general pendiente.' }}</p>
                <strong>SERVICIOS</strong><p data-profile-preview-services>{{ $profileServices ?: 'Sin servicios registrados.' }}</p>
                <strong>NOVEDADES</strong><p data-profile-preview-news>{{ $profileNews ?: 'Sin novedades registradas.' }}</p>
                <article><strong>REDES SOCIALES</strong><p data-profile-preview-social>{{ $profileSocial ?: 'Información general pendiente.' }}</p></article>
                <article><strong>PAPELERÍA</strong><p data-profile-preview-stationery>{{ $profileStationery ?: 'Papelería institucional de la unidad.' }}</p></article>
              </div>
            </div>
          </section>
        </div>
        <script>
          (() => {
            const root = document.querySelector('[data-unit-profile]');
            const bind = (input, output, fallback) => input.addEventListener('input', () => output.textContent = input.value.trim() || fallback);
            const name = root.querySelector('[data-profile-name]');
            bind(name, root.querySelector('[data-profile-preview-name]'), @json($unit->name));
            bind(root.querySelector('[data-profile-info]'), root.querySelector('[data-profile-preview-info]'), 'Información general pendiente.');
            bind(root.querySelector('[data-profile-services]'), root.querySelector('[data-profile-preview-services]'), 'Sin servicios registrados.');
            bind(root.querySelector('[data-profile-news]'), root.querySelector('[data-profile-preview-news]'), 'Sin novedades registradas.');
            bind(root.querySelector('[data-profile-social]'), root.querySelector('[data-profile-preview-social]'), 'Información general pendiente.');
            bind(root.querySelector('[data-profile-stationery]'), root.querySelector('[data-profile-preview-stationery]'), 'Papelería institucional de la unidad.');
            name.addEventListener('input', () => root.querySelector('[data-profile-initials]').textContent = name.value.trim().split(/\s+/).slice(0, 2).map(word => word[0] || '').join('').toUpperCase());
            root.querySelector('[data-profile-image-input]').addEventListener('change', (event) => { const file = event.target.files[0]; if (!file) return; root.querySelector('[data-profile-image-preview]').innerHTML = `<img src="${URL.createObjectURL(file)}" alt="Vista previa">`; });
          })();
        </script>
      @elseif ($section === 'services')
        @php
          $institutionServiceOrder = [
              'consulta-externa',
              'hemodinamia',
              'laboratorio',
              'nutricion-parenteral',
              'quimioterapias',
              'medicamentos-importacion',
              'farmacia-externa',
              'central-de-mezclas',
              'mantenimiento-equipo-medico',
              'osteosintesis',
          ];
          $institutionServiceOrderIndex = array_flip($institutionServiceOrder);
          $unitServiceKey = function ($contract) use ($institutionServiceOrderIndex) {
              $externalId = str($contract->service?->external_id ?? '')->lower()->slug('-')->toString();
              if (array_key_exists($externalId, $institutionServiceOrderIndex)) {
                  return $externalId;
              }

              $serviceText = str(collect([
                  $contract->service?->external_id,
                  $contract->service?->name,
                  $contract->service?->category,
                  $contract->service?->specialty,
              ])->filter()->implode(' '))->lower()->toString();

              return match (true) {
                  str_contains($serviceText, 'consulta') => 'consulta-externa',
                  str_contains($serviceText, 'importaci') && str_contains($serviceText, 'medicamento') => 'medicamentos-importacion',
                  str_contains($serviceText, 'hemodinam') => 'hemodinamia',
                  str_contains($serviceText, 'laboratorio') || str_contains($serviceText, 'analisis') => 'laboratorio',
                  str_contains($serviceText, 'nutricion') => 'nutricion-parenteral',
                  str_contains($serviceText, 'central') && str_contains($serviceText, 'mezcla') => 'central-de-mezclas',
                  str_contains($serviceText, 'quimio') || str_contains($serviceText, 'oncolo') => 'quimioterapias',
                  str_contains($serviceText, 'mantenimiento') || str_contains($serviceText, 'equipo') => 'mantenimiento-equipo-medico',
                  str_contains($serviceText, 'osteo') => 'osteosintesis',
                  default => $externalId ?: str($contract->service?->name ?? 'servicio')->slug('-')->toString(),
              };
          };
          $unitServiceContracts = $unit->contractedServices
              ->filter(fn ($contract) => $contract->service && $contract->status === 'active')
              ->reject(fn ($contract) => str($contract->service->external_id ?? '')->slug()->is(['farmacia-digital', 'pedido-y-entrega-de-medicamentos'])
                  || str($contract->service->name)->slug()->is('pedido-y-entrega-de-medicamentos'))
              ->sortBy(function ($contract) use ($institutionServiceOrderIndex, $unitServiceKey) {
                  $serviceKey = $unitServiceKey($contract);

                  return str_pad((string) ($institutionServiceOrderIndex[$serviceKey] ?? 999), 3, '0', STR_PAD_LEFT)
                      .'|'.str($contract->service?->name ?? '')->lower()->toString();
              })
              ->values();
          $consultationAppointments = $appointments->values();
          $consultationContract = $unitServiceContracts->first(fn ($contract) => $unitServiceKey($contract) === 'consulta-externa');
          $showConsultationRooms = $consultationContract && (session('created_consultation_room') || $roomFormErrors);
          $requestedServiceContractId = $showConsultationRooms ? (string) $consultationContract->id : (string) request('service', '');
          $activeServiceContract = $unitServiceContracts->first(
              fn ($contract) => (string) $contract->id === $requestedServiceContractId
          ) ?? $unitServiceContracts->first();
          $activeServiceContractId = $requestedServiceContractId === 'catalog'
              ? 'catalog'
              : (string) ($activeServiceContract?->id ?? '');
          $consultationMenu = [
              'home' => ['Inicio', 'home'],
              'agenda' => ['Agenda', 'calendar'],
              'rooms' => ['Consultorios', 'room'],
              'prescriptions' => ['Recetas', 'prescription'],
          ];
          $consultationSpecialties = $consultationAppointments->pluck('specialty')
              ->merge($unit->doctors->pluck('specialty'))
              ->filter()
              ->unique()
              ->sort()
              ->values();
          $storedConsultationRooms = collect(data_get($unit->metadata, 'procedure_areas', []))
              ->where('type', 'consulting')
              ->values();
          $consultationCalendarRooms = $consultationRooms->map(function ($room) use ($consultationAppointments, $storedConsultationRooms, $unit) {
              $roomAppointments = $consultationAppointments
                  ->where('procedure_area_id', $room->id)
                  ->sortByDesc('starts_at')
                  ->values();
              $assignedDoctorId = data_get($room->metadata, 'assigned_doctor_id')
                  ?: data_get($room->metadata, 'doctor_id');
              $assignedDoctor = $assignedDoctorId
                  ? $unit->doctors->firstWhere('id', (int) $assignedDoctorId)
                  : null;
              $assignedDoctor ??= $roomAppointments->first()?->doctor;
              $storedRoom = $storedConsultationRooms->first(fn ($candidate) => (
                  (string) data_get($candidate, 'id') === (string) $room->external_id
                  || (string) data_get($candidate, 'unit_number') === (string) $room->unit_number
              ));
              $editId = $room->external_id ?: data_get($storedRoom, 'id');
              $specialty = data_get($room->metadata, 'specialty')
                  ?: $assignedDoctor?->specialty
                  ?: $roomAppointments->pluck('specialty')->filter()->first()
                  ?: 'Consulta externa';

              return [
                  'id' => (string) $room->id,
                  'external_id' => $room->external_id ?: 'ID '.$room->id,
                  'number' => $room->unit_number ?: 'Consultorio '.$room->id,
                  'name' => data_get($room->metadata, 'name', $room->unit_number ?: 'Consultorio '.$room->id),
                  'specialty' => $specialty,
                  'location' => $room->location ?: 'Consulta externa',
                  'floor' => $room->floor ?: 'Sin piso',
                  'capacity' => max(1, (int) ($room->simultaneous_capacity ?: 1)),
                  'responsible' => $room->responsible_name ?: 'Sin responsable asignado',
                  'doctor_id' => $assignedDoctor ? (string) $assignedDoctor->id : null,
                  'doctor_name' => $assignedDoctor?->full_name ?: 'Sin médico asignado',
                  'doctor_license' => $assignedDoctor?->professional_license,
                  'status' => $room->status ?: 'inactive',
                  'status_label' => $room->status === 'active' ? 'Activo' : 'Inactivo',
                  'registered' => true,
                  'schedulable' => $room->status === 'active',
                  'has_schedule' => $room->schedules->isNotEmpty(),
                  'edit_url' => $editId
                      ? route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'edit' => $editId])
                      : route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'catalog' => 'consulting']),
                  'schedules' => $room->schedules
                      ->where('active', true)
                      ->map(fn ($schedule) => [
                          'day' => (int) $schedule->day_of_week,
                          'start' => substr((string) $schedule->starts_at, 0, 5),
                          'end' => substr((string) $schedule->ends_at, 0, 5),
                      ])
                      ->values()
                      ->all(),
              ];
          })->values();
          if ($consultationCalendarRooms->isEmpty()) {
              $consultationCalendarRooms = collect([[
                  'id' => 'general',
                  'external_id' => 'Sin ID',
                  'number' => 'Consultorio general',
                  'name' => 'Consultorio general',
                  'specialty' => 'Consulta externa',
                  'location' => $unitLocation,
                  'floor' => 'Sin piso',
                  'capacity' => 1,
                  'responsible' => 'Sin responsable asignado',
                  'doctor_id' => null,
                  'doctor_name' => 'Sin medico asignado',
                  'doctor_license' => 'Sin cedula registrada',
                  'status' => 'inactive',
                  'status_label' => 'Sin registro',
                  'registered' => false,
                  'schedulable' => false,
                  'edit_url' => route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'create' => 'consulting']),
                  'schedules' => [],
              ]]);
          }
          $consultationRoomSpecialties = $consultationSpecialties
              ->merge($consultationCalendarRooms->pluck('specialty'))
              ->filter()
              ->unique()
              ->sort()
              ->values();
          $registeredConsultationRooms = $consultationCalendarRooms
              ->where('registered', true)
              ->values();
          $consultationCalendarPatients = $consultationPatientCatalog->map(fn ($patient) => [
              'id' => (string) $patient->id,
              'name' => $patient->full_name,
              'curp' => $patient->curp ?: 'Sin CURP',
              'platform_number' => $patient->platform_number ?: 'Sin expediente',
              'nss' => data_get($patient->metadata, 'nss') ?: 'Sin NSS',
              'sex' => $patient->sex ?: 'Sin especificar',
              'age' => $patient->birth_date?->age,
              'phone' => $patient->phone ?: 'Sin telefono',
              'email' => $patient->email ?: 'Sin correo',
          ])->values();
          $consultationCalendarDoctors = $unit->doctors
              ->where('status', 'active')
              ->map(fn ($doctor) => [
                  'id' => (string) $doctor->id,
                  'name' => $doctor->full_name,
                  'specialty' => $doctor->specialty ?: 'Consulta externa',
                  'license' => $doctor->professional_license ?: 'Sin cedula registrada',
              ])
              ->values();
          $consultationCalendarRoomIndex = $registeredConsultationRooms->keyBy('id');
          $consultationCalendarAppointments = $consultationAppointments
              ->filter(fn ($appointment) => $appointment->starts_at)
              ->map(function ($appointment) use ($consultationCalendarRoomIndex) {
                  $requestedRoomId = (string) ($appointment->procedure_area_id
                      ?? data_get($appointment->metadata, 'procedure_area_id')
                      ?? '');
                  $assignedRoom = $consultationCalendarRoomIndex->get($requestedRoomId);
                  $roomId = $assignedRoom['id'] ?? 'unassigned';
                  [$calendarStatusLabel, $calendarStatusKey] = match ($appointment->status) {
                      'confirmed' => ['Confirmada', 'confirmed'],
                      'in_progress' => ['En consulta', 'in-progress'],
                      'completed' => ['Finalizada', 'completed'],
                      'cancelled', 'no_show' => ['Cancelada', 'cancelled'],
                      default => ['En espera', 'waiting'],
                  };
                  $endsAt = $appointment->ends_at ?: $appointment->starts_at->copy()->addMinutes(30);

                  return [
                      'id' => (string) $appointment->id,
                      'folio' => data_get($appointment->metadata, 'folio')
                          ?: 'CE-'.$appointment->starts_at->format('Y').'-'.str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT),
                      'date' => $appointment->starts_at->toDateString(),
                      'time' => $appointment->starts_at->format('H:i'),
                      'ends_at' => $endsAt->format('H:i'),
                      'duration' => max(20, (int) $appointment->starts_at->diffInMinutes($endsAt)),
                      'room_id' => $roomId,
                      'room_number' => $appointment->procedureArea?->unit_number ?: data_get($assignedRoom, 'number'),
                      'patient_id' => (string) $appointment->patient_id,
                      'patient' => $appointment->patient?->full_name ?: 'Paciente sin nombre',
                      'patient_curp' => $appointment->patient?->curp ?: 'Sin CURP',
                      'patient_platform' => $appointment->patient?->platform_number ?: 'Sin expediente',
                      'patient_sex' => $appointment->patient?->sex ?: 'Sin especificar',
                      'patient_age' => $appointment->patient?->birth_date?->age,
                      'patient_phone' => $appointment->patient?->phone ?: 'Sin telefono',
                      'doctor_id' => (string) $appointment->doctor_id,
                      'doctor' => $appointment->doctor?->full_name ?: 'Medico por asignar',
                      'doctor_license' => $appointment->doctor?->professional_license,
                      'specialty' => $appointment->specialty ?: 'Consulta externa',
                      'reason' => $appointment->reason ?: 'Consulta medica',
                      'notes' => data_get($appointment->metadata, 'notes')
                          ?: data_get($appointment->metadata, 'last_status_note'),
                      'modality' => $appointment->modality ?: 'Presencial',
                      'location' => $appointment->procedureArea?->unit_number ?: ($appointment->location ?: 'Consulta externa'),
                      'status_value' => $appointment->status,
                      'status' => $calendarStatusKey,
                      'status_label' => $calendarStatusLabel,
                      'created_at_label' => $appointment->created_at?->format('d/m/Y H:i') ?: 'Sin fecha',
                      'history' => $appointment->statusEvents->map(fn ($event) => [
                          'from_status' => $event->from_status,
                          'to_status' => $event->to_status,
                          'notes' => $event->notes,
                          'date' => $event->created_at?->format('d/m/Y H:i') ?: 'Sin fecha',
                      ])->values(),
                  ];
              })
              ->values();
          $requestedCalendarDate = request()->string('calendar_date')->toString();
          $consultationCalendarDefaultDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedCalendarDate)
              ? $requestedCalendarDate
              : now()->toDateString();
          if (! $requestedCalendarDate && ! $consultationCalendarAppointments->contains('date', $consultationCalendarDefaultDate)
              && $consultationCalendarAppointments->isNotEmpty()) {
              $consultationCalendarDefaultDate = $consultationCalendarAppointments->sortByDesc('date')->first()['date'];
          }
          $consultationRequestType = function ($appointment) {
            $requestText = str(data_get($appointment->metadata, 'request_type') ?? $appointment->reason ?? '')->lower()->toString();

            return match (true) {
              str_contains($requestText, 'seguimiento') => 'Seguimiento',
              str_contains($requestText, 'control') => 'Control crónico',
              str_contains($requestText, 'estudio') => 'Estudios complementarios',
              default => 'Primera vez',
            };
          };
          $consultationPriority = function ($appointment) {
            $priority = str(data_get($appointment->metadata, 'priority') ?? '')->lower()->toString();

            return match ($priority) {
              'high', 'urgent', 'alta' => ['Alta', 'high'],
              'low', 'baja' => ['Baja', 'low'],
              default => ['Media', 'medium'],
            };
          };
          $consultationStatus = function (?string $status) {
            return match ($status) {
              'in_progress' => ['En atención', 'attention'],
              'confirmed' => ['En validación', 'validation'],
              'pending', 'requested' => ['Pendiente', 'pending'],
              'completed' => ['Completada', 'completed'],
              'cancelled', 'no_show' => ['Cancelada', 'cancelled'],
              default => ['Programada', 'scheduled'],
            };
          };
          $providerPayloadValue = function ($value, string $fallback = '-') {
              if (is_array($value)) {
                  $value = data_get($value, 'number')
                      ?? data_get($value, 'folio')
                      ?? data_get($value, 'id')
                      ?? data_get($value, 'code');
              }

              return filled($value) ? $value : $fallback;
          };
          $nutritionType = function ($providerRequest) {
              return in_array($providerRequest->request_type, ['chemo', 'chemotherapy'], true)
                  ? ['Oncologica', 'oncology']
                  : ['Nutricional', 'nutrition'];
          };
          $nutritionOperationalStatus = function ($providerRequest) use ($statusText) {
              return match ($providerRequest->status) {
                  'accepted' => ['Inspeccionada', 'inspected'],
                  'requested', 'draft', 'pending' => ['Pendiente', 'pending'],
                  'preparing' => ['En preparacion', 'preparing'],
                  'in_route' => ['En ruta', 'route'],
                  'delivered' => ['Entregada', 'delivered'],
                  'cancelled', 'rejected' => ['Cancelada', 'cancelled'],
                  default => [$statusText($providerRequest->status), 'pending'],
              };
          };
          $nutritionFilterCategory = function ($providerRequest) {
              return match ($providerRequest->status) {
                  'requested', 'draft', 'pending', 'accepted' => 'pending',
                  'preparing' => 'preparing',
                  'in_route' => 'route',
                  'delivered' => 'delivered',
                  'cancelled', 'rejected' => 'history',
                  default => 'pending',
              };
          };
          $nutritionApprovalStatus = function ($providerRequest) {
              $explicitStatus = str(
                  data_get($providerRequest->payload, 'approval_status')
                  ?? data_get($providerRequest->payload, 'approval.status')
                  ?? ''
              )->lower()->toString();
              $authorizations = collect(data_get($providerRequest->payload, 'authorizations', []))
                  ->map(fn ($status) => str($status)->lower()->toString())
                  ->filter();

              if (in_array($explicitStatus, ['rejected', 'denied', 'rechazada'], true)
                  || $authorizations->contains('rejected')
                  || in_array($providerRequest->status, ['cancelled', 'rejected'], true)) {
                  return ['Rechazada', 'rejected'];
              }

              if (in_array($explicitStatus, ['approved', 'authorized', 'aprobada'], true)
                  || ($authorizations->isNotEmpty() && $authorizations->every(fn ($status) => $status === 'approved'))
                  || in_array($providerRequest->status, ['preparing', 'in_route', 'delivered'], true)) {
                  return ['Aprobada', 'approved'];
              }

              return ['Pendiente', 'pending'];
          };
          $providerRequestPriority = function ($providerRequest) {
              $priority = str(data_get($providerRequest->payload, 'priority') ?? '')->lower()->toString();

              return match ($priority) {
                  'high', 'urgent', 'alta' => ['Alta', 'high'],
                  'low', 'baja' => ['Baja', 'low'],
                  default => ['Media', 'medium'],
              };
          };
          $providerRequestTypeLabel = function ($providerRequest) {
              $label = data_get($providerRequest->payload, 'request_type_label')
                  ?? data_get($providerRequest->payload, 'service_name');

              return filled($label)
                  ? (string) $label
                  : str($providerRequest->request_type ?? 'Solicitud')->replace(['_', '-'], ' ')->title()->toString();
          };
        @endphp

        <div class="unit-service-dashboard" data-unit-service-dashboard>
          @if ($unitServiceContracts->isNotEmpty())
            <label class="unit-service-picker">
              Servicios integrales
              <select data-unit-service-select>
                <option value="catalog" data-unit-service-tab="catalog" data-unit-service-catalog-link @selected($activeServiceContractId === 'catalog')>Catálogo</option>
                @foreach ($unitServiceContracts as $contract)
                  <option value="{{ $contract->id }}" @selected((string) $contract->id === $activeServiceContractId)>{{ $contract->service->name }}</option>
                @endforeach
              </select>
            </label>

            <div class="unit-service-panels">
              <section class="unit-catalog-screen" data-unit-service-panel="catalog" @if ($activeServiceContractId !== 'catalog') hidden @endif>
                <header class="unit-service-panel-header unit-catalog-info-card">
                  <div class="unit-service-panel-copy">
                    <h2>Catálogo de servicios integrales</h2>
                    <p>Servicios habilitados para {{ $unit->name }}</p>
                    <div class="unit-service-panel-badges">
                      <span class="unit-native-status">Activo</span>
                      <span>{{ $unitServiceContracts->count() }} {{ $unitServiceContracts->count() === 1 ? 'servicio disponible' : 'servicios disponibles' }}</span>
                    </div>
                  </div>
                </header>
                <div class="unit-catalog-toolbar">
                  <div class="unit-nutrition-request-tabs" role="group" aria-label="Filtrar servicios">
                    @foreach (['all' => 'Todos', 'active' => 'Activos', 'inactive' => 'Inactivos'] as $serviceStatus => $serviceStatusLabel)
                      <button type="button" @class(['is-active' => $serviceStatus === 'all']) data-unit-service-catalog-status="{{ $serviceStatus }}" aria-pressed="{{ $serviceStatus === 'all' ? 'true' : 'false' }}">{{ $serviceStatusLabel }}</button>
                    @endforeach
                  </div>
                  <div class="unit-catalog-toolbar-actions">
                  <label class="unit-catalog-search">
                    <span class="sr-only">Buscar servicio</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                    <input type="search" placeholder="Buscar servicio" data-unit-service-catalog-search>
                  </label>
                  </div>
                </div>
                <section class="unit-native-table-card unit-catalog-content-card">
                  <div class="unit-native-table-scroll">
                    <table class="unit-native-table">
                      <thead><tr><th>Servicio</th><th>Categoría</th><th>Especialidad</th><th>Estatus</th><th>Acciones</th></tr></thead>
                      <tbody>
                        @foreach ($unitServiceContracts as $contract)
                          <tr data-unit-service-catalog-row data-status="{{ $contract->status }}">
                            <td><strong>{{ $contract->service?->name ?? 'Servicio sin nombre' }}</strong></td>
                            <td>{{ $contract->service?->category ?? 'Sin categoría' }}</td>
                            <td>{{ $contract->service?->specialty ?? 'Servicio general' }}</td>
                            <td><span class="unit-native-status">{{ $statusText($contract->status) }}</span></td>
                            <td><button type="button" class="unit-native-button" data-unit-open-service="{{ $contract->id }}">Abrir</button></td>
                          </tr>
                        @endforeach
                        <tr data-unit-service-catalog-empty hidden><td colspan="5" class="unit-native-empty">No se encontraron servicios.</td></tr>
                      </tbody>
                    </table>
                  </div>
                </section>
              </section>
              @foreach ($unitServiceContracts as $contract)
                @php
                  $service = $contract->service;
                  $serviceName = $service?->name ?? 'Servicio sin nombre';
                  $serviceKey = $unitServiceKey($contract);
                  $operationSearch = str(($service?->name ?? '').' '.($service?->category ?? '').' '.($service?->specialty ?? ''))->lower()->toString();
                  $isConsultationService = $serviceKey === 'consulta-externa';
                  $isNutritionService = $serviceKey === 'nutricion-parenteral';
                  $isChemotherapyService = $serviceKey === 'quimioterapias';
                  $isCentralMixturesService = $serviceKey === 'central-de-mezclas';
                  $usesMixtureTable = $isNutritionService || $isChemotherapyService || $isCentralMixturesService;
                  $providerRequestTypes = match ($serviceKey) {
                    'nutricion-parenteral' => ['npt', 'nutrition'],
                    'quimioterapias' => ['chemo', 'chemotherapy'],
                    'medicamentos-importacion' => ['import', 'medication-import', 'medicamentos-importacion'],
                    'central-de-mezclas' => ['npt', 'nutrition', 'chemo', 'chemotherapy'],
                    'laboratorio' => ['lab', 'laboratory', 'clinical-lab', 'clinical-laboratory'],
                    'hemodinamia' => ['hemodynamics', 'hemodinamia'],
                    'mantenimiento-equipo-medico' => ['maintenance', 'equipment-maintenance'],
                    'osteosintesis' => ['osteosynthesis', 'osteosintesis'],
                    default => [$serviceKey],
                  };
                  $serviceProviderRequests = $providerRequests
                    ->filter(fn ($providerRequest) => in_array(
                      str($providerRequest->request_type ?? '')->lower()->slug('-')->toString(),
                      $providerRequestTypes,
                      true
                    ))
                    ->values();
                  $nutritionRequestCounts = collect(['pending', 'preparing', 'route', 'delivered', 'history'])
                    ->mapWithKeys(fn ($category) => [
                      $category => $serviceProviderRequests
                        ->filter(fn ($providerRequest) => $nutritionFilterCategory($providerRequest) === $category)
                        ->count(),
                    ]);
                  $operationRecords = $isConsultationService ? $consultationAppointments : $serviceProviderRequests;
                  $operationTypeFor = $isConsultationService
                    ? fn ($record) => $consultationRequestType($record)
                    : ($usesMixtureTable
                      ? fn ($record) => $nutritionType($record)[0]
                      : fn ($record) => $providerRequestTypeLabel($record));
                  $operationPriorityFor = $isConsultationService
                    ? fn ($record) => $consultationPriority($record)
                    : fn ($record) => $providerRequestPriority($record);
                  $operationStatusFor = $isConsultationService
                    ? fn ($record) => $consultationStatus($record->status)
                    : fn ($record) => $nutritionOperationalStatus($record);
                  $operationDateFor = $isConsultationService
                    ? fn ($record) => $record->starts_at
                    : fn ($record) => $record->requested_at;
                  $operationTypeOptions = $operationRecords->map($operationTypeFor)->filter()->unique()->sort()->values();
                  $operationPriorityOptions = $operationRecords->map(fn ($record) => $operationPriorityFor($record)[0])->filter()->unique()->sort()->values();
                  $operationStatusOptions = $operationRecords->map(fn ($record) => $operationStatusFor($record)[0])->filter()->unique()->sort()->values();
                  $operationTotal = $operationRecords->count();
                  $operationToday = $operationRecords->filter(fn ($record) => $operationDateFor($record)?->isToday())->count();
                  $operationInProcess = $operationRecords->whereIn('status', ['confirmed', 'in_progress', 'accepted', 'preparing', 'in_route'])->count();
                  $operationCompleted = $operationRecords->whereIn('status', ['completed', 'delivered'])->count();
                  $operationPending = $operationRecords->whereIn('status', ['scheduled', 'pending', 'requested', 'draft'])->count();
                  $completedDurations = $operationRecords
                    ->whereIn('status', ['completed', 'delivered'])
                    ->map(function ($record) use ($isConsultationService) {
                      $startedAt = $isConsultationService ? $record->created_at : $record->requested_at;

                      return $startedAt && $record->updated_at ? $startedAt->diffInMinutes($record->updated_at) : null;
                    })
                    ->filter(fn ($minutes) => $minutes !== null);
                  $averageMinutes = $completedDurations->isNotEmpty() ? (int) round($completedDurations->average()) : null;
                  $averageTimeLabel = $averageMinutes === null
                    ? '--'
                    : ($averageMinutes >= 60
                      ? intdiv($averageMinutes, 60).'h '.($averageMinutes % 60).'m'
                      : $averageMinutes.' min');
                  $operationPercentage = fn (int $count) => $operationTotal > 0
                    ? number_format(($count / $operationTotal) * 100, 1).'%'
                    : '0%';
                  $operationArea = str_contains($operationSearch, 'oncolo') || str_contains($operationSearch, 'quimio')
                    ? 'oncology'
                    : (str_contains($operationSearch, 'farmac') ? 'inpatient-pharmacy' : 'nursing');
                  $operationHref = $isConsultationService
                    ? route('outpatient.dashboard', ['unit' => $unit->id])
                    : route('operational.dashboard', ['area' => $operationArea, 'section' => 'history', 'unit' => $unit->id, 'service' => $contract->service_id]);
                  $serviceActionLabel = match ($serviceKey) {
                    'medicamentos-importacion' => 'Gestionar importaciones',
                    default => 'Abrir modulo operativo',
                  };
                @endphp
                <section @class([
                         'unit-service-panel',
                         'is-unified-service',
                         'is-consultation-service' => $isConsultationService,
                         'is-mixture-request-service' => $isNutritionService || $isChemotherapyService,
                         ])
                         data-unit-service-panel="{{ $contract->id }}"
                         data-unit-service-layout="{{ $serviceKey }}"
                         data-unit-service-key="{{ $serviceKey }}"
                         @if ($isConsultationService) data-unit-consultation-panel @endif
                         @if ((string) $contract->id !== $activeServiceContractId) hidden @endif>
                  <header class="unit-service-heading" data-unit-service-info>
                    <div>
                      <h1>{{ $serviceName }}<span aria-hidden="true">.</span></h1>
                      <p>
                        {{ $isConsultationService ? 'Agenda y atención médica de tu unidad.' : collect([$service->category, $service->specialty])->filter()->unique()->implode(' · ') }}
                        <span>{{ $statusText($contract->status) }}</span>
                      </p>
                    </div>
                    <div class="unit-service-actions">
                      @if ($isConsultationService)
                        <button type="button" class="unit-consultation-submenu-action" data-unit-calendar-new title="Agendar nueva cita">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                          Agendar cita
                        </button>
                      @endif
                      <div>
                        <button type="button" data-unit-service-operation-toggle aria-expanded="false">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                          <span>Ver operación</span>
                        </button>
                        <a href="{{ route('unit.services.report', $contract) }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 16v4h16v-4"/></svg>
                          Descargar reporte
                        </a>
                        <button type="button" data-open-service-catalog="{{ $contract->id }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7v.5"/></svg>
                          Información del contrato
                        </button>
                      </div>
                    </div>
                  </header>


                  @if ($isConsultationService)
                    <section class="unit-consultation-submenu-card"
                             data-unit-consultation-submenu
                             data-unit-consultation-toolbar>
                      <div class="unit-consultation-submenu"
                           data-unit-consultation-carousel
                           role="tablist"
                           aria-label="Secciones de consulta externa">
                        @foreach ($consultationMenu as $consultationKey => [$consultationLabel, $consultationIcon])
                          <button type="button"
                                  @class(['unit-consultation-submenu-button', 'is-active' => $consultationKey === 'agenda'])
                                  data-unit-consultation-tab="{{ $consultationKey }}"
                                  role="tab"
                                  aria-selected="{{ $consultationKey === 'agenda' ? 'true' : 'false' }}">
                            <span aria-hidden="true">
                              @switch($consultationIcon)
                                @case('home')
                                  <svg viewBox="0 0 24 24"><path d="m3 11 9-8 9 8"/><path d="M5 10v11h14V10"/><path d="M9 21v-7h6v7"/></svg>
                                  @break
                                @case('calendar')
                                  <svg viewBox="0 0 24 24"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg>
                                  @break
                                @case('room')
                                  <svg viewBox="0 0 24 24"><path d="M6 21V3h12v18M3 21h18"/><path d="M10 7h4v10h-4z"/><path d="M13 12h.01"/></svg>
                                  @break
                                @case('doctor')
                                  <svg viewBox="0 0 24 24"><circle cx="12" cy="7" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/><path d="M12 14v5M9.5 16.5h5"/></svg>
                                  @break
                                @case('specialty')
                                  <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1a1.7 1.7 0 0 0 1.9.3A1.7 1.7 0 0 0 10 3V2.8h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1Z"/></svg>
                                  @break
                                @case('patients')
                                  <svg viewBox="0 0 24 24"><path d="M16 21a6 6 0 0 0-12 0"/><circle cx="10" cy="8" r="4"/><path d="M22 21a5 5 0 0 0-4-4.9M17 4.3a4 4 0 0 1 0 7.4"/></svg>
                                  @break
                                @default
                                  <svg viewBox="0 0 24 24"><path d="M6 3h12v18H6z"/><path d="M9 3V1h6v2M9 8h6M9 12h6M9 16h4"/></svg>
                              @endswitch
                            </span>
                            <strong>{{ $consultationLabel }}</strong>
                          </button>
                        @endforeach
                      </div>
                    </section>
                  @endif

                  <div data-unit-service-overview @if ($isConsultationService) data-unit-consultation-view="agenda" @endif>
                    @if ($isConsultationService)
                      <section class="unit-consultation-calendar"
                               data-unit-consultation-calendar
                               data-default-date="{{ $consultationCalendarDefaultDate }}">
                        <div class="unit-agenda-heading">
                          <h2 class="unit-agenda-title" data-agenda-title>Agenda del día</h2>
                          <button type="button" data-agenda-summary-toggle aria-expanded="true" aria-controls="agenda-summary">
                            @include('unit.consultation.icon', ['icon' => 'calendar']) Resumen
                          </button>
                        </div>
                        <div class="unit-consultation-calendar-toolbar" data-unit-service-controls>
                          <div class="unit-consultation-calendar-modes" role="tablist" aria-label="Vista del calendario">
                            @foreach (['day' => 'Día', 'week' => 'Semana', 'month' => 'Mes', 'list' => 'Lista'] as $calendarMode => $calendarModeLabel)
                              <button type="button"
                                      @class(['is-active' => $loop->first])
                                      data-unit-calendar-mode="{{ $calendarMode }}"
                                      role="tab"
                                      aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $calendarModeLabel }}</button>
                            @endforeach
                          </div>

                          <div class="unit-consultation-calendar-date-nav">
                            <button type="button" data-unit-calendar-previous aria-label="Fecha anterior" title="Fecha anterior">
                              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            </button>
                            <label>
                              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg>
                              <input type="date" value="{{ $consultationCalendarDefaultDate }}" data-unit-calendar-date aria-label="Fecha del calendario">
                            </label>
                            <button type="button" data-unit-calendar-next aria-label="Fecha siguiente" title="Fecha siguiente">
                              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            </button>
                          </div>

                          <label class="unit-consultation-calendar-filter">
                            <span>Especialidad</span>
                            <select data-unit-calendar-specialty>
                              <option value="">Todas las especialidades</option>
                              @foreach ($consultationRoomSpecialties as $consultationSpecialty)
                                <option value="{{ $consultationSpecialty }}">{{ $consultationSpecialty }}</option>
                              @endforeach
                            </select>
                          </label>
                          <details class="unit-agenda-room-filter" data-unit-calendar-room>
                            <summary><span data-room-count>Todos los consultorios</span>@include('unit.consultation.icon', ['icon' => 'down'])</summary>
                            <div role="group" aria-label="Consultorios visibles">
                              @if ($registeredConsultationRooms->isNotEmpty())
                                <label><input type="checkbox" data-room-all checked>Todos los consultorios</label>
                                @foreach ($registeredConsultationRooms as $calendarRoom)
                                  <label>
                                    <input type="checkbox" data-room-option value="{{ $calendarRoom['id'] }}" checked>
                                    <span>{{ $calendarRoom['number'] }}<small>{{ $calendarRoom['specialty'] }}</small></span>
                                  </label>
                                @endforeach
                              @else
                                <p>Sin consultorios registrados</p>
                              @endif
                            </div>
                          </details>
                        </div>

                        <div class="unit-consultation-calendar-content" data-unit-service-content>
                          <div class="unit-consultation-calendar-layout">
                            <div class="unit-consultation-calendar-stage" data-unit-calendar-stage aria-live="polite"></div>

                            <aside class="unit-consultation-calendar-aside" id="agenda-summary">
                              <section class="unit-consultation-mini-calendar" aria-label="Calendario mensual">
                                <header>
                                  <button type="button" data-unit-calendar-mini-previous aria-label="Mes anterior" title="Mes anterior">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                                  </button>
                                  <strong data-unit-calendar-mini-label></strong>
                                  <button type="button" data-unit-calendar-mini-next aria-label="Mes siguiente" title="Mes siguiente">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                  </button>
                                </header>
                                <div class="unit-consultation-mini-weekdays" aria-hidden="true">
                                  @foreach (['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sa'] as $weekday)
                                    <span>{{ $weekday }}</span>
                                  @endforeach
                                </div>
                                <div class="unit-consultation-mini-days" data-unit-calendar-mini-days></div>
                              </section>

                              <section class="unit-consultation-calendar-summary" aria-label="Resumen del día">
                                <h3>Resumen del día</h3>
                                <div><span class="is-total"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg> Total de citas</span><strong data-unit-calendar-summary="total">0</strong></div>
                                <div><span><i class="is-confirmed"></i> Confirmadas</span><strong data-unit-calendar-summary="confirmed">0</strong></div>
                                <div><span><i class="is-waiting"></i> En espera</span><strong data-unit-calendar-summary="waiting">0</strong></div>
                                <div><span><i class="is-in-progress"></i> En consulta</span><strong data-unit-calendar-summary="in-progress">0</strong></div>
                                <div><span><i class="is-completed"></i> Finalizadas</span><strong data-unit-calendar-summary="completed">0</strong></div>
                                <div><span><i class="is-cancelled"></i> Canceladas</span><strong data-unit-calendar-summary="cancelled">0</strong></div>
                                <a href="{{ route('unit.services.report', $contract) }}">
                                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h16M7 16h10M9 16V8h6v8M12 3v5"/></svg>
                                  Ver reporte del dia
                                </a>
                              </section>
                            </aside>
                          </div>

                          <footer class="unit-consultation-calendar-legend">
                            <div>
                              <span><i class="is-confirmed"></i> Confirmada</span>
                              <span><i class="is-waiting"></i> En espera</span>
                              <span><i class="is-in-progress"></i> En consulta</span>
                              <span><i class="is-completed"></i> Finalizada</span>
                              <span><i class="is-cancelled"></i> Cancelada</span>
                            </div>
                            <p><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg> <span data-agenda-hint>Selecciona una cita para consultar sus detalles.</span></p>
                          </footer>
                        </div>

                        <dialog class="unit-consultation-flow-dialog unit-consultation-appointment-dialog" data-unit-calendar-dialog aria-labelledby="unit-appointment-management-title">
                          <div class="unit-consultation-flow-shell">
                            <header class="unit-consultation-flow-header">
                              <span class="unit-consultation-flow-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg>
                              </span>
                              <div>
                                <h3 id="unit-appointment-management-title">Gestionar cita existente</h3>
                                <p>Consulta y administra los detalles de la cita</p>
                              </div>
                              <button type="button" class="unit-consultation-flow-close" data-unit-calendar-dialog-close aria-label="Cerrar" title="Cerrar">&times;</button>
                            </header>

                            <section class="unit-consultation-appointment-patient" aria-label="Paciente de la cita">
                              <span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                              <div>
                                <strong data-unit-calendar-dialog-field="patient"></strong>
                                <p><span data-unit-calendar-dialog-field="patient_sex"></span><i>|</i><span data-unit-calendar-dialog-field="patient_age"></span><i>|</i><span>CURP: <b data-unit-calendar-dialog-field="patient_curp"></b></span></p>
                                <p><span>Expediente: <b data-unit-calendar-dialog-field="patient_platform"></b></span><i>|</i><span>Tel: <b data-unit-calendar-dialog-field="patient_phone"></b></span></p>
                              </div>
                            </section>

                            <div class="unit-consultation-appointment-tabs" role="tablist" aria-label="Detalle de la cita">
                              <button type="button" class="is-active" role="tab" id="unit-appointment-information-tab" aria-selected="true" aria-controls="unit-appointment-information-panel" data-unit-calendar-dialog-tab="information">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l3 3v15H6z"/><path d="M15 3v4h4M9 12h6M9 16h6"/></svg>
                                Informaci&oacute;n
                              </button>
                              <button type="button" role="tab" id="unit-appointment-history-tab" aria-selected="false" aria-controls="unit-appointment-history-panel" data-unit-calendar-dialog-tab="history">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                Historial
                              </button>
                            </div>

                            <section id="unit-appointment-information-panel" role="tabpanel" aria-labelledby="unit-appointment-information-tab" data-unit-calendar-dialog-panel="information">
                              <dl class="unit-consultation-detail-list">
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l3 3v15H6z"/><path d="M15 3v4h4M9 11h6M9 15h6"/></svg>Folio</dt><dd data-unit-calendar-dialog-field="folio"></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path d="M6 20a6 6 0 0 1 12 0"/></svg>Tipo de consulta</dt><dd data-unit-calendar-dialog-field="modality"></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4v5a4 4 0 0 0 8 0V4"/><path d="M10 13v2a5 5 0 0 0 10 0v-2"/><circle cx="20" cy="10" r="2"/></svg>Especialidad</dt><dd data-unit-calendar-dialog-field="specialty"></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path d="M6 20a6 6 0 0 1 12 0"/></svg>M&eacute;dico</dt><dd><strong data-unit-calendar-dialog-field="doctor"></strong><small data-unit-calendar-dialog-field="doctor_license"></small></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h14v18H5z"/><path d="M9 3v18M12 12h.01"/></svg>Consultorio</dt><dd data-unit-calendar-dialog-field="room"></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg>Fecha y hora</dt><dd data-unit-calendar-dialog-field="date_time"></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>Estatus</dt><dd><span class="unit-consultation-status-chip" data-unit-calendar-dialog-field="status"></span></dd></div>
                                <div><dt><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4h10v17H7z"/><path d="M9 2h6v4H9zM10 11h4M10 15h4"/></svg>Notas</dt><dd data-unit-calendar-dialog-field="notes"></dd></div>
                              </dl>
                            </section>

                            <section class="unit-consultation-appointment-history" id="unit-appointment-history-panel" role="tabpanel" aria-labelledby="unit-appointment-history-tab" data-unit-calendar-dialog-panel="history" hidden>
                              <ol data-unit-calendar-dialog-history></ol>
                            </section>

                            <footer class="unit-consultation-appointment-footer">
                              <div class="unit-consultation-flow-actions">
                                <button type="button" class="is-primary" data-unit-calendar-edit>
                                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 20 4-1 10-10-3-3L5 16l-1 4Z"/><path d="m13 8 3 3"/></svg>
                                  Editar cita
                                </button>
                                <button type="button" data-unit-calendar-reschedule>
                                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg>
                                  Reprogramar
                                </button>
                                <button type="button" data-unit-calendar-reminder>
                                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 18-8-8 18-2-8-8-2Z"/><path d="m11 13 4-4"/></svg>
                                  Enviar recordatorio
                                </button>
                                <button type="button" class="is-danger-outline" data-unit-calendar-cancel>
                                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13"/></svg>
                                  Cancelar cita
                                </button>
                              </div>
                              <p class="unit-consultation-reminder-feedback" data-unit-calendar-reminder-feedback role="status" hidden></p>
                              <p class="unit-consultation-appointment-warning">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                                <span>Al cancelar la cita podr&aacute;s registrar el motivo de cancelaci&oacute;n.<small>Esta informaci&oacute;n quedar&aacute; en el historial del paciente.</small></span>
                              </p>
                            </footer>
                          </div>
                        </dialog>

                        <dialog class="unit-consultation-flow-dialog" data-unit-calendar-edit-dialog aria-labelledby="unit-appointment-edit-title">
                          <form method="post"
                                class="unit-consultation-flow-shell"
                                data-unit-calendar-edit-form
                                data-action-template="{{ route('unit.appointments.update', ['appointment' => '__appointment__']) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="unit" value="{{ $unit->id }}">
                            <input type="hidden" name="patient_id">
                            <input type="hidden" name="specialty">
                            <input type="hidden" name="modality">
                            <input type="hidden" name="duration">
                            <input type="hidden" name="reason">

                            <header class="unit-consultation-flow-header">
                              <span class="unit-consultation-flow-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/><path d="m9 16 5-5 2 2-5 5H9v-2Z"/></svg>
                              </span>
                              <div>
                                <h3 id="unit-appointment-edit-title" data-unit-calendar-edit-title>Editar cita</h3>
                                <p>Modifica la informaci&oacute;n de la cita seleccionada.</p>
                              </div>
                              <button type="button" class="unit-consultation-flow-close" data-unit-calendar-edit-close aria-label="Cerrar" title="Cerrar">&times;</button>
                            </header>

                            <div class="unit-consultation-form-grid">
                              <label><span>Fecha <b>*</b></span><input type="date" name="appointment_date" required></label>
                              <label><span>Hora <b>*</b></span><input type="time" name="appointment_time" step="1800" required></label>
                              <label>
                                <span>M&eacute;dico</span>
                                <select name="doctor_id">
                                  <option value="">Pendiente de asignaci&oacute;n</option>
                                  @foreach ($consultationCalendarDoctors as $calendarDoctor)
                                    <option value="{{ $calendarDoctor['id'] }}">{{ $calendarDoctor['name'] }}</option>
                                  @endforeach
                                </select>
                              </label>
                              <label>
                                <span>N&uacute;mero de consultorio <b>*</b></span>
                                <select name="procedure_area_id" required>
                                  @foreach ($consultationCalendarRooms->where('schedulable', true) as $calendarRoom)
                                    <option value="{{ $calendarRoom['id'] }}">{{ $calendarRoom['name'] }}</option>
                                  @endforeach
                                </select>
                              </label>
                              <label class="is-wide">
                                <span>Estatus <b>*</b></span>
                                <select name="status" required>
                                  <option value="scheduled">En espera</option>
                                  <option value="confirmed">Confirmada</option>
                                  <option value="in_progress">En consulta</option>
                                  <option value="completed">Finalizada</option>
                                </select>
                              </label>
                              <label class="is-wide">
                                <span>Notas</span>
                                <textarea name="notes" maxlength="500" rows="4" placeholder="Agrega indicaciones o comentarios para la cita."></textarea>
                              </label>
                            </div>

                            <footer class="unit-consultation-flow-actions">
                              <button type="button" class="is-secondary" data-unit-calendar-edit-close>Descartar cambios</button>
                              <button type="submit" class="is-primary">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h12l2 2v16H5z"/><path d="M8 3v6h8V3M9 16h6"/></svg>
                                Guardar cambios
                              </button>
                            </footer>
                          </form>
                        </dialog>

                        <dialog class="unit-consultation-flow-dialog unit-consultation-cancel-dialog" data-unit-calendar-cancel-dialog aria-labelledby="unit-appointment-cancel-title">
                          <form method="post"
                                class="unit-consultation-flow-shell"
                                data-unit-calendar-cancel-form
                                data-action-template="{{ route('unit.appointments.status', ['appointment' => '__appointment__']) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="unit" value="{{ $unit->id }}">
                            <input type="hidden" name="status" value="cancelled">

                            <header class="unit-consultation-flow-header is-centered">
                              <span class="unit-consultation-warning-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M12 3 2.8 20h18.4L12 3Z"/><path d="M12 9v5M12 17h.01"/></svg>
                              </span>
                              <button type="button" class="unit-consultation-flow-close" data-unit-calendar-cancel-close aria-label="Cerrar" title="Cerrar">&times;</button>
                              <h3 id="unit-appointment-cancel-title">&iquest;Deseas cancelar esta cita?</h3>
                              <p>Esta acci&oacute;n no se puede deshacer. El horario quedar&aacute; disponible para otros pacientes.</p>
                            </header>

                            <dl class="unit-consultation-cancel-summary">
                              <div><dt>Paciente</dt><dd data-unit-calendar-cancel-field="patient"></dd></div>
                              <div><dt>Fecha</dt><dd data-unit-calendar-cancel-field="date"></dd></div>
                              <div><dt>Hora</dt><dd data-unit-calendar-cancel-field="time"></dd></div>
                              <div><dt>Consultorio</dt><dd data-unit-calendar-cancel-field="room"></dd></div>
                              <div><dt>M&eacute;dico</dt><dd data-unit-calendar-cancel-field="doctor"></dd></div>
                            </dl>

                            <label class="unit-consultation-cancel-reason">
                              <span>Motivo de cancelaci&oacute;n <b>*</b></span>
                              <textarea name="notes" required maxlength="500" rows="4" placeholder="Escribe el motivo de la cancelaci&oacute;n..."></textarea>
                            </label>

                            <footer class="unit-consultation-flow-actions">
                              <button type="button" class="is-secondary" data-unit-calendar-cancel-close>Volver</button>
                              <button type="submit" class="is-danger">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13"/></svg>
                                Confirmar cancelaci&oacute;n
                              </button>
                            </footer>
                          </form>
                        </dialog>

                        <dialog class="unit-consultation-flow-dialog unit-consultation-new-dialog"
                                data-unit-calendar-new-dialog
                                aria-labelledby="unit-new-appointment-title"
                                @if ($errors->any() && old('patient_id')) data-open-on-load @endif>
                          <form method="post" action="{{ route('unit.appointments.store') }}" class="unit-consultation-flow-shell" data-unit-calendar-new-form>
                            @csrf
                            <input type="hidden" name="unit" value="{{ $unit->id }}">
                            <input type="hidden" name="patient_id" value="{{ old('patient_id') }}" data-unit-new-field="patient_id">

                            <header class="unit-consultation-flow-header">
                              <span class="unit-consultation-flow-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14M12 12v6M9 15h6"/></svg>
                              </span>
                              <div>
                                <h3 id="unit-new-appointment-title">Agendar nueva cita</h3>
                                <p>Completa la informaci&oacute;n para programar la cita del paciente.</p>
                              </div>
                              <button type="button" class="unit-consultation-flow-close" data-unit-calendar-new-close aria-label="Cerrar" title="Cerrar">&times;</button>
                            </header>

                            <p class="unit-consultation-flow-error" data-unit-new-error @if (! ($errors->any() && old('patient_id'))) hidden @endif>{{ $errors->first() }}</p>

                            <div class="unit-consultation-booking-layout" data-unit-new-reference-layout>
                              <div class="unit-consultation-booking-column is-main">
                                <section class="unit-consultation-booking-section is-patient">
                                  <header class="unit-consultation-booking-section-head">
                                    <span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                                    <h4>Paciente</h4>
                                  </header>
                                  <label class="unit-consultation-patient-search" data-unit-patient-autocomplete="search">
                                    <span>Buscar paciente</span>
                                    <span class="unit-consultation-search-control">
                                      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg>
                                      <input type="search"
                                             data-unit-new-patient-search
                                             role="combobox"
                                             aria-autocomplete="list"
                                             aria-haspopup="listbox"
                                             aria-expanded="false"
                                             aria-controls="unit-new-patient-results"
                                             autocomplete="off"
                                             placeholder="Nombre, CURP o expediente...">
                                    </span>
                                    <span class="unit-consultation-patient-results"
                                          id="unit-new-patient-results"
                                          data-unit-new-patient-results
                                          role="listbox"
                                          aria-label="Pacientes sugeridos"
                                          aria-live="polite"
                                          hidden></span>
                                  </label>
                                  <label class="unit-consultation-platform-field" data-unit-patient-autocomplete="platform">
                                    <span>N&uacute;mero de ID de la plataforma <b>*</b></span>
                                    <input type="text"
                                           name="platform_number"
                                           value="{{ old('platform_number') }}"
                                           data-unit-new-field="platform_number"
                                           data-unit-new-platform-number
                                           role="combobox"
                                           aria-autocomplete="list"
                                           aria-haspopup="listbox"
                                           aria-expanded="false"
                                           aria-controls="unit-new-platform-results"
                                           maxlength="80"
                                           autocomplete="off"
                                           placeholder="Ej. 100000001"
                                           required>
                                    <span class="unit-consultation-patient-results is-platform"
                                          id="unit-new-platform-results"
                                          data-unit-new-platform-results
                                          role="listbox"
                                          aria-label="Identificadores de plataforma sugeridos"
                                          aria-live="polite"
                                          hidden></span>
                                  </label>
                                  <div class="unit-consultation-selected-patient" data-unit-new-selected-patient hidden>
                                    <span class="unit-consultation-patient-avatar" data-unit-new-selected="patient_initials" aria-hidden="true"></span>
                                    <div><strong data-unit-new-selected="patient"></strong><small data-unit-new-selected="patient_meta"></small></div>
                                    <button type="button" data-unit-new-patient-clear aria-label="Cambiar paciente" title="Cambiar paciente">&times;</button>
                                  </div>
                                  <button type="button" class="unit-consultation-patient-details-toggle" data-unit-new-patient-details-toggle aria-expanded="false" hidden>
                                    Ver m&aacute;s detalles del paciente <span aria-hidden="true">&#8964;</span>
                                  </button>
                                  <dl class="unit-consultation-patient-details" data-unit-new-patient-details hidden>
                                    <div><dt>ID plataforma</dt><dd data-unit-new-patient-detail="platform_number"></dd></div>
                                    <div><dt>CURP</dt><dd data-unit-new-patient-detail="curp"></dd></div>
                                    <div><dt>NSS</dt><dd data-unit-new-patient-detail="nss"></dd></div>
                                    <div><dt>Contacto</dt><dd data-unit-new-patient-detail="contact"></dd></div>
                                  </dl>
                                </section>

                                <hr class="unit-consultation-booking-separator">

                                <section class="unit-consultation-booking-section is-consultation-data">
                                  <header class="unit-consultation-booking-section-head">
                                    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 4v5a4 4 0 0 0 8 0V4"/><path d="M10 13v2a5 5 0 0 0 10 0v-2"/><circle cx="20" cy="10" r="2"/><path d="M4 4h4M12 4h4"/></svg></span>
                                    <h4>Datos de la consulta</h4>
                                  </header>
                                  <div class="unit-consultation-field-label">Modalidad</div>
                                  <div class="unit-consultation-modality-options">
                                    <label>
                                      <input type="radio" name="modality" value="Presencial" @checked(old('modality', 'Presencial') === 'Presencial')>
                                      <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 21V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v16"/><path d="M8 7h3M8 11h3M8 15h3M15 21v-5h2v5"/></svg></span>
                                      <strong>Presencial</strong>
                                      <i aria-hidden="true"></i>
                                    </label>
                                    <label>
                                      <input type="radio" name="modality" value="Video llamada" @checked(old('modality') === 'Video llamada')>
                                      <span aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/></svg></span>
                                      <strong>Teleconsulta</strong>
                                      <i aria-hidden="true"></i>
                                    </label>
                                  </div>
                                  <div class="unit-consultation-details-grid">
                                    <label><span>Especialidad <b>*</b></span><select name="specialty" data-unit-new-field="specialty" required><option value="">Selecciona una especialidad</option>@foreach ($consultationRoomSpecialties as $consultationSpecialty)<option value="{{ $consultationSpecialty }}" @selected(old('specialty') === $consultationSpecialty)>{{ $consultationSpecialty }}</option>@endforeach</select></label>
                                    <label><span>Profesional de salud</span><select name="doctor_id" data-unit-new-field="doctor_id" data-old-value="{{ old('doctor_id') }}" disabled><option value="">Pendiente de asignaci&oacute;n</option></select></label>
                                    <label class="is-wide"><span>Consultorio <b>*</b></span><select name="procedure_area_id" data-unit-new-field="procedure_area_id" required><option value="">Selecciona un consultorio</option>@foreach ($consultationCalendarRooms->where('schedulable', true) as $calendarRoom)<option value="{{ $calendarRoom['id'] }}" @selected((string) old('procedure_area_id') === (string) $calendarRoom['id'])>{{ $calendarRoom['name'] }}</option>@endforeach</select></label>
                                    <label><span>Prioridad <b>*</b></span><select name="priority" data-unit-new-field="priority" required><option value="routine" @selected(old('priority', 'routine') === 'routine')>Rutina</option><option value="urgent" @selected(old('priority') === 'urgent')>Urgente</option></select></label>
                                    <label><span>Duraci&oacute;n <b>*</b></span><select name="duration" data-unit-new-field="duration" required>@foreach ([20, 30, 45, 60] as $duration)<option value="{{ $duration }}" @selected((int) old('duration', 30) === $duration)>{{ $duration }} minutos</option>@endforeach</select></label>
                                    <label class="is-wide"><span>Motivo de la consulta <b>*</b></span><textarea name="reason" data-unit-new-field="reason" maxlength="500" rows="2" required placeholder="Escribe brevemente el motivo de la cita">{{ old('reason') }}</textarea><small><span data-unit-new-counter="reason">{{ mb_strlen((string) old('reason')) }}</span>/500</small></label>
                                    <label class="is-wide"><span>Notas adicionales</span><textarea name="notes" maxlength="500" rows="2" placeholder="Indicaciones o informaci&oacute;n adicional...">{{ old('notes') }}</textarea><small><span data-unit-new-counter="notes">{{ mb_strlen((string) old('notes')) }}</span>/500</small></label>
                                  </div>
                                  <div class="unit-consultation-modality-info" data-unit-new-modality-info>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1.1-1.1"/></svg>
                                    <span></span>
                                  </div>
                                </section>
                              </div>

                              <aside class="unit-consultation-booking-column is-schedule" aria-label="Fecha, horario y confirmacion">
                                <section class="unit-consultation-booking-section is-date-time">
                                  <header class="unit-consultation-booking-section-head">
                                    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/></svg></span>
                                    <h4>Fecha y horario</h4>
                                  </header>
                                  <label class="unit-consultation-date-field"><span>Fecha de la cita <b>*</b></span><input type="date" name="appointment_date" data-unit-new-field="appointment_date" min="{{ now()->toDateString() }}" value="{{ old('appointment_date', now()->toDateString()) }}" required></label>
                                  <p class="unit-consultation-timezone">Hora de Ciudad de M&eacute;xico &middot; UTC-6</p>
                                  <div class="unit-consultation-booking-week" data-unit-new-week aria-label="D&iacute;as de la semana"></div>
                                  <div class="unit-consultation-slots-head"><span>Horarios disponibles</span><strong data-unit-new-slot-count>0 opciones</strong></div>
                                  <div class="unit-consultation-available-slots"><div data-unit-new-slots><p class="unit-consultation-no-slots">Selecciona especialidad, consultorio y fecha para consultar horarios.</p></div></div>
                                  <label class="unit-consultation-time-select"><span>Hora seleccionada</span><select name="appointment_time" data-unit-new-field="appointment_time" data-unit-new-time data-old-value="{{ old('appointment_time') }}" aria-required="true" tabindex="-1" disabled><option value="">Selecciona un horario disponible</option></select></label>
                                  <p class="unit-consultation-slot-legend">Los horarios tachados no est&aacute;n disponibles.</p>
                                </section>

                                <hr class="unit-consultation-booking-separator">

                                <section class="unit-consultation-booking-section is-confirmation">
                                  <header class="unit-consultation-booking-section-head">
                                    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg></span>
                                    <h4>Confirmaci&oacute;n al paciente</h4>
                                  </header>
                                  <fieldset class="unit-consultation-notifications">
                                    <legend class="unit-visually-hidden">Canales de confirmaci&oacute;n</legend>
                                    <label><input type="hidden" name="notify_email" value="0"><input type="checkbox" name="notify_email" value="1" @checked((bool) old('notify_email', true))><span>Enviar confirmaci&oacute;n por correo<small data-unit-new-notification-note>Incluye los datos de la consulta.</small></span></label>
                                    <label><input type="hidden" name="notify_sms" value="0"><input type="checkbox" name="notify_sms" value="1" @checked((bool) old('notify_sms', true))><span>Enviar confirmaci&oacute;n por SMS<small>Se utilizar&aacute; el tel&eacute;fono registrado.</small></span></label>
                                  </fieldset>
                                  <label class="unit-consultation-contact-field"><span>Correo electr&oacute;nico</span><input type="text" data-unit-new-contact-email readonly placeholder="Selecciona un paciente"></label>
                                  <p class="unit-consultation-contact-note">Se utilizar&aacute; &uacute;nicamente para esta cita.</p>
                                </section>
                              </aside>
                            </div>

                            <footer class="unit-consultation-booking-actions">
                              <div class="unit-consultation-booking-summary" aria-live="polite">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v17H5z"/><path d="M8 2v4M16 2v4M5 9h14"/><path d="m9 15 2 2 4-4"/></svg>
                                <div><strong data-unit-new-summary="primary">Elige una fecha y un horario</strong><small data-unit-new-summary="detail">Presencial &middot; 30 min</small></div>
                              </div>
                              <div class="unit-consultation-booking-action-buttons">
                                <button type="button" class="is-secondary" data-unit-new-reset>Limpiar</button>
                                <button type="submit" class="is-primary"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>Agendar cita</button>
                              </div>
                            </footer>
                          </form>
                        </dialog>
                      </section>
                    @elseif ($isNutritionService || $isChemotherapyService)
                      <section class="unit-nutrition-request-board"
                               data-unit-nutrition-requests
                               data-unit-request-board
                               data-request-service="{{ $isChemotherapyService ? 'chemotherapy' : 'nutrition' }}">
                        <div class="unit-nutrition-request-toolbar" data-unit-service-controls>
                          <div class="unit-nutrition-request-tabs"
                               role="tablist"
                               aria-label="Filtrar solicitudes de {{ $isChemotherapyService ? 'quimioterapia' : 'nutricion parenteral' }}">
                            <button type="button" class="is-active" data-unit-nutrition-filter="all" data-unit-request-filter="all" role="tab" aria-selected="true">Todos</button>
                            <button type="button" data-unit-nutrition-filter="pending" data-unit-request-filter="pending" role="tab" aria-selected="false">
                              Pendientes <span>{{ $nutritionRequestCounts->get('pending', 0) }}</span>
                            </button>
                            <button type="button" data-unit-request-filter="messages" role="tab" aria-selected="false">
                              Mensajería <span data-request-message-total>{{ $serviceProviderRequests->where('message_count', '>', 0)->count() }}</span>
                            </button>
                            <button type="button" data-unit-request-filter="adjustments" role="tab" aria-selected="false">
                              En ajuste <span data-request-adjustment-total>{{ $serviceProviderRequests->where('open_adjustment_count', '>', 0)->count() }}</span>
                            </button>
                            <button type="button" data-unit-nutrition-filter="preparing" data-unit-request-filter="preparing" role="tab" aria-selected="false">
                              En preparaci&oacute;n <span>{{ $nutritionRequestCounts->get('preparing', 0) }}</span>
                            </button>
                            <button type="button" data-unit-nutrition-filter="route" data-unit-request-filter="route" role="tab" aria-selected="false">
                              En ruta <span>{{ $nutritionRequestCounts->get('route', 0) }}</span>
                            </button>
                            <button type="button" data-unit-nutrition-filter="delivered" data-unit-request-filter="delivered" role="tab" aria-selected="false">
                              Entregadas <span>{{ $nutritionRequestCounts->get('delivered', 0) }}</span>
                            </button>
                            <button type="button" data-unit-nutrition-filter="history" data-unit-request-filter="history" role="tab" aria-selected="false">Historial</button>
                          </div>
                          @if ($isNutritionService)
                            <button type="button" class="unit-nutrition-new-request" data-unit-nutrition-open>
                              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                              Solicitud de mezcla
                            </button>
                          @else
                            <a class="unit-nutrition-new-request"
                               data-unit-chemotherapy-request
                               href="{{ route('operational.dashboard', [
                                 'area' => 'oncology',
                                 'section' => 'calendar',
                                 'oncology_track' => 'infusions',
                                 'unit' => $unit->id,
                                 'new_infusion' => 1,
                               ]) }}">
                              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                              Solicitud de mezcla
                            </a>
                          @endif
                        </div>

                        <div class="unit-nutrition-request-table-wrap" data-unit-service-content>
                          <table class="unit-native-table unit-nutrition-request-table" data-drsam-table-filter-empty>
                            <thead>
                              <tr>
                                <th>Tipo</th>
                                <th>ID mezcla</th>
                                <th>No. solicitud</th>
                                <th>Hospital</th>
                                <th>Paciente</th>
                                <th>Fecha y hora de solicitud</th>
                                <th>Fecha y hora programada de entrega</th>
                                <th>Estado operativo</th>
                                <th>Lote</th>
                                <th data-drsam-table-filter-skip-column>Ver</th>
                                <th data-drsam-table-filter-skip-column>Mensajes</th>
                                <th>Aprobaci&oacute;n</th>
                                <th data-drsam-table-filter-skip-column>Ajustes</th>
                              </tr>
                            </thead>
                            <tbody>
                              @forelse ($serviceProviderRequests as $nutritionRequest)
                                @php
                                  [$nutritionTypeLabel, $nutritionTypeClass] = $nutritionType($nutritionRequest);
                                  [$nutritionStatusLabel, $nutritionStatusClass] = $nutritionOperationalStatus($nutritionRequest);
                                  [$nutritionApprovalLabel, $nutritionApprovalClass] = $nutritionApprovalStatus($nutritionRequest);
                                  $nutritionCategory = $nutritionFilterCategory($nutritionRequest);
                                  $nutritionMixId = $providerPayloadValue(data_get($nutritionRequest->payload, 'mix_id')
                                    ?? data_get($nutritionRequest->payload, 'mixture_id')
                                    ?? data_get($nutritionRequest->payload, 'clinical_format.mix_id')
                                    ?? $nutritionRequest->id);
                                  $nutritionRequestNumber = $providerPayloadValue(data_get($nutritionRequest->payload, 'request_number')
                                    ?? data_get($nutritionRequest->payload, 'request_no')
                                    ?? $nutritionRequest->external_id
                                    ?? ($isChemotherapyService ? 'QT-' : 'NPT-').str_pad((string) $nutritionRequest->id, 4, '0', STR_PAD_LEFT));
                                  $nutritionLot = $providerPayloadValue(data_get($nutritionRequest->payload, 'lot')
                                    ?? data_get($nutritionRequest->payload, 'batch')
                                    ?? data_get($nutritionRequest->payload, 'remission.lot')
                                    ?? data_get($nutritionRequest->payload, 'remission.batch'));
                                  $nutritionHospital = $nutritionRequest->medicalUnit?->name ?? $unit->name;
                                  $nutritionRoute = route('operational.dashboard', [
                                    'area' => $isChemotherapyService ? 'oncology' : 'nursing',
                                    'section' => 'support',
                                    'unit' => $unit->id,
                                    'request' => $nutritionRequest->id,
                                  ]);
                                @endphp
                                <tr data-unit-nutrition-row data-unit-request-row data-category="{{ $nutritionCategory }}"
                                    data-interaction-request="{{ $nutritionRequest->id }}"
                                    data-interaction-url="{{ route('unit.requests.interactions.index', $nutritionRequest) }}"
                                    data-request-folio="{{ $nutritionRequestNumber }}"
                                    data-message-count="{{ $nutritionRequest->message_count ?? 0 }}"
                                    data-adjustment-count="{{ $nutritionRequest->open_adjustment_count ?? 0 }}">
                                  <td><span class="unit-consultation-chip is-type-{{ $nutritionTypeClass }}">{{ $nutritionTypeLabel }}</span></td>
                                  <td><strong>{{ $nutritionMixId }}</strong></td>
                                  <td><strong>{{ $nutritionRequestNumber }}</strong></td>
                                  <td data-drsam-table-filter-value="{{ $nutritionHospital }}"><strong>{{ $nutritionHospital }}</strong><small>{{ $unit->clues ?? $unit->code ?? 'Sin CLUES' }}</small></td>
                                  <td><strong>{{ $nutritionRequest->patient?->full_name ?? 'Sin paciente' }}</strong></td>
                                  <td>{{ $nutritionRequest->requested_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                  <td>{{ $nutritionRequest->required_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                  <td>
                                    <button type="button"
                                            class="unit-consultation-chip is-status-{{ $nutritionStatusClass }}"
                                            data-unit-nutrition-status="{{ $nutritionCategory }}">{{ $nutritionStatusLabel }}</button>
                                  </td>
                                  <td>{{ $nutritionLot }}</td>
                                  <td>
                                    <a class="unit-nutrition-request-view" href="{{ $nutritionRoute }}" aria-label="Ver solicitud {{ $nutritionRequestNumber }}">
                                      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/></svg>
                                      Ver
                                    </a>
                                  </td>
                                  <td>
                                    <div class="unit-request-message-actions">
                                      <button type="button" class="unit-request-message-button {{ $nutritionRequest->message_count ? 'has-messages' : '' }}" data-request-interaction-open="message" aria-haspopup="dialog" aria-label="Ver mensajes de {{ $nutritionRequestNumber }}" title="Ver mensajes">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9H13a8.5 8.5 0 0 1 8 8v.5Z"/><path d="M8 10h8M8 14h5"/></svg>
                                        <span data-request-message-count @if (!$nutritionRequest->message_count) hidden @endif>{{ $nutritionRequest->message_count ?? 0 }}</span>
                                      </button>
                                      <button type="button" class="unit-request-compose-button" data-request-interaction-open="message" data-request-compose aria-haspopup="dialog" aria-label="Escribir mensaje de {{ $nutritionRequestNumber }}" title="Escribir mensaje">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                      </button>
                                    </div>
                                  </td>
                                  <td><span class="unit-nutrition-approval is-{{ $nutritionApprovalClass }}"><i aria-hidden="true"></i>{{ $nutritionApprovalLabel }}</span></td>
                                  <td>
                                    <button type="button" class="unit-request-adjustment-button {{ $nutritionRequest->open_adjustment_count ? 'has-adjustments' : '' }}" data-request-interaction-open="adjustment" aria-haspopup="dialog" aria-label="Ver ajustes de {{ $nutritionRequestNumber }}">
                                      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 10h12v10H6zM9 10V7a3 3 0 0 1 6 0v3M12 14v2"/></svg>
                                      <span data-request-adjustment-label>{{ $nutritionRequest->open_adjustment_count ? 'En ajuste ('.$nutritionRequest->open_adjustment_count.')' : 'Sin ajustes' }}</span>
                                    </button>
                                  </td>
                                </tr>
                              @empty
                                <tr data-unit-nutrition-empty data-unit-request-empty>
                                  <td colspan="13">{{ $isChemotherapyService ? 'No se encontraron solicitudes de quimioterapia.' : 'No se encontraron solicitudes.' }}</td>
                                </tr>
                              @endforelse
                              @if ($serviceProviderRequests->isNotEmpty())
                                <tr data-unit-nutrition-no-results data-unit-request-no-results hidden><td colspan="13">No se encontraron solicitudes para este filtro.</td></tr>
                              @endif
                            </tbody>
                          </table>
                        </div>

                        @if ($isNutritionService)
                          <dialog class="unit-consultation-flow-dialog unit-nutrition-request-dialog"
                                  data-unit-nutrition-dialog
                                  aria-labelledby="unit-nutrition-request-title-{{ $contract->id }}"
                                  @if (old('request_context') === 'nutrition_mixture' && (string) old('service_contract_id') === (string) $contract->id) data-open-on-load @endif>
                            <form method="post" action="{{ route('unit.nutrition-requests.store') }}" class="unit-consultation-flow-shell">
                            @csrf
                            <input type="hidden" name="unit" value="{{ $unit->id }}">
                            <input type="hidden" name="service_contract_id" value="{{ $contract->id }}">
                            <input type="hidden" name="request_context" value="nutrition_mixture">

                            <header class="unit-consultation-flow-header">
                              <span class="unit-consultation-flow-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M8 2h8M9 2v6l-4 9a4 4 0 0 0 3.7 5h6.6A4 4 0 0 0 19 17l-4-9V2"/><path d="M8 14h8"/></svg>
                              </span>
                              <div>
                                <h3 id="unit-nutrition-request-title-{{ $contract->id }}">Solicitud de mezcla</h3>
                                <p>Nutrici&oacute;n Parenteral</p>
                              </div>
                              <button type="button" class="unit-consultation-flow-close" data-unit-nutrition-close aria-label="Cerrar" title="Cerrar">&times;</button>
                            </header>

                            <div class="unit-consultation-form-grid unit-nutrition-request-form-grid">
                              <label>
                                <span>Paciente <b>*</b></span>
                                <select name="patient_id" required>
                                  <option value="">Selecciona un paciente</option>
                                  @foreach ($consultationPatientCatalog as $nutritionPatient)
                                    <option value="{{ $nutritionPatient->id }}" @selected((string) old('patient_id') === (string) $nutritionPatient->id)>
                                      {{ $nutritionPatient->full_name }}{{ $nutritionPatient->platform_number ? ' - '.$nutritionPatient->platform_number : '' }}
                                    </option>
                                  @endforeach
                                </select>
                              </label>
                              <label>
                                <span>M&eacute;dico responsable <b>*</b></span>
                                <select name="doctor_id" required>
                                  <option value="">Selecciona un m&eacute;dico</option>
                                  @foreach ($unit->doctors->where('status', 'active') as $nutritionDoctor)
                                    <option value="{{ $nutritionDoctor->id }}" @selected((string) old('doctor_id') === (string) $nutritionDoctor->id)>
                                      {{ $nutritionDoctor->full_name }}{{ $nutritionDoctor->specialty ? ' - '.$nutritionDoctor->specialty : '' }}
                                    </option>
                                  @endforeach
                                </select>
                              </label>
                              <label><span>Servicio cl&iacute;nico <b>*</b></span><input name="clinical_service" value="{{ old('clinical_service', 'Nutricion clinica') }}" maxlength="180" required></label>
                              <label>
                                <span>Prioridad <b>*</b></span>
                                <select name="priority" required>
                                  <option value="routine" @selected(old('priority', 'routine') === 'routine')>Rutina</option>
                                  <option value="urgent" @selected(old('priority') === 'urgent')>Urgente</option>
                                </select>
                              </label>
                              <label><span>Fecha y hora de entrega <b>*</b></span><input type="datetime-local" name="delivery_at" min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('delivery_at', now()->addDay()->format('Y-m-d\TH:i')) }}" required></label>
                              <label>
                                <span>V&iacute;a de administraci&oacute;n <b>*</b></span>
                                <select name="route" required>
                                  <option value="Central" @selected(old('route', 'Central') === 'Central')>Central</option>
                                  <option value="Periferica" @selected(old('route') === 'Periferica')>Perif&eacute;rica</option>
                                </select>
                              </label>
                              <label>
                                <span>Tipo de NPT <b>*</b></span>
                                <select name="npt_type" required>
                                  <option value="Individualizada" @selected(old('npt_type', 'Individualizada') === 'Individualizada')>Individualizada</option>
                                  <option value="Tricamara" @selected(old('npt_type') === 'Tricamara')>Tric&aacute;mara</option>
                                  <option value="Pediatrica" @selected(old('npt_type') === 'Pediatrica')>Pedi&aacute;trica</option>
                                </select>
                              </label>
                              <label><span>Volumen total (ml) <b>*</b></span><input type="number" name="total_volume" min="0.01" max="100000" step="0.01" value="{{ old('total_volume') }}" required></label>
                              <label><span>Tiempo de infusi&oacute;n (h) <b>*</b></span><input type="number" name="infusion_hours" min="0.01" max="168" step="0.01" value="{{ old('infusion_hours', 24) }}" required></label>
                              <label class="is-wide"><span>Diagn&oacute;stico <b>*</b></span><textarea name="diagnosis" maxlength="2000" rows="3" required placeholder="Describe el diagn&oacute;stico cl&iacute;nico...">{{ old('diagnosis') }}</textarea></label>
                              <label class="is-wide"><span>Componentes de la mezcla</span><textarea name="components" maxlength="3000" rows="3" placeholder="Detalla amino&aacute;cidos, l&iacute;pidos, glucosa, electrolitos y otros componentes...">{{ old('components') }}</textarea></label>
                              <label class="is-wide"><span>Indicaciones y observaciones</span><textarea name="notes" maxlength="3000" rows="3" placeholder="Agrega indicaciones especiales para preparaci&oacute;n o entrega...">{{ old('notes') }}</textarea></label>
                            </div>

                            <footer class="unit-consultation-flow-actions">
                              <button type="button" class="is-secondary" data-unit-nutrition-close>Cancelar</button>
                              <button type="submit" class="is-primary">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h12l2 2v16H5z"/><path d="M8 3v6h8V3M9 16h6"/></svg>
                                Enviar solicitud
                              </button>
                            </footer>
                            </form>
                          </dialog>
                        @endif
                      </section>
                    @elseif ($serviceKey === 'medicamentos-importacion')
                      @include('unit.import-requests')
                    @else
                      <section class="unit-service-generic-board" data-unit-request-board>
                        <div class="unit-nutrition-request-toolbar" data-unit-service-controls>
                          <div class="unit-nutrition-request-tabs" role="tablist" aria-label="Filtrar solicitudes de {{ $serviceName }}">
                            <button type="button" class="is-active" data-unit-request-filter="all" role="tab" aria-selected="true">Todos</button>
                            <button type="button" data-unit-request-filter="pending" role="tab" aria-selected="false">
                              Pendientes <span>{{ $nutritionRequestCounts->get('pending', 0) }}</span>
                            </button>
                            <button type="button" data-unit-request-filter="preparing,route" role="tab" aria-selected="false">
                              En proceso <span>{{ $nutritionRequestCounts->get('preparing', 0) + $nutritionRequestCounts->get('route', 0) }}</span>
                            </button>
                            <button type="button" data-unit-request-filter="delivered" role="tab" aria-selected="false">
                              Completadas <span>{{ $nutritionRequestCounts->get('delivered', 0) }}</span>
                            </button>
                            <button type="button" data-unit-request-filter="history" role="tab" aria-selected="false">Historial</button>
                          </div>
                          <a class="unit-nutrition-new-request" href="{{ $operationHref }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M14 7l5 5-5 5"/></svg>
                            {{ $serviceActionLabel }}
                          </a>
                        </div>

                        <div class="unit-nutrition-request-table-wrap unit-service-generic-table-wrap" data-unit-service-content>
                          <table class="unit-native-table unit-service-generic-request-table" data-drsam-table-filter-empty>
                          <thead>
                            <tr>
                              <th>Solicitud</th>
                              <th>Tipo</th>
                              <th>Hospital</th>
                              <th>Paciente</th>
                              <th>Fecha y hora</th>
                              <th>Prioridad</th>
                              <th>Responsable</th>
                              <th>Estatus</th>
                              <th data-drsam-table-filter-skip-column>Ver</th>
                            </tr>
                          </thead>
                          <tbody>
                            @forelse ($serviceProviderRequests as $serviceProviderRequest)
                              @php
                                $genericCategory = $nutritionFilterCategory($serviceProviderRequest);
                                $genericFolio = $serviceProviderRequest->external_id
                                  ?? strtoupper(str($serviceKey)->limit(4, '')->toString()).'-'.str_pad((string) $serviceProviderRequest->id, 5, '0', STR_PAD_LEFT);
                                $genericType = $providerRequestTypeLabel($serviceProviderRequest);
                                [$genericPriorityLabel, $genericPriorityClass] = $providerRequestPriority($serviceProviderRequest);
                                [$genericStatusLabel, $genericStatusClass] = $nutritionOperationalStatus($serviceProviderRequest);
                                $genericHospital = $serviceProviderRequest->medicalUnit?->name ?? $unit->name;
                                $genericResponsible = data_get($serviceProviderRequest->payload, 'responsible_name')
                                  ?? $serviceProviderRequest->provider?->name
                                  ?? 'Sin responsable';
                                $genericRoute = route('operational.dashboard', [
                                  'area' => $operationArea,
                                  'section' => 'history',
                                  'unit' => $unit->id,
                                  'service' => $contract->service_id,
                                  'request' => $serviceProviderRequest->id,
                                ]);
                              @endphp
                              <tr data-unit-request-row data-category="{{ $genericCategory }}">
                                <td><strong>{{ $genericFolio }}</strong></td>
                                <td>{{ $genericType }}</td>
                                <td data-drsam-table-filter-value="{{ $genericHospital }}"><strong>{{ $genericHospital }}</strong><small>{{ $unit->clues ?? $unit->code ?? 'Sin CLUES' }}</small></td>
                                <td><strong>{{ $serviceProviderRequest->patient?->full_name ?? 'Paciente pendiente' }}</strong></td>
                                <td>{{ $serviceProviderRequest->requested_at?->format('d/m/Y H:i') ?? 'Sin fecha' }}</td>
                                <td><span class="unit-consultation-chip is-priority-{{ $genericPriorityClass }}">{{ $genericPriorityLabel }}</span></td>
                                <td>{{ $genericResponsible }}</td>
                                <td><span class="unit-consultation-chip is-status-{{ $genericStatusClass }}">{{ $genericStatusLabel }}</span></td>
                                <td><a class="unit-nutrition-request-view" href="{{ $genericRoute }}" aria-label="Ver solicitud {{ $genericFolio }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/></svg>Ver</a></td>
                              </tr>
                            @empty
                              <tr data-unit-request-empty><td colspan="9">No se encontraron solicitudes para {{ $serviceName }}.</td></tr>
                            @endforelse
                            @if ($serviceProviderRequests->isNotEmpty())
                              <tr data-unit-request-no-results hidden><td colspan="9">No se encontraron solicitudes para este filtro.</td></tr>
                            @endif
                          </tbody>
                        </table>
                        </div>
                      </section>
                    @endif
                  </div>

                  @if ($isConsultationService)
                    @include('unit.consultation.rooms')
                    @include('unit.consultation.directories')
                    @include('unit.consultation.prescriptions')
                    @include('unit.consultation.home')
                  @else
                  <div class="unit-service-operation-view"
                       data-unit-service-operation
                       data-operation-url="{{ $operationHref }}"
                       hidden>
                    <div class="unit-service-operation-live">
                      <span><i aria-hidden="true"></i> Operacion en tiempo real</span>
                      <div>
                        <small>Actualizado {{ now()->format('d/m/Y H:i') }}</small>
                        <a href="{{ $operationHref }}">Abrir modulo operativo</a>
                      </div>
                    </div>

                    <div class="unit-service-operation-metrics" aria-label="Resumen operativo de {{ $serviceName }}">
                      <article class="is-today">
                        <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9 11h6M9 15h4"/><path d="M5 4h14v17H5z"/><path d="M9 4V2M15 4V2"/></svg></span>
                        <div><small>Solicitudes hoy</small><strong>{{ $operationToday }}</strong><em>{{ $operationTotal }} registradas</em></div>
                      </article>
                      <article class="is-process">
                        <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg></span>
                        <div><small>En proceso</small><strong>{{ $operationInProcess }}</strong><em>{{ $operationPercentage($operationInProcess) }}</em></div>
                      </article>
                      <article class="is-completed">
                        <span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg></span>
                        <div><small>Completadas</small><strong>{{ $operationCompleted }}</strong><em>{{ $operationPercentage($operationCompleted) }}</em></div>
                      </article>
                      <article class="is-pending">
                        <span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                        <div><small>Pendientes</small><strong>{{ $operationPending }}</strong><em>{{ $operationPercentage($operationPending) }}</em></div>
                      </article>
                      <article class="is-average">
                        <span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M9 2h6M12 5v3M12 13l3-2"/></svg></span>
                        <div><small>Tiempo promedio</small><strong>{{ $averageTimeLabel }}</strong><em>Casos completados</em></div>
                      </article>
                    </div>

                    <div class="unit-service-operation-filters" data-unit-operation-filters>
                      <label>Fecha
                        <input type="date" data-unit-operation-filter="date">
                      </label>
                      <label>Hospital
                        <select data-unit-operation-filter="hospital">
                          <option value="">Todos</option>
                          <option value="{{ $unit->name }}">{{ $unit->name }}</option>
                        </select>
                      </label>
                      <label>Tipo de solicitud
                        <select data-unit-operation-filter="type">
                          <option value="">Todos</option>
                          @foreach ($operationTypeOptions as $operationTypeOption)
                            <option value="{{ $operationTypeOption }}">{{ $operationTypeOption }}</option>
                          @endforeach
                        </select>
                      </label>
                      <label>Prioridad
                        <select data-unit-operation-filter="priority">
                          <option value="">Todas</option>
                          @foreach ($operationPriorityOptions as $operationPriorityOption)
                            <option value="{{ $operationPriorityOption }}">{{ $operationPriorityOption }}</option>
                          @endforeach
                        </select>
                      </label>
                      <label>Estatus
                        <select data-unit-operation-filter="status">
                          <option value="">Todos</option>
                          @foreach ($operationStatusOptions as $operationStatusOption)
                            <option value="{{ $operationStatusOption }}">{{ $operationStatusOption }}</option>
                          @endforeach
                        </select>
                      </label>
                      <label class="unit-service-operation-search">Buscar solicitud
                        <span>
                          <input type="search" placeholder="Folio, paciente o responsable..." data-unit-operation-filter="search">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                        </span>
                      </label>
                    </div>

                    <div class="unit-native-table-scroll">
                    @if ($usesMixtureTable)
                      @php
                        $mixtureRequests = $serviceProviderRequests;
                        $mixtureRouteArea = ($isChemotherapyService || $isCentralMixturesService) ? 'oncology' : 'nursing';
                        $mixtureEmptyMessage = match (true) {
                          $isChemotherapyService => 'Sin solicitudes de quimioterapia registradas.',
                          $isCentralMixturesService => 'Sin solicitudes de mezclas registradas.',
                          default => 'Sin solicitudes de nutricion parenteral registradas.',
                        };
                      @endphp
                      <table class="unit-native-table unit-nutrition-table">
                        <thead>
                          <tr>
                            <th>Tipo</th>
                            <th>ID mezcla</th>
                            <th>No. solicitud</th>
                            <th>Hospital</th>
                            <th>Paciente</th>
                            <th>Fecha y hora de solicitud</th>
                            <th>Fecha y hora programada de entrega</th>
                            <th>Estado operativo</th>
                            <th>Remision</th>
                            <th>Lote</th>
                            <th>Ver</th>
                          </tr>
                        </thead>
                        <tbody>
                          @forelse ($mixtureRequests as $mixtureRequest)
                            @php
                              [$mixtureTypeLabel, $mixtureTypeClass] = $nutritionType($mixtureRequest);
                              [$mixturePriorityLabel, $mixturePriorityClass] = $providerRequestPriority($mixtureRequest);
                              [$mixtureStatusLabel, $mixtureStatusClass] = $nutritionOperationalStatus($mixtureRequest);
                              $mixId = $providerPayloadValue(data_get($mixtureRequest->payload, 'mix_id')
                                  ?? data_get($mixtureRequest->payload, 'mixture_id')
                                  ?? data_get($mixtureRequest->payload, 'clinical_format.mix_id')
                                  ?? $mixtureRequest->id);
                              $requestNumber = $providerPayloadValue(data_get($mixtureRequest->payload, 'request_number')
                                  ?? data_get($mixtureRequest->payload, 'request_no')
                                  ?? $mixtureRequest->external_id
                                  ?? ($isChemotherapyService ? 'QT-' : 'NPT-').str_pad((string) $mixtureRequest->id, 4, '0', STR_PAD_LEFT));
                              $remission = $providerPayloadValue(data_get($mixtureRequest->payload, 'remission')
                                  ?? data_get($mixtureRequest->payload, 'delivery_remission')
                                  ?? data_get($mixtureRequest->payload, 'remission_number'));
                              $lot = $providerPayloadValue(data_get($mixtureRequest->payload, 'lot')
                                  ?? data_get($mixtureRequest->payload, 'batch')
                                  ?? data_get($mixtureRequest->payload, 'remission.lot')
                                  ?? data_get($mixtureRequest->payload, 'remission.batch'));
                              $mixtureRoute = route('operational.dashboard', ['area' => $mixtureRouteArea, 'section' => 'support', 'unit' => $unit->id, 'request' => $mixtureRequest->id]);
                              $mixtureHospital = $mixtureRequest->medicalUnit?->name ?? $unit->name;
                            @endphp
                            <tr data-unit-operation-row
                                data-date="{{ $mixtureRequest->requested_at?->format('Y-m-d') }}"
                                data-hospital="{{ $mixtureHospital }}"
                                data-type="{{ $mixtureTypeLabel }}"
                                data-priority="{{ $mixturePriorityLabel }}"
                                data-status="{{ $mixtureStatusLabel }}"
                                data-search="{{ collect([$mixId, $requestNumber, $mixtureRequest->patient?->full_name, $mixtureRequest->provider?->name, $remission, $lot])->filter()->implode(' ') }}">
                              <td><span class="unit-consultation-chip is-type-{{ $mixtureTypeClass }}">{{ $mixtureTypeLabel }}</span></td>
                              <td>{{ $mixId }}</td>
                              <td>{{ $requestNumber }}</td>
                              <td>{{ $mixtureHospital }}</td>
                              <td>{{ $mixtureRequest->patient?->full_name ?? 'Sin paciente' }}</td>
                              <td>{{ $mixtureRequest->requested_at?->format('Y-m-d H:i') ?? '-' }}</td>
                              <td>{{ $mixtureRequest->required_at?->format('Y-m-d H:i') ?? '-' }}</td>
                              <td><button type="button" class="unit-consultation-chip is-status-{{ $mixtureStatusClass }}" data-unit-status-filter="{{ $mixtureStatusLabel }}">{{ $mixtureStatusLabel }}</button></td>
                              <td>{{ $remission }}</td>
                              <td>{{ $lot }}</td>
                              <td><a class="unit-nutrition-view-link" href="{{ $mixtureRoute }}">Ver</a></td>
                            </tr>
                          @empty
                            <tr data-unit-operation-empty><td colspan="11" class="unit-native-empty">{{ $mixtureEmptyMessage }}</td></tr>
                          @endforelse
                          @if ($mixtureRequests->isNotEmpty())
                            <tr data-unit-operation-no-results hidden><td colspan="11" class="unit-native-empty">No hay solicitudes que coincidan con los filtros.</td></tr>
                          @endif
                        </tbody>
                      </table>
                    @else
                      <table class="unit-native-table unit-consultation-table unit-service-generic-operation-table">
                        <thead>
                          <tr>
                            <th>Folio</th>
                            <th>Fecha y hora</th>
                            <th>Paciente</th>
                            <th>Hospital</th>
                            <th>Tipo de solicitud</th>
                            <th>Prioridad</th>
                            <th>Responsable</th>
                            <th>Estatus</th>
                            <th>Ultima actualizacion</th>
                            <th>Acciones</th>
                          </tr>
                        </thead>
                        <tbody>
                          @forelse ($serviceProviderRequests as $serviceProviderRequest)
                            @php
                              $genericFolio = $serviceProviderRequest->external_id
                                ?? strtoupper(str($serviceKey)->limit(4, '')->toString()).'-'.str_pad((string) $serviceProviderRequest->id, 5, '0', STR_PAD_LEFT);
                              $genericType = $providerRequestTypeLabel($serviceProviderRequest);
                              [$genericPriorityLabel, $genericPriorityClass] = $providerRequestPriority($serviceProviderRequest);
                              [$genericStatusLabel, $genericStatusClass] = $nutritionOperationalStatus($serviceProviderRequest);
                              $genericHospital = $serviceProviderRequest->medicalUnit?->name ?? $unit->name;
                              $genericResponsible = data_get($serviceProviderRequest->payload, 'responsible_name')
                                ?? $serviceProviderRequest->provider?->name
                                ?? 'Sin responsable';
                              $genericRoute = route('operational.dashboard', [
                                'area' => $operationArea,
                                'section' => 'history',
                                'unit' => $unit->id,
                                'service' => $contract->service_id,
                                'request' => $serviceProviderRequest->id,
                              ]);
                            @endphp
                            <tr data-unit-operation-row
                                data-date="{{ $serviceProviderRequest->requested_at?->format('Y-m-d') }}"
                                data-hospital="{{ $genericHospital }}"
                                data-type="{{ $genericType }}"
                                data-priority="{{ $genericPriorityLabel }}"
                                data-status="{{ $genericStatusLabel }}"
                                data-search="{{ collect([$genericFolio, $serviceProviderRequest->patient?->full_name, $genericResponsible, $genericType])->filter()->implode(' ') }}">
                              <td><strong class="unit-consultation-folio">{{ $genericFolio }}</strong></td>
                              <td>{{ $serviceProviderRequest->requested_at?->format('d/m/Y H:i') ?? 'Sin fecha' }}</td>
                              <td><strong>{{ $serviceProviderRequest->patient?->full_name ?? 'Paciente pendiente' }}</strong></td>
                              <td><strong>{{ $genericHospital }}</strong></td>
                              <td>{{ $genericType }}</td>
                              <td><span class="unit-consultation-chip is-priority-{{ $genericPriorityClass }}">{{ $genericPriorityLabel }}</span></td>
                              <td>{{ $genericResponsible }}</td>
                              <td><button type="button" class="unit-consultation-chip is-status-{{ $genericStatusClass }}" data-unit-status-filter="{{ $genericStatusLabel }}">{{ $genericStatusLabel }}</button></td>
                              <td>{{ $serviceProviderRequest->updated_at?->format('d/m/Y H:i') ?? 'Sin actualizacion' }}</td>
                              <td><div class="unit-consultation-actions"><a href="{{ $genericRoute }}">Ver</a><a href="{{ $genericRoute }}">Actualizar</a></div></td>
                            </tr>
                          @empty
                            <tr data-unit-operation-empty><td colspan="10" class="unit-native-empty">Sin solicitudes registradas para {{ $serviceName }}.</td></tr>
                          @endforelse
                          @if ($serviceProviderRequests->isNotEmpty())
                            <tr data-unit-operation-no-results hidden><td colspan="10" class="unit-native-empty">No hay solicitudes que coincidan con los filtros.</td></tr>
                          @endif
                        </tbody>
                      </table>
                    @endif
                  </div>
                    <footer class="unit-service-operation-footer">
                      <span>Mostrando <strong data-unit-operation-visible-count>{{ $operationTotal }}</strong> de {{ $operationTotal }} solicitudes</span>
                      <span>La informacion corresponde al estado actual del servicio.</span>
                    </footer>
                  </div>
                  @endif
                </section>
              @endforeach
            </div>
          @else
            <section class="unit-service-heading">
              <div>
                <h1>Servicios integrales<span aria-hidden="true">.</span></h1>
                <p>Sin servicios habilitados para esta unidad.</p>
              </div>
            </section>
          @endif
        </div>

        @foreach ($unitServiceContracts as $contract)
          @php
            $catalogServiceName = $contract->service?->name ?? 'Servicio sin nombre';
            $catalogProvider = data_get($contract->metadata, 'provider', 'Operacion clinica');
            $catalogKey = $contract->service?->code ?? str($catalogServiceName)->slug();
          @endphp
          <dialog class="unit-service-catalog-dialog" data-service-catalog-dialog="{{ $contract->id }}">
            <header><div><h2>Catalogo de productos/Servicios</h2><p>{{ $catalogServiceName }} - {{ $catalogProvider }}</p></div><button type="button" data-close-service-catalog>Cerrar</button></header>
            <div class="unit-service-catalog-facts">
              <article><small>Servicio</small><strong>{{ $catalogServiceName }}</strong></article>
              <article><small>Proveedor</small><strong>{{ $catalogProvider }}</strong></article>
              <article><small>Elementos habilitados</small><strong>1</strong></article>
            </div>
            <div class="unit-service-catalog-scroll">
              <table>
                <thead><tr><th>Clave</th><th>Producto / servicio</th><th>Tipo</th><th>Proveedor</th><th>Detalle</th><th>Estatus</th></tr></thead>
                <tbody><tr><td>{{ $catalogKey }}</td><td><strong>{{ $catalogServiceName }}</strong><small>{{ $contract->service?->specialty ?? 'Servicio general' }}</small></td><td>{{ $contract->service?->category ?? 'Sin categoria' }}</td><td>{{ $catalogProvider }}</td><td>Vigencia {{ $contract->starts_at?->format('d/m/Y') ?? 'sin inicio' }} - {{ $contract->ends_at?->format('d/m/Y') ?? 'sin vencimiento' }}</td><td><span class="unit-native-status">{{ $statusText($contract->status) }}</span></td></tr></tbody>
              </table>
            </div>
          </dialog>
        @endforeach
        <script>
          (() => {
            const root = document.querySelector('[data-unit-service-dashboard]');
            if (root) {
              const serviceSelect = root.querySelector('[data-unit-service-select]');
              const panels = [...root.querySelectorAll('[data-unit-service-panel]')];
              const serviceCatalogSearch = root.querySelector('[data-unit-service-catalog-search]');
              const serviceCatalogRows = [...root.querySelectorAll('[data-unit-service-catalog-row]')];
              const consultationTabs = [...root.querySelectorAll('[data-unit-consultation-tab]')];
              const consultationViews = [...root.querySelectorAll('[data-unit-consultation-view]')];
              const consultationCalendar = root.querySelector('[data-unit-consultation-calendar]');
              const consultationRoomsWorkspace = root.querySelector('[data-unit-consultation-rooms]');
              const consultationCalendarRooms = @json($consultationCalendarRooms);
              const consultationCalendarPatients = @json($consultationCalendarPatients);
              const consultationCalendarDoctors = @json($consultationCalendarDoctors);
              const consultationCalendarAppointments = @json($consultationCalendarAppointments);
              const normalize = (value) => (value || '')
                .toString()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .trim()
                .toLowerCase();
              root.querySelectorAll('[data-ce-directory]').forEach((directory) => {
                const search = directory.querySelector('[data-ce-search]');
                const items = [...directory.querySelectorAll('[data-ce-item]')].map((row) => ({
                  row, text: normalize(row.textContent + ' ' + (row.dataset.record || '')).replace(/\s+/g, ' '),
                }));
                const filters = [...directory.querySelectorAll('[data-ce-filter]')];
                const options = directory.querySelector('[data-ce-options]');
                const count = directory.querySelector('[data-ce-count]');
                const more = directory.querySelector('[data-ce-more]');
                const empty = directory.querySelector('[data-ce-empty]');
                const pageSize = more ? 5 : Infinity;
                let limit = pageSize;

                const update = (previousLimit = 0) => {
                  const terms = normalize(search.value).split(/\s+/);
                  const active = filters.filter((filter) => filter.value);
                  let matches = 0;
                  for (const { row, text } of items) {
                    const match = terms.every((term) => text.includes(term))
                      && active.every((filter) => row.dataset[filter.dataset.ceFilter] === filter.value);
                    if (match) matches++;
                    row.hidden = !match || matches > limit;
                    if (previousLimit && match && matches === previousLimit + 1) {
                      row.querySelector('a')?.focus({ preventScroll: true });
                    }
                  }
                  if (more) more.hidden = matches <= limit;
                  if (count) {
                    count.hidden = !active.length;
                    count.textContent = active.length;
                  }
                  empty.hidden = matches > 0;
                  if (items.length && !matches) empty.textContent = 'No se encontraron coincidencias.';
                };
                const filterItems = () => { limit = pageSize; update(); };
                search.addEventListener('input', filterItems);
                filters.forEach((filter) => filter.addEventListener('change', filterItems));
                directory.querySelector('[data-ce-filters]')?.addEventListener('click', (event) => {
                  options.hidden = !options.hidden;
                  event.currentTarget.setAttribute('aria-expanded', String(!options.hidden));
                });
                directory.querySelector('[data-ce-reset]')?.addEventListener('click', () => {
                  filters.forEach((filter) => { filter.value = ''; });
                  filterItems();
                });
                more?.addEventListener('click', () => {
                  limit += pageSize;
                  update(limit - pageSize);
                });
                update();
              });
              root.querySelectorAll('[data-rx-directory]').forEach((directory) => {
                const controls = directory.querySelector('[data-rx-filters]');
                const table = directory.querySelector('.ce-rx-list');
                const { search, doctor, medication, status, from, to } = controls.elements;
                const count = directory.querySelector('[data-rx-count]');
                const empty = directory.querySelector('[data-rx-empty]');
                const items = [...directory.querySelectorAll('[data-rx-row]')].map(row => ({
                  row,
                  text: normalize(row.dataset.search),
                  medications: [...row.querySelectorAll('[data-drsam-table-filter-item]')].map(item => normalize(item.dataset.drsamTableFilterItem)),
                }));

                const update = () => {
                  const terms = normalize(search.value).split(/\s+/);
                  const drug = normalize(medication.value);
                  const invalidRange = from.value && to.value && from.value > to.value;
                  from.max = to.value;
                  to.min = from.value;
                  let visible = 0;
                  for (const { row, text, medications } of items) {
                    const data = row.dataset;
                    row.hidden = !terms.every(term => text.includes(term))
                      || (doctor.value && data.doctor !== doctor.value)
                      || (drug && !medications.includes(drug))
                      || (status.value && data.status !== status.value)
                      || (from.value && (!data.date || data.date < from.value))
                      || (to.value && (!data.date || data.date > to.value));
                    if (!row.hidden && !row.classList.contains('drsam-table-filter-hidden')) visible++;
                  }
                  count.textContent = visible;
                  empty.hidden = visible > 0;
                  if (items.length) empty.textContent = invalidRange
                    ? 'La fecha de inicio debe ser anterior o igual a la fecha final.'
                    : 'No hay recetas que coincidan con los filtros.';
                };
                table.addEventListener('drsam:filtered', update);
                controls.addEventListener('input', update);
                controls.addEventListener('submit', event => event.preventDefault());
                controls.addEventListener('reset', () => {
                  table.dispatchEvent(new Event('drsam:reset-filters'));
                  directory.querySelectorAll('details[open]').forEach(details => { details.open = false; });
                  requestAnimationFrame(update);
                });
                update();
              });
              const applyFilters = (operation) => {
                const filters = Object.fromEntries(
                  [...operation.querySelectorAll('[data-unit-operation-filter]')]
                    .map((input) => [input.dataset.unitOperationFilter, normalize(input.value)])
                );
                const rows = [...operation.querySelectorAll('[data-unit-operation-row]')];
                let visible = 0;

                rows.forEach((row) => {
                  const matches = ['date', 'hospital', 'type', 'priority', 'status'].every((key) => (
                    !filters[key] || normalize(row.dataset[key]) === filters[key]
                  )) && (!filters.search || normalize(row.dataset.search).includes(filters.search));
                  row.hidden = !matches;
                  if (matches) visible += 1;
                });

                const noResults = operation.querySelector('[data-unit-operation-no-results]');
                if (noResults) noResults.hidden = visible !== 0;
                const count = operation.querySelector('[data-unit-operation-visible-count]');
                if (count) count.textContent = visible;

                const extraCount = operation.querySelector('[data-unit-operation-filter-count]');
                if (extraCount) {
                  const active = ['hospital', 'type', 'priority', 'status'].filter((key) => filters[key]).length;
                  extraCount.textContent = active;
                  extraCount.hidden = !active;
                  operation.querySelector('[data-unit-operation-clear]').hidden = !Object.values(filters).some(Boolean);
                  operation.querySelector('[data-unit-operation-date]').textContent = filters.date
                    ? filters.date.split('-').reverse().join('/') : 'Fecha';
                }
              };
              const initializeConsultationCalendar = () => {
                if (!consultationCalendar) return;

                const stage = consultationCalendar.querySelector('[data-unit-calendar-stage]');
                const dateInput = consultationCalendar.querySelector('[data-unit-calendar-date]');
                const specialtyInput = consultationCalendar.querySelector('[data-unit-calendar-specialty]');
                const roomInput = consultationCalendar.querySelector('[data-unit-calendar-room]');
                const roomOptions = [...roomInput.querySelectorAll('[data-room-option]')];
                const allRooms = roomInput.querySelector('[data-room-all]');
                const summaryToggle = consultationCalendar.querySelector('[data-agenda-summary-toggle]');
                const summary = consultationCalendar.querySelector('.unit-consultation-calendar-aside');
                const miniLabel = consultationCalendar.querySelector('[data-unit-calendar-mini-label]');
                const miniDays = consultationCalendar.querySelector('[data-unit-calendar-mini-days]');
                const dialog = consultationCalendar.querySelector('[data-unit-calendar-dialog]');
                const editDialog = consultationCalendar.querySelector('[data-unit-calendar-edit-dialog]');
                const cancelDialog = consultationCalendar.querySelector('[data-unit-calendar-cancel-dialog]');
                const newDialog = consultationCalendar.querySelector('[data-unit-calendar-new-dialog]');
                const appointmentDialogTabs = [...(dialog?.querySelectorAll('[data-unit-calendar-dialog-tab]') || [])];
                const appointmentDialogPanels = [...(dialog?.querySelectorAll('[data-unit-calendar-dialog-panel]') || [])];
                const appointmentHistory = dialog?.querySelector('[data-unit-calendar-dialog-history]');
                const reminderFeedback = dialog?.querySelector('[data-unit-calendar-reminder-feedback]');
                const editForm = editDialog?.querySelector('[data-unit-calendar-edit-form]');
                const cancelForm = cancelDialog?.querySelector('[data-unit-calendar-cancel-form]');
                const newForm = newDialog?.querySelector('[data-unit-calendar-new-form]');
                const newAppointmentButton = root.querySelector('[data-unit-calendar-new]');
                const dialogHost = consultationCalendar.closest('[data-unit-consultation-panel]');
                [dialog, editDialog, cancelDialog, newDialog].forEach((modal) => {
                  if (modal && dialogHost) dialogHost.append(modal);
                });
                const parseDate = (value) => {
                  const [year, month, day] = value.split('-').map(Number);
                  return new Date(year, month - 1, day);
                };
                const dateKey = (date) => [
                  date.getFullYear(),
                  String(date.getMonth() + 1).padStart(2, '0'),
                  String(date.getDate()).padStart(2, '0'),
                ].join('-');
                const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (character) => ({
                  '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
                }[character]));
                const state = {
                  mode: 'day',
                  date: consultationCalendar.dataset.defaultDate,
                  miniDate: parseDate(consultationCalendar.dataset.defaultDate),
                  roomIds: null,
                  showSummary: null,
                };
                const statusLabels = {
                  confirmed: 'Confirmada',
                  waiting: 'En espera',
                  'in-progress': 'En consulta',
                  completed: 'Finalizada',
                  cancelled: 'Cancelada',
                };
                const eventStatusLabels = {
                  scheduled: 'En espera',
                  confirmed: 'Confirmada',
                  in_progress: 'En consulta',
                  completed: 'Finalizada',
                  cancelled: 'Cancelada',
                  no_show: 'No asisti\u00f3',
                };
                const filteredAppointments = () => consultationCalendarAppointments.filter((appointment) => (
                  (!specialtyInput.value || appointment.specialty === specialtyInput.value)
                  && (!state.roomIds || state.roomIds.has(appointment.room_id))
                ));
                const appointmentsForDate = (value) => filteredAppointments()
                  .filter((appointment) => appointment.date === value)
                  .sort((left, right) => left.time.localeCompare(right.time));
                const updateRoomSelection = () => {
                  const selected = roomOptions.filter(option => option.checked);
                  const isAll = selected.length === roomOptions.length;
                  state.roomIds = isAll ? null : new Set(selected.map(option => option.value));
                  if (allRooms) {
                    allRooms.checked = isAll;
                    allRooms.indeterminate = !isAll && selected.length > 0;
                  }
                  const count = roomInput.querySelector('[data-room-count]');
                  count.textContent = selected.length === 1
                    ? 'Consultorio ' + roomById(selected[0].value).number
                    : selected.length ? selected.length + ' consultorios' : 'Elegir consultorios';
                };
                const visibleRooms = (appointments) => {
                  const assigned = new Set(appointments.map(appointment => appointment.room_id));
                  const rooms = consultationCalendarRooms.filter(room => room.registered
                    && (!state.roomIds || state.roomIds.has(room.id))
                    && (!specialtyInput.value || room.specialty === specialtyInput.value || assigned.has(room.id))
                  );
                  if (assigned.has('unassigned')) {
                    rooms.push({ id: 'unassigned', number: 'Sin asignar', specialty: 'Sin consultorio', schedulable: false });
                  }
                  return rooms;
                };
                const timeToMinutes = (time) => {
                  const [hours, minutes] = time.split(':').map(Number);
                  return (hours * 60) + minutes;
                };
                const slotFor = (time) => Math.floor(timeToMinutes(time) / 30) * 30;
                const formatTime = (minutes) => `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
                const calendarSlots = () => {
                  const appointments = filteredAppointments();
                  const firstAppointment = appointments.length ? Math.min(...appointments.map((appointment) => slotFor(appointment.time))) : 8 * 60;
                  const lastAppointment = appointments.length ? Math.max(...appointments.map((appointment) => slotFor(appointment.ends_at || appointment.time))) : 15 * 60;
                  const start = Math.min(8 * 60, firstAppointment);
                  const end = Math.max(15 * 60, lastAppointment);
                  const slots = [];
                  for (let cursor = start; cursor <= end; cursor += 30) slots.push(cursor);
                  return slots;
                };
                const appointmentButton = (appointment, compact = false) => `
                  <button type="button"
                          class="unit-consultation-calendar-event is-${escapeHtml(appointment.status)}${compact ? ' is-compact' : ''}${compact && appointment.room_number ? ' has-room-number' : ''}"
                          title="${escapeHtml([appointment.time, appointment.patient, appointment.reason, appointment.status_label].join(' · '))}"
                          aria-label="${escapeHtml([appointment.time, appointment.patient, appointment.status_label, appointment.room_number].filter(Boolean).join(', '))}"
                          data-unit-calendar-appointment="${escapeHtml(appointment.id)}">
                    <time>${escapeHtml(appointment.time)}</time>
                    <span><strong>${escapeHtml(appointment.patient)}</strong><small>${escapeHtml(appointment.reason)}</small></span>
                    ${compact && appointment.room_number ? `<span class="unit-consultation-calendar-room-number" title="Consultorio ${escapeHtml(appointment.room_number)}">${escapeHtml(appointment.room_number)}</span>` : ''}
                    ${compact ? '' : `<span class="unit-agenda-event-status">${escapeHtml(appointment.status_label)}</span>`}
                  </button>`;
                // Use the same time windows and capacity for the table and the booking form.
                const roomSlots = (room, date, duration = 30, doctor = null) => {
                  if (!room.schedulable) return [];
                  const weekday = parseDate(date).getDay();
                  const windows = room.has_schedule
                    ? room.schedules.filter(schedule => schedule.day === weekday)
                    : [{ start: '08:00', end: '16:00' }];
                  const busy = consultationCalendarAppointments.filter(appointment => (
                    appointment.date === date && appointment.status_value !== 'cancelled'
                    && (appointment.room_id === room.id || (doctor && appointment.doctor_id === doctor.id))
                  ));
                  const times = new Map();
                  const now = new Date();
                  windows.forEach(window => {
                    const start = Math.ceil(timeToMinutes(window.start) / 30) * 30;
                    const end = timeToMinutes(window.end);
                    for (let cursor = start; cursor + duration <= end; cursor += 30) {
                      const time = formatTime(cursor);
                      const overlaps = busy.filter(appointment => (
                        timeToMinutes(appointment.time) < cursor + duration && timeToMinutes(appointment.ends_at) > cursor
                      ));
                      const available = new Date(`${date}T${time}:00`) > now
                        && !overlaps.some(appointment => doctor && appointment.doctor_id === doctor.id)
                        && overlaps.filter(appointment => appointment.room_id === room.id).length < room.capacity;
                      times.set(cursor, { minutes: cursor, time, available });
                    }
                  });
                  return [...times.values()].sort((a, b) => a.minutes - b.minutes);
                };
                const showSummary = (expanded) => {
                  summary.hidden = !expanded;
                  summaryToggle.setAttribute('aria-expanded', String(expanded));
                  summary.parentElement.classList.toggle('is-wide', !expanded);
                };
                const renderDay = () => {
                  const appointments = appointmentsForDate(state.date);
                  const rooms = visibleRooms(appointments);
                  showSummary(state.showSummary ?? rooms.length < 5);
                  if (!rooms.length) {
                    const message = !roomOptions.length ? 'Agrega un consultorio para mostrar su agenda.'
                      : state.roomIds?.size === 0 ? 'Selecciona uno o más consultorios.'
                      : 'No hay consultorios para esta especialidad con los filtros seleccionados.';
                    stage.innerHTML = `<p class="unit-consultation-calendar-empty">${message}</p>`;
                    return;
                  }
                  const byRoom = new Map(rooms.map(room => [room.id, new Map()]));
                  const times = new Set();
                  appointments.forEach(appointment => {
                    const column = byRoom.get(appointment.room_id);
                    const minutes = timeToMinutes(appointment.time);
                    times.add(minutes);
                    if (!column.has(minutes)) column.set(minutes, []);
                    column.get(minutes).push(appointment);
                  });
                  const columns = rooms.map(room => {
                    const slots = roomSlots(room, state.date);
                    slots.forEach(slot => times.add(slot.minutes));
                    const available = new Set(slots.filter(slot => slot.available).map(slot => slot.minutes));
                    return {room, available, events: byRoom.get(room.id)};
                  });
                  // Keep half-hour rows between shifts and exact starts for off-grid appointments.
                  const first = Math.ceil(Math.min(...times) / 30) * 30;
                  const last = Math.max(...times);
                  for (let minutes = first; minutes < last; minutes += 30) times.add(minutes);
                  const rows = [];
                  for (const minutes of [...times].sort((a, b) => a - b)) {
                    const time = formatTime(minutes);
                    const cells = columns.map(({room, available, events}) => {
                      const booked = events.get(minutes) || [];
                      const book = !booked.length && available.has(minutes) ? `
                        <button type="button" class="unit-agenda-book" data-book-room="${escapeHtml(room.id)}" data-book-time="${time}"
                                aria-label="Agendar en ${escapeHtml(room.number)} a las ${time}">+ Agendar</button>` : '';
                      return `<td><div class="unit-day-slot">${booked.map(item => appointmentButton(item)).join('')}${book}</div></td>`;
                    }).join('');
                    rows.push(`<tr><th scope="row">${time}</th>${cells}</tr>`);
                  }
                  stage.innerHTML = `
                    <table class="unit-day-table" style="--room-count:${rooms.length}" aria-label="Agenda por consultorio, ${formatLongDate(state.date)}" data-drsam-table-filter-skip>
                      <thead><tr><th scope="col">Hora</th>
                      ${rooms.map(room => `<th scope="col"><strong>${escapeHtml(room.number)}</strong><small>${escapeHtml(room.specialty)}</small></th>`).join('')}
                      </tr></thead>
                      <tbody>${rows.length ? rows.join('') : `<tr><td colspan="${rooms.length + 1}" class="unit-day-closed">Sin horarios de atención para este día.</td></tr>`}</tbody>
                    </table>`;
                };
                const weekStart = (date) => {
                  const start = new Date(date);
                  const day = start.getDay();
                  start.setDate(start.getDate() - (day === 0 ? 6 : day - 1));
                  return start;
                };
                const renderWeek = () => {
                  const start = weekStart(parseDate(state.date));
                  const days = Array.from({ length: 7 }, (_, index) => {
                    const date = new Date(start);
                    date.setDate(start.getDate() + index);
                    return date;
                  });
                  const slots = calendarSlots();
                  const cells = slots.map((slot) => {
                    const dayCells = days.map((day) => {
                      const appointments = appointmentsForDate(dateKey(day)).filter((appointment) => slotFor(appointment.time) === slot);
                      return `<div class="unit-consultation-calendar-cell">${appointments.map((appointment) => appointmentButton(appointment, true)).join('')}</div>`;
                    }).join('');
                    return `<div class="unit-consultation-calendar-time">${formatTime(slot)}</div>${dayCells}`;
                  }).join('');
                  stage.innerHTML = `
                    <div class="unit-consultation-week-grid">
                      <div class="unit-consultation-calendar-corner">Hora</div>
                      ${days.map((day) => `<button type="button" class="unit-consultation-calendar-room${dateKey(day) === state.date ? ' is-selected' : ''}" data-unit-calendar-select-date="${dateKey(day)}"><strong>${day.toLocaleDateString('es-MX', { weekday: 'short' })}</strong><small>${day.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })}</small></button>`).join('')}
                      ${cells}
                    </div>`;
                };
                const renderMonth = () => {
                  const selected = parseDate(state.date);
                  const first = new Date(selected.getFullYear(), selected.getMonth(), 1);
                  first.setDate(first.getDate() - first.getDay());
                  const days = Array.from({ length: 42 }, (_, index) => {
                    const date = new Date(first);
                    date.setDate(first.getDate() + index);
                    return date;
                  });
                  stage.innerHTML = `
                    <div class="unit-consultation-month-grid">
                      ${['Dom', 'Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab'].map((day) => `<strong class="unit-consultation-month-weekday">${day}</strong>`).join('')}
                      ${days.map((day) => {
                        const key = dateKey(day);
                        const appointments = appointmentsForDate(key);
                        const outside = day.getMonth() !== selected.getMonth();
                        return `<div class="unit-consultation-month-day${outside ? ' is-outside' : ''}${key === state.date ? ' is-selected' : ''}">
                          <button type="button" data-unit-calendar-select-date="${key}">${day.getDate()}</button>
                          ${appointments.slice(0, 3).map((appointment) => appointmentButton(appointment, true)).join('')}
                          ${appointments.length > 3 ? `<small class="unit-consultation-month-more">+${appointments.length - 3} citas</small>` : ''}
                        </div>`;
                      }).join('')}
                    </div>`;
                };
                const renderList = () => {
                  const appointments = appointmentsForDate(state.date);
                  stage.innerHTML = `
                    <div class="unit-consultation-calendar-list">
                      <div class="unit-agenda-list-tools" hidden>
                        <span role="status"></span>
                        <button type="button" data-clear-list-filters>Limpiar filtros de columna</button>
                      </div>
                      <table tabindex="-1" aria-label="Lista de citas del ${formatLongDate(state.date)}" data-drsam-table-filter-empty>
                        <thead><tr>
                          <th scope="col">Hora</th>
                          <th scope="col">Paciente</th>
                          <th scope="col">Motivo</th>
                          <th scope="col">Consultorio</th>
                          <th scope="col">Especialidad</th>
                          <th scope="col">Estado</th>
                        </tr></thead>
                        <tbody>
                          ${appointments.map(appointment => `
                            <tr data-unit-calendar-appointment="${escapeHtml(appointment.id)}">
                              <td data-drsam-table-filter-value="${escapeHtml(appointment.time)}">
                                <time>${escapeHtml(appointment.time)}</time>
                                <small>${escapeHtml(appointment.ends_at)}</small>
                              </td>
                              <td><button type="button" aria-label="Ver cita de ${escapeHtml(appointment.patient)} a las ${escapeHtml(appointment.time)}">${escapeHtml(appointment.patient)}</button></td>
                              <td>${escapeHtml(appointment.reason)}</td>
                              <td>${escapeHtml(roomById(appointment.room_id)?.name || appointment.location)}</td>
                              <td>${escapeHtml(appointment.specialty)}</td>
                              <td><em class="is-${escapeHtml(appointment.status)}">${escapeHtml(appointment.status_label)}</em></td>
                            </tr>`).join('')}
                        </tbody>
                      </table>
                      <p class="unit-consultation-calendar-list-empty" ${appointments.length ? 'hidden' : ''}>
                        No hay citas para este día con los filtros seleccionados.
                      </p>
                    </div>`;
                  const table = stage.querySelector('table');
                  const tools = stage.querySelector('.unit-agenda-list-tools');
                  const empty = stage.querySelector('.unit-consultation-calendar-list-empty');
                  table.addEventListener('drsam:filtered', () => {
                    const rows = table.tBodies[0].rows;
                    const visible = appointments.filter((_, i) => !rows[i].classList.contains('drsam-table-filter-hidden'));
                    tools.hidden = !table.querySelector('.drsam-table-filter-button.is-active');
                    tools.querySelector('[role="status"]').textContent = `${visible.length} de ${appointments.length} ${appointments.length === 1 ? 'cita' : 'citas'}`;
                    empty.hidden = visible.length > 0;
                    renderSummary(visible);
                  });
                  tools.querySelector('[data-clear-list-filters]').addEventListener('click', () => {
                    renderList();
                    renderSummary(appointments);
                    stage.querySelector('table').focus();
                  });
                };
                const renderMiniCalendar = () => {
                  const month = new Date(state.miniDate.getFullYear(), state.miniDate.getMonth(), 1);
                  miniLabel.textContent = month.toLocaleDateString('es-MX', { month: 'long' }) + ' ' + month.getFullYear();
                  const first = new Date(month);
                  first.setDate(first.getDate() - first.getDay());
                  const today = dateKey(new Date());
                  miniDays.innerHTML = Array.from({ length: 42 }, (_, index) => {
                    const day = new Date(first);
                    day.setDate(first.getDate() + index);
                    const key = dateKey(day);
                    const classes = [
                      day.getMonth() !== month.getMonth() ? 'is-outside' : '',
                      key === state.date ? 'is-selected' : '',
                      key === today ? 'is-today' : '',
                      appointmentsForDate(key).length ? 'has-appointments' : '',
                    ].filter(Boolean).join(' ');
                    return `<button type="button" class="${classes}" data-unit-calendar-select-date="${key}" aria-label="${day.toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' })}">${day.getDate()}</button>`;
                  }).join('');
                };
                const renderSummary = (appointments = appointmentsForDate(state.date)) => {
                  ['confirmed', 'waiting', 'in-progress', 'completed', 'cancelled'].forEach((status) => {
                    const target = consultationCalendar.querySelector(`[data-unit-calendar-summary="${status}"]`);
                    if (target) target.textContent = appointments.filter((appointment) => appointment.status === status).length;
                  });
                  consultationCalendar.querySelector('[data-unit-calendar-summary="total"]').textContent = appointments.length;
                };
                const render = () => {
                  dateInput.value = state.date;
                  consultationCalendar.querySelectorAll('[data-unit-calendar-mode]').forEach((button) => {
                    const active = button.dataset.unitCalendarMode === state.mode;
                    button.classList.toggle('is-active', active);
                    button.setAttribute('aria-selected', active ? 'true' : 'false');
                  });
                  consultationCalendar.querySelector('[data-agenda-title]').textContent = {
                    day: 'Agenda del día', week: 'Agenda semanal', month: 'Agenda mensual', list: 'Lista de citas'
                  }[state.mode];
                  consultationCalendar.querySelector('[data-agenda-hint]').textContent = state.mode === 'day'
                    ? 'Elige un horario libre para agendar o una cita para ver sus detalles.'
                    : 'Selecciona una cita para consultar sus detalles.';
                  if (state.mode !== 'day') showSummary(state.showSummary ?? true);
                  ({ day: renderDay, week: renderWeek, month: renderMonth, list: renderList }[state.mode] || renderDay)();
                  renderMiniCalendar();
                  renderSummary();
                };
                const selectDate = (value) => {
                  state.date = value;
                  state.miniDate = parseDate(value);
                  render();
                };
                const moveDate = (direction) => {
                  const date = parseDate(state.date);
                  if (state.mode === 'month') date.setMonth(date.getMonth() + direction);
                  else date.setDate(date.getDate() + (state.mode === 'week' ? 7 * direction : direction));
                  selectDate(dateKey(date));
                };
                let activeAppointment = null;
                let selectedPatient = null;
                const appointmentById = (id) => consultationCalendarAppointments.find((item) => item.id === String(id));
                const roomById = (id) => consultationCalendarRooms.find((item) => item.id === String(id));
                const doctorById = (id) => consultationCalendarDoctors.find((item) => item.id === String(id));
                const patientById = (id) => consultationCalendarPatients.find((item) => item.id === String(id));
                const formatLongDate = (value) => {
                  const formatted = parseDate(value).toLocaleDateString('es-MX', {
                    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
                  });
                  return formatted.charAt(0).toUpperCase() + formatted.slice(1);
                };
                const patientMeta = (patient) => [
                  patient?.curp,
                  patient?.age ? `${patient.age} a\u00f1os` : null,
                  patient?.sex,
                ].filter(Boolean).join(' | ');
                const patientInitials = (patient) => (patient?.name || '')
                  .split(/\s+/)
                  .filter(Boolean)
                  .slice(0, 2)
                  .map((part) => part.charAt(0))
                  .join('')
                  .toUpperCase();
                const setDialogField = (field, value) => {
                  const target = dialog?.querySelector(`[data-unit-calendar-dialog-field="${field}"]`);
                  if (target) target.textContent = value || 'Sin registro';
                };
                const setAppointmentDialogTab = (key) => {
                  appointmentDialogTabs.forEach((tab) => {
                    const active = tab.dataset.unitCalendarDialogTab === key;
                    tab.classList.toggle('is-active', active);
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                  });
                  appointmentDialogPanels.forEach((panel) => {
                    panel.hidden = panel.dataset.unitCalendarDialogPanel !== key;
                  });
                };
                const renderAppointmentHistory = (appointment) => {
                  if (!appointmentHistory) return;
                  const events = Array.isArray(appointment.history) ? appointment.history : [];
                  const entries = events.map((event) => {
                    const from = eventStatusLabels[event.from_status] || event.from_status;
                    const to = eventStatusLabels[event.to_status] || event.to_status || 'Actualizada';
                    return {
                      title: from ? `${from} a ${to}` : `Estatus: ${to}`,
                      detail: event.notes || 'Cambio de estatus registrado.',
                      date: event.date,
                    };
                  });
                  entries.push({
                    title: 'Cita registrada',
                    detail: `${formatLongDate(appointment.date)} | ${appointment.time} - ${appointment.ends_at}`,
                    date: appointment.created_at_label,
                  });
                  appointmentHistory.innerHTML = entries.map((entry) => `
                    <li>
                      <span aria-hidden="true"></span>
                      <div><strong>${escapeHtml(entry.title)}</strong><p>${escapeHtml(entry.detail)}</p></div>
                      <time>${escapeHtml(entry.date)}</time>
                    </li>`).join('');
                };
                const setFormValue = (form, name, value) => {
                  const control = form?.elements.namedItem(name);
                  if (control) control.value = value ?? '';
                };
                const actionFor = (form, appointment) => form?.dataset.actionTemplate
                  ?.replace('__appointment__', encodeURIComponent(appointment.id));
                const closeOnBackdrop = (modal) => modal?.addEventListener('click', (event) => {
                  if (event.target === modal) modal.close();
                });

                const openAppointment = (id) => {
                  const appointment = appointmentById(id);
                  if (!appointment || !dialog) return;
                  activeAppointment = appointment;
                  const room = roomById(appointment.room_id);
                  setDialogField('folio', appointment.folio);
                  setDialogField('patient', appointment.patient);
                  setDialogField('patient_sex', appointment.patient_sex);
                  setDialogField('patient_age', appointment.patient_age ? `${appointment.patient_age} a\u00f1os` : 'Edad no registrada');
                  setDialogField('patient_curp', appointment.patient_curp);
                  setDialogField('patient_platform', appointment.patient_platform);
                  setDialogField('patient_phone', appointment.patient_phone);
                  setDialogField('modality', appointment.modality || 'Presencial');
                  setDialogField('specialty', appointment.specialty);
                  setDialogField('doctor', appointment.doctor);
                  setDialogField('doctor_license', appointment.doctor_license || 'Sin cédula registrada');
                  setDialogField('room', room?.name || appointment.location);
                  setDialogField('date_time', `${formatLongDate(appointment.date)} | ${appointment.time} - ${appointment.ends_at}`);
                  setDialogField('notes', appointment.notes || appointment.reason || 'Sin notas registradas.');
                  const status = dialog.querySelector('[data-unit-calendar-dialog-field="status"]');
                  if (status) {
                    status.className = `unit-consultation-status-chip is-${appointment.status}`;
                    status.textContent = appointment.status_label || statusLabels[appointment.status];
                  }
                  const locked = ['cancelled', 'completed', 'no_show'].includes(appointment.status_value);
                  dialog.querySelectorAll('[data-unit-calendar-edit], [data-unit-calendar-reschedule], [data-unit-calendar-reminder], [data-unit-calendar-cancel]')
                    .forEach((button) => { button.disabled = locked; });
                  if (reminderFeedback) reminderFeedback.hidden = true;
                  renderAppointmentHistory(appointment);
                  setAppointmentDialogTab('information');
                  dialog.showModal();
                };

                const openEditAppointment = (appointment, reschedule = false) => {
                  if (!appointment || !editDialog || !editForm) return;
                  editForm.action = actionFor(editForm, appointment);
                  setFormValue(editForm, 'patient_id', appointment.patient_id);
                  setFormValue(editForm, 'specialty', appointment.specialty);
                  setFormValue(editForm, 'modality', appointment.modality || 'Presencial');
                  setFormValue(editForm, 'duration', [20, 30, 45, 60].includes(Number(appointment.duration)) ? appointment.duration : 30);
                  setFormValue(editForm, 'reason', appointment.reason);
                  setFormValue(editForm, 'appointment_date', appointment.date);
                  setFormValue(editForm, 'appointment_time', appointment.time);
                  setFormValue(editForm, 'doctor_id', appointment.doctor_id);
                  setFormValue(editForm, 'procedure_area_id', appointment.room_id);
                  const allowedStatuses = {
                    scheduled: ['scheduled', 'confirmed', 'in_progress', 'completed'],
                    confirmed: ['confirmed', 'in_progress', 'completed'],
                    in_progress: ['in_progress', 'completed'],
                  }[appointment.status_value] || [appointment.status_value];
                  const statusControl = editForm.elements.namedItem('status');
                  [...(statusControl?.options || [])].forEach((option) => {
                    option.disabled = !allowedStatuses.includes(option.value);
                  });
                  setFormValue(editForm, 'status', appointment.status_value || 'scheduled');
                  setFormValue(editForm, 'notes', appointment.notes);
                  const title = editDialog.querySelector('[data-unit-calendar-edit-title]');
                  if (title) title.textContent = reschedule ? 'Reprogramar cita' : 'Editar cita';
                  dialog?.close();
                  editDialog.showModal();
                  if (reschedule) editForm.elements.namedItem('appointment_date')?.focus();
                };

                const openCancelAppointment = (appointment) => {
                  if (!appointment || !cancelDialog || !cancelForm) return;
                  cancelForm.action = actionFor(cancelForm, appointment);
                  const room = roomById(appointment.room_id);
                  const values = {
                    patient: appointment.patient,
                    date: formatLongDate(appointment.date),
                    time: `${appointment.time} - ${appointment.ends_at}`,
                    room: room?.name || appointment.location,
                    doctor: appointment.doctor,
                  };
                  Object.entries(values).forEach(([field, value]) => {
                    const target = cancelDialog.querySelector(`[data-unit-calendar-cancel-field="${field}"]`);
                    if (target) target.textContent = value || 'Sin registro';
                  });
                  setFormValue(cancelForm, 'notes', '');
                  dialog?.close();
                  cancelDialog.showModal();
                  cancelForm.elements.namedItem('notes')?.focus();
                };

                const newField = (name) => newForm?.querySelector(`[data-unit-new-field="${name}"]`)
                  || newForm?.elements.namedItem(name);
                const wizardError = newDialog?.querySelector('[data-unit-new-error]');
                const showWizardError = (message = '') => {
                  if (!wizardError) return;
                  wizardError.textContent = message;
                  wizardError.hidden = !message;
                };
                const setWizardText = (attribute, field, value) => {
                  newDialog?.querySelectorAll(`[${attribute}="${field}"]`).forEach((target) => {
                    target.textContent = value || 'Sin registro';
                  });
                };
                const patientAutocompletes = {
                  search: {
                    input: newDialog?.querySelector('[data-unit-new-patient-search]'),
                    results: newDialog?.querySelector('[data-unit-new-patient-results]'),
                  },
                  platform: {
                    input: newDialog?.querySelector('[data-unit-new-platform-number]'),
                    results: newDialog?.querySelector('[data-unit-new-platform-results]'),
                  },
                };
                const closePatientResults = (exceptType = null) => {
                  Object.entries(patientAutocompletes).forEach(([type, autocomplete]) => {
                    if (type === exceptType) return;
                    if (autocomplete.results) autocomplete.results.hidden = true;
                    autocomplete.input?.setAttribute('aria-expanded', 'false');
                    autocomplete.input?.removeAttribute('aria-activedescendant');
                  });
                };
                const renderPatientResults = (type = 'search', query = '') => {
                  const autocomplete = patientAutocompletes[type];
                  if (!autocomplete?.input || !autocomplete.results) return;
                  const needle = normalize(query);
                  const matches = consultationCalendarPatients.map((patient) => {
                    const values = type === 'platform'
                      ? [patient.platform_number]
                      : [patient.name, patient.curp, patient.platform_number, patient.nss];
                    if (type === 'platform' && normalize(patient.platform_number) === 'sin expediente') return null;
                    const normalizedValues = values.map(normalize);
                    const exact = needle && normalizedValues.some((value) => value === needle);
                    const prefix = needle && normalizedValues.some((value) => value.startsWith(needle));
                    const includes = !needle || normalizedValues.some((value) => value.includes(needle));
                    if (!includes) return null;
                    return { patient, score: exact ? 0 : (prefix ? 1 : 2) };
                  }).filter(Boolean).sort((left, right) => (
                    left.score - right.score || left.patient.name.localeCompare(right.patient.name, 'es')
                  )).slice(0, 8).map(({ patient }) => patient);
                  autocomplete.results.innerHTML = matches.length
                    ? matches.map((patient) => {
                      const primary = type === 'platform' ? patient.platform_number : patient.name;
                      const secondary = type === 'platform'
                        ? `${patient.name} | ${patient.curp}`
                        : `${patient.curp} | ID: ${patient.platform_number}`;
                      return `<button type="button" id="${autocomplete.results.id}-option-${escapeHtml(patient.id)}" data-unit-new-patient="${escapeHtml(patient.id)}" role="option" aria-selected="false" tabindex="-1"><strong>${escapeHtml(primary)}</strong><small>${escapeHtml(secondary)}</small></button>`;
                    }).join('')
                    : '<small class="is-empty" role="status">No se encontraron pacientes con esos datos.</small>';
                  closePatientResults(type);
                  autocomplete.results.hidden = false;
                  autocomplete.input.setAttribute('aria-expanded', 'true');
                  autocomplete.input.removeAttribute('aria-activedescendant');
                };
                const hideSelectedPatient = () => {
                  selectedPatient = null;
                  newField('patient_id').value = '';
                  const selected = newDialog?.querySelector('[data-unit-new-selected-patient]');
                  const detailsToggle = newDialog?.querySelector('[data-unit-new-patient-details-toggle]');
                  const details = newDialog?.querySelector('[data-unit-new-patient-details]');
                  const email = newDialog?.querySelector('[data-unit-new-contact-email]');
                  if (selected) selected.hidden = true;
                  if (email) email.value = '';
                  if (detailsToggle) {
                    detailsToggle.hidden = true;
                    detailsToggle.setAttribute('aria-expanded', 'false');
                  }
                  if (details) details.hidden = true;
                };
                const selectPatient = (id, { preserveError = false } = {}) => {
                  selectedPatient = patientById(id);
                  if (!selectedPatient) return;
                  const search = newDialog?.querySelector('[data-unit-new-patient-search]');
                  const selected = newDialog?.querySelector('[data-unit-new-selected-patient]');
                  const detailsToggle = newDialog?.querySelector('[data-unit-new-patient-details-toggle]');
                  newField('patient_id').value = selectedPatient.id;
                  newField('platform_number').value = selectedPatient.platform_number === 'Sin expediente' ? '' : selectedPatient.platform_number;
                  if (search) search.value = selectedPatient.name;
                  closePatientResults();
                  if (selected) selected.hidden = false;
                  if (detailsToggle) detailsToggle.hidden = false;
                  setWizardText('data-unit-new-selected', 'patient_initials', patientInitials(selectedPatient));
                  setWizardText('data-unit-new-selected', 'patient', selectedPatient.name);
                  setWizardText('data-unit-new-selected', 'patient_meta', `${patientMeta(selectedPatient)} | ID: ${selectedPatient.platform_number}`);
                  setWizardText('data-unit-new-patient-detail', 'platform_number', selectedPatient.platform_number);
                  setWizardText('data-unit-new-patient-detail', 'curp', selectedPatient.curp);
                  setWizardText('data-unit-new-patient-detail', 'nss', selectedPatient.nss);
                  setWizardText('data-unit-new-patient-detail', 'contact', `${selectedPatient.phone} | ${selectedPatient.email}`);
                  const email = newDialog?.querySelector('[data-unit-new-contact-email]');
                  if (email) email.value = selectedPatient.email === 'Sin correo' ? '' : selectedPatient.email;
                  if (!preserveError) showWizardError();
                };
                const clearPatient = () => {
                  hideSelectedPatient();
                  newField('platform_number').value = '';
                  const search = newDialog?.querySelector('[data-unit-new-patient-search]');
                  if (search) {
                    search.value = '';
                    search.focus();
                  }
                  renderPatientResults('search');
                };
                const activatePatientResult = (type, direction) => {
                  const autocomplete = patientAutocompletes[type];
                  const options = [...(autocomplete?.results?.querySelectorAll('[data-unit-new-patient]') || [])];
                  if (!autocomplete?.input || options.length === 0) return;
                  const currentIndex = options.findIndex((option) => option.classList.contains('is-active'));
                  const nextIndex = currentIndex < 0
                    ? (direction > 0 ? 0 : options.length - 1)
                    : (currentIndex + direction + options.length) % options.length;
                  options.forEach((option, index) => {
                    const active = index === nextIndex;
                    option.classList.toggle('is-active', active);
                    option.setAttribute('aria-selected', active ? 'true' : 'false');
                  });
                  autocomplete.input.setAttribute('aria-activedescendant', options[nextIndex].id);
                  options[nextIndex].scrollIntoView({ block: 'nearest' });
                };
                const handlePatientAutocompleteKeydown = (type, event) => {
                  const autocomplete = patientAutocompletes[type];
                  if (!autocomplete?.input || !autocomplete.results) return;
                  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (autocomplete.results.hidden) renderPatientResults(type, autocomplete.input.value);
                    activatePatientResult(type, event.key === 'ArrowDown' ? 1 : -1);
                    return;
                  }
                  if (event.key === 'Enter' && !autocomplete.results.hidden) {
                    const option = autocomplete.results.querySelector('[data-unit-new-patient].is-active')
                      || autocomplete.results.querySelector('[data-unit-new-patient]');
                    if (!option) return;
                    event.preventDefault();
                    selectPatient(option.dataset.unitNewPatient);
                    return;
                  }
                  if (event.key === 'Escape') {
                    event.preventDefault();
                    closePatientResults();
                  } else if (event.key === 'Tab') {
                    closePatientResults();
                  }
                };
                const populateDoctors = ({ preserveTime = false } = {}) => {
                  const specialty = newField('specialty')?.value || '';
                  const select = newField('doctor_id');
                  if (!select) return;
                  const previous = select.dataset.oldValue || select.value;
                  const doctors = consultationCalendarDoctors.filter((doctor) => (
                    specialty && normalize(doctor.specialty) === normalize(specialty)
                  ));
                  select.innerHTML = `<option value="">Pendiente de asignacion</option>${doctors
                    .map((doctor) => `<option value="${escapeHtml(doctor.id)}">${escapeHtml(doctor.name)}</option>`).join('')}`;
                  select.disabled = !specialty;
                  if (doctors.some((doctor) => doctor.id === previous)) select.value = previous;
                  select.dataset.oldValue = '';
                  if (!preserveTime) {
                    newField('appointment_time').value = '';
                    newField('appointment_time').dataset.oldValue = '';
                  }
                };
                const renderBookingWeek = () => {
                  const week = newDialog?.querySelector('[data-unit-new-week]');
                  const dateField = newField('appointment_date');
                  if (!week || !dateField?.value) return;
                  const selectedDate = parseDate(dateField.value);
                  const start = weekStart(selectedDate);
                  const dayCount = [0, 6].includes(selectedDate.getDay()) ? 7 : 5;
                  const days = Array.from({ length: dayCount }, (_, index) => {
                    const date = new Date(start);
                    date.setDate(start.getDate() + index);
                    return date;
                  });
                  week.style.setProperty('--unit-booking-days', String(dayCount));
                  week.innerHTML = days.map((day) => {
                    const value = dateKey(day);
                    const selected = value === dateField.value;
                    const disabled = Boolean(dateField.min && value < dateField.min);
                    const weekday = day.toLocaleDateString('es-MX', { weekday: 'short' }).replace('.', '').toUpperCase();
                    return `<button type="button" data-unit-new-day="${value}" aria-pressed="${selected ? 'true' : 'false'}" title="${escapeHtml(formatLongDate(value))}"${disabled ? ' disabled' : ''}><span>${escapeHtml(weekday)}</span><strong>${day.getDate()}</strong></button>`;
                  }).join('');
                };
                const renderModalityInfo = () => {
                  const modality = newForm?.querySelector('input[name="modality"]:checked')?.value || 'Presencial';
                  const isRemote = modality === 'Video llamada';
                  const info = newDialog?.querySelector('[data-unit-new-modality-info] span');
                  const notificationNote = newDialog?.querySelector('[data-unit-new-notification-note]');
                  if (info) info.textContent = isRemote
                    ? 'El enlace de acceso se genera al confirmar la cita.'
                    : 'La consulta se atendera en el consultorio seleccionado.';
                  if (notificationNote) notificationNote.textContent = isRemote
                    ? 'Incluye el enlace para la teleconsulta.'
                    : 'Incluye los datos de la consulta.';
                };
                const renderBookingSummary = () => {
                  const doctor = doctorById(newField('doctor_id')?.value);
                  const room = roomById(newField('procedure_area_id')?.value);
                  const date = newField('appointment_date')?.value;
                  const time = newField('appointment_time')?.value;
                  const duration = Number(newForm?.elements.namedItem('duration')?.value || 30);
                  const modality = newForm?.querySelector('input[name="modality"]:checked')?.value || 'Presencial';
                  const dateLabel = newDialog?.querySelector('[data-unit-new-date-label]');
                  const preview = newDialog?.querySelector('[data-unit-new-selection-preview]');
                  const summaryPrimary = newDialog?.querySelector('[data-unit-new-summary="primary"]');
                  const summaryDetail = newDialog?.querySelector('[data-unit-new-summary="detail"]');
                  if (dateLabel) dateLabel.textContent = date ? formatLongDate(date) : 'Selecciona una fecha';
                  if (preview) preview.hidden = !room || !date || !time;
                  setWizardText('data-unit-new-selection', 'date', date ? formatLongDate(date) : '');
                  setWizardText('data-unit-new-selection', 'time', time ? `${time} - ${formatTime(timeToMinutes(time) + duration)}` : '');
                  setWizardText('data-unit-new-selection', 'doctor', doctor?.name || 'Pendiente de asignacion');
                  setWizardText('data-unit-new-selection', 'room', room?.name);
                  setWizardText('data-unit-new-selection', 'specialty', newField('specialty')?.value);
                  if (summaryPrimary) {
                    const shortDate = date
                      ? parseDate(date).toLocaleDateString('es-MX', { weekday: 'short', day: 'numeric', month: 'short' }).replace('.', '')
                      : '';
                    summaryPrimary.textContent = date
                      ? `${shortDate}${time ? ` \u00b7 ${time} - ${formatTime(timeToMinutes(time) + duration)}` : ' \u00b7 Elige un horario'}`
                      : 'Elige una fecha y un horario';
                  }
                  if (summaryDetail) summaryDetail.textContent = `${modality === 'Video llamada' ? 'Teleconsulta' : 'Presencial'} \u00b7 ${duration} min`;
                  renderBookingWeek();
                  renderModalityInfo();
                };
                const populateAppointmentTimes = (slots, { preserveOld = false, placeholder = 'Selecciona un horario disponible' } = {}) => {
                  const select = newField('appointment_time');
                  if (!select) return '';
                  const previous = select.dataset.oldValue || select.value;
                  const duration = Number(newForm?.elements.namedItem('duration')?.value || 30);
                  select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>${slots.map((slot) => (
                    `<option value="${escapeHtml(slot)}">${escapeHtml(slot)} - ${escapeHtml(formatTime(timeToMinutes(slot) + duration))}</option>`
                  )).join('')}`;
                  select.disabled = slots.length === 0;
                  select.value = slots.includes(previous) ? previous : '';
                  if (!preserveOld) select.dataset.oldValue = '';
                  return select.value;
                };
                const renderAvailableSlots = () => {
                  const container = newDialog?.querySelector('[data-unit-new-slots]');
                  const slotCount = newDialog?.querySelector('[data-unit-new-slot-count]');
                  const doctor = doctorById(newField('doctor_id')?.value);
                  const specialty = newField('specialty')?.value || '';
                  const room = roomById(newField('procedure_area_id')?.value);
                  const dateValue = newField('appointment_date')?.value;
                  renderBookingSummary();
                  if (!container) return;
                  if (!specialty || !room || !dateValue) {
                    populateAppointmentTimes([], { preserveOld: true });
                    if (slotCount) slotCount.textContent = '0 opciones';
                    container.innerHTML = '<p class="unit-consultation-no-slots">Selecciona especialidad, consultorio y fecha para consultar horarios.</p>';
                    renderBookingSummary();
                    return;
                  }
                  const duration = Number(newField('duration')?.value || 30);
                  const candidates = roomSlots(room, dateValue, duration, doctor);
                  const availableSlots = candidates.filter((slot) => slot.available).map((slot) => slot.time);
                  const selectedTime = populateAppointmentTimes(availableSlots, {
                    placeholder: availableSlots.length ? 'Selecciona un horario disponible' : 'Sin horarios disponibles',
                  });
                  if (slotCount) slotCount.textContent = `${availableSlots.length} ${availableSlots.length === 1 ? 'opcion' : 'opciones'}`;
                  container.innerHTML = candidates.length
                    ? candidates.map((slot) => `<button type="button" class="${slot.time === selectedTime ? 'is-selected' : ''}" data-unit-new-slot="${slot.time}" aria-pressed="${slot.time === selectedTime ? 'true' : 'false'}" aria-label="${slot.time}, ${slot.available ? 'disponible' : 'no disponible'}"${slot.available ? '' : ' disabled'}><span aria-hidden="true"></span><time>${slot.time}</time><small>${slot.available ? 'Disponible' : 'No disponible'}</small></button>`).join('')
                    : '<p class="unit-consultation-no-slots">No hay horarios disponibles para esta fecha. Selecciona otra fecha o consultorio.</p>';
                  renderBookingSummary();
                };
                const validateNewAppointment = () => {
                  if (!selectedPatient) {
                    showWizardError('Selecciona un paciente del catalogo para agendar la cita.');
                    newDialog?.querySelector('[data-unit-new-patient-search]')?.focus();
                    return false;
                  }
                  if (normalize(newField('platform_number')?.value) !== normalize(selectedPatient.platform_number)) {
                    showWizardError('El numero de ID de la plataforma debe corresponder al paciente seleccionado.');
                    newField('platform_number')?.focus();
                    return false;
                  }
                  const required = ['platform_number', 'specialty', 'procedure_area_id', 'appointment_date', 'duration', 'priority', 'reason'];
                  const invalid = required.map((name) => newField(name)).find((field) => !field?.value || !field.checkValidity());
                  if (invalid) {
                    showWizardError('Completa todos los campos obligatorios de la cita.');
                    invalid.reportValidity();
                    return false;
                  }
                  if (!newField('appointment_time').value) {
                    showWizardError('Selecciona un horario disponible para agendar la cita.');
                    const firstAvailableSlot = newDialog?.querySelector('[data-unit-new-slot]:not(:disabled)');
                    (firstAvailableSlot || newField('appointment_date'))?.focus();
                    return false;
                  }
                  return true;
                };
                const resetNewAppointment = () => {
                  newForm?.reset();
                  selectedPatient = null;
                  newField('patient_id').value = '';
                  newField('platform_number').value = '';
                  newField('appointment_time').value = '';
                  newField('appointment_time').dataset.oldValue = '';
                  const today = dateKey(new Date());
                  const requestedDate = state.date >= today ? state.date : today;
                  newField('appointment_date').min = today;
                  newField('appointment_date').value = requestedDate;
                  const search = newDialog?.querySelector('[data-unit-new-patient-search]');
                  const selected = newDialog?.querySelector('[data-unit-new-selected-patient]');
                  const detailsToggle = newDialog?.querySelector('[data-unit-new-patient-details-toggle]');
                  const details = newDialog?.querySelector('[data-unit-new-patient-details]');
                  const preview = newDialog?.querySelector('[data-unit-new-selection-preview]');
                  const email = newDialog?.querySelector('[data-unit-new-contact-email]');
                  if (search) search.value = '';
                  if (email) email.value = '';
                  Object.values(patientAutocompletes).forEach((autocomplete) => {
                    if (autocomplete.results) autocomplete.results.innerHTML = '';
                  });
                  closePatientResults();
                  if (selected) selected.hidden = true;
                  if (detailsToggle) {
                    detailsToggle.hidden = true;
                    detailsToggle.setAttribute('aria-expanded', 'false');
                  }
                  if (details) details.hidden = true;
                  if (preview) preview.hidden = true;
                  newDialog?.querySelectorAll('[data-unit-new-counter]').forEach((counter) => { counter.textContent = '0'; });
                  populateDoctors();
                  renderAvailableSlots();
                  showWizardError();
                };

                consultationCalendar.querySelectorAll('[data-unit-calendar-mode]').forEach((button) => button.addEventListener('click', () => {
                  state.mode = button.dataset.unitCalendarMode;
                  render();
                }));
                consultationCalendar.querySelector('[data-unit-calendar-previous]')?.addEventListener('click', () => moveDate(-1));
                consultationCalendar.querySelector('[data-unit-calendar-next]')?.addEventListener('click', () => moveDate(1));
                dateInput.addEventListener('change', () => dateInput.value && selectDate(dateInput.value));
                specialtyInput.addEventListener('change', render);
                roomInput.addEventListener('change', event => {
                  if (event.target === allRooms) roomOptions.forEach(option => option.checked = allRooms.checked);
                  updateRoomSelection();
                  render();
                });
                root.addEventListener('click', event => {
                  if (!roomInput.contains(event.target)) roomInput.open = false;
                });
                roomInput.addEventListener('keydown', event => {
                  if (event.key === 'Escape') {
                    roomInput.open = false;
                    roomInput.querySelector('summary').focus();
                  }
                });
                summaryToggle.addEventListener('click', () => {
                  state.showSummary = summary.hidden;
                  showSummary(state.showSummary);
                });
                consultationCalendar.querySelector('[data-unit-calendar-mini-previous]')?.addEventListener('click', () => {
                  state.miniDate = new Date(state.miniDate.getFullYear(), state.miniDate.getMonth() - 1, 1);
                  renderMiniCalendar();
                });
                consultationCalendar.querySelector('[data-unit-calendar-mini-next]')?.addEventListener('click', () => {
                  state.miniDate = new Date(state.miniDate.getFullYear(), state.miniDate.getMonth() + 1, 1);
                  renderMiniCalendar();
                });
                consultationCalendar.addEventListener('click', (event) => {
                  const dateButton = event.target.closest('[data-unit-calendar-select-date]');
                  if (dateButton) selectDate(dateButton.dataset.unitCalendarSelectDate);
                  const appointmentButtonTarget = event.target.closest('[data-unit-calendar-appointment]');
                  if (appointmentButtonTarget) openAppointment(appointmentButtonTarget.dataset.unitCalendarAppointment);
                });
                dialog?.querySelector('[data-unit-calendar-dialog-close]')?.addEventListener('click', () => dialog.close());
                appointmentDialogTabs.forEach((tab) => {
                  tab.addEventListener('click', () => setAppointmentDialogTab(tab.dataset.unitCalendarDialogTab));
                });
                dialog?.querySelector('[data-unit-calendar-edit]')?.addEventListener('click', () => openEditAppointment(activeAppointment));
                dialog?.querySelector('[data-unit-calendar-reschedule]')?.addEventListener('click', () => openEditAppointment(activeAppointment, true));
                dialog?.querySelector('[data-unit-calendar-reminder]')?.addEventListener('click', () => {
                  if (!activeAppointment || !reminderFeedback) return;
                  reminderFeedback.textContent = activeAppointment.patient_phone === 'Sin telefono'
                    ? 'El paciente no tiene un telefono registrado para preparar el recordatorio.'
                    : `El canal de mensajeria aun no esta configurado. Telefono de contacto: ${activeAppointment.patient_phone}.`;
                  reminderFeedback.hidden = false;
                });
                dialog?.querySelector('[data-unit-calendar-cancel]')?.addEventListener('click', () => openCancelAppointment(activeAppointment));
                editDialog?.querySelectorAll('[data-unit-calendar-edit-close]').forEach((button) => button.addEventListener('click', () => editDialog.close()));
                cancelDialog?.querySelectorAll('[data-unit-calendar-cancel-close]').forEach((button) => button.addEventListener('click', () => cancelDialog.close()));
                newDialog?.querySelectorAll('[data-unit-calendar-new-close]').forEach((button) => button.addEventListener('click', () => newDialog.close()));
                [dialog, editDialog, cancelDialog, newDialog].forEach(closeOnBackdrop);
                const startBooking = (room = null, time = '') => {
                  resetNewAppointment();
                  if (room) {
                    newField('specialty').value = specialtyInput.value || room.specialty;
                    newField('procedure_area_id').value = room.id;
                    newField('appointment_date').value = state.date;
                    newField('duration').value = '30';
                    newField('doctor_id').value = '';
                    populateDoctors();
                    newField('appointment_time').dataset.oldValue = time;
                    renderAvailableSlots();
                  }
                  newDialog?.showModal();
                  newDialog?.querySelector('[data-unit-new-patient-search]')?.focus();
                };
                newAppointmentButton?.addEventListener('click', () => startBooking());
                stage.addEventListener('click', event => {
                  const button = event.target.closest('[data-book-room]');
                  if (button) startBooking(roomById(button.dataset.bookRoom), button.dataset.bookTime);
                });
                Object.entries(patientAutocompletes).forEach(([type, autocomplete]) => {
                  autocomplete.input?.addEventListener('focus', () => renderPatientResults(type, autocomplete.input.value));
                  autocomplete.input?.addEventListener('keydown', (event) => handlePatientAutocompleteKeydown(type, event));
                  autocomplete.results?.addEventListener('click', (event) => {
                    const patientButton = event.target.closest('[data-unit-new-patient]');
                    if (patientButton) selectPatient(patientButton.dataset.unitNewPatient);
                  });
                });
                patientAutocompletes.search.input?.addEventListener('input', (event) => {
                  if (selectedPatient && normalize(event.target.value) !== normalize(selectedPatient.name)) {
                    hideSelectedPatient();
                    if (patientAutocompletes.platform.input) patientAutocompletes.platform.input.value = '';
                  }
                  renderPatientResults('search', event.target.value);
                });
                newDialog?.querySelector('[data-unit-new-patient-clear]')?.addEventListener('click', clearPatient);
                patientAutocompletes.platform.input?.addEventListener('input', (event) => {
                  const patient = consultationCalendarPatients.find((item) => normalize(item.platform_number) === normalize(event.target.value));
                  if (patient) {
                    selectPatient(patient.id);
                    return;
                  }
                  if (selectedPatient) {
                    hideSelectedPatient();
                    if (patientAutocompletes.search.input) patientAutocompletes.search.input.value = '';
                  }
                  renderPatientResults('platform', event.target.value);
                });
                newDialog?.addEventListener('click', (event) => {
                  if (!event.target.closest('[data-unit-patient-autocomplete]')) closePatientResults();
                });
                newDialog?.querySelector('[data-unit-new-patient-details-toggle]')?.addEventListener('click', (event) => {
                  const details = newDialog.querySelector('[data-unit-new-patient-details]');
                  const expanded = event.currentTarget.getAttribute('aria-expanded') === 'true';
                  event.currentTarget.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                  if (details) details.hidden = expanded;
                });
                newField('specialty')?.addEventListener('change', () => {
                  populateDoctors();
                  renderAvailableSlots();
                });
                newDialog?.querySelectorAll('input[name="modality"]').forEach((input) => input.addEventListener('change', () => {
                  renderBookingSummary();
                  showWizardError();
                }));
                ['doctor_id', 'procedure_area_id', 'appointment_date', 'duration'].forEach((name) => newField(name)?.addEventListener('change', () => {
                  newField('appointment_time').value = '';
                  newField('appointment_time').dataset.oldValue = '';
                  renderAvailableSlots();
                }));
                newDialog?.querySelector('[data-unit-new-week]')?.addEventListener('click', (event) => {
                  const day = event.target.closest('[data-unit-new-day]');
                  if (!day || day.disabled) return;
                  newField('appointment_date').value = day.dataset.unitNewDay;
                  newField('appointment_time').value = '';
                  newField('appointment_time').dataset.oldValue = '';
                  renderAvailableSlots();
                  showWizardError();
                });
                newDialog?.querySelectorAll('[data-unit-new-date-shift]').forEach((button) => button.addEventListener('click', () => {
                  const date = parseDate(newField('appointment_date').value || dateKey(new Date()));
                  date.setDate(date.getDate() + Number(button.dataset.unitNewDateShift));
                  const value = dateKey(date);
                  if (value < newField('appointment_date').min) return;
                  newField('appointment_date').value = value;
                  newField('appointment_time').value = '';
                  newField('appointment_time').dataset.oldValue = '';
                  renderAvailableSlots();
                }));
                newField('appointment_time')?.addEventListener('change', (event) => {
                  newDialog.querySelectorAll('[data-unit-new-slot]').forEach((button) => {
                    const selected = button.dataset.unitNewSlot === event.target.value;
                    button.classList.toggle('is-selected', selected);
                    button.setAttribute('aria-pressed', selected ? 'true' : 'false');
                  });
                  renderBookingSummary();
                  showWizardError();
                });
                newDialog?.querySelector('[data-unit-new-slots]')?.addEventListener('click', (event) => {
                  const slot = event.target.closest('[data-unit-new-slot]');
                  if (!slot || slot.disabled) return;
                  newField('appointment_time').value = slot.dataset.unitNewSlot;
                  newDialog.querySelectorAll('[data-unit-new-slot]').forEach((button) => {
                    const selected = button === slot;
                    button.classList.toggle('is-selected', selected);
                    button.setAttribute('aria-pressed', selected ? 'true' : 'false');
                  });
                  renderBookingSummary();
                  showWizardError();
                });
                newDialog?.querySelector('[data-unit-new-reset]')?.addEventListener('click', () => {
                  resetNewAppointment();
                  newDialog?.querySelector('[data-unit-new-patient-search]')?.focus();
                });
                newDialog?.querySelectorAll('textarea[maxlength]').forEach((textarea) => textarea.addEventListener('input', () => {
                  const counter = newDialog.querySelector(`[data-unit-new-counter="${textarea.name}"]`);
                  if (counter) counter.textContent = String(textarea.value.length);
                }));
                [editForm, cancelForm].forEach((form) => form?.addEventListener('submit', (event) => {
                  if (!form.checkValidity()) return;
                  const submitter = event.submitter;
                  if (submitter) {
                    submitter.disabled = true;
                    submitter.setAttribute('aria-busy', 'true');
                  }
                }));
                newForm?.addEventListener('submit', (event) => {
                  if (!validateNewAppointment()) {
                    event.preventDefault();
                    return;
                  }
                  const submitter = event.submitter;
                  if (submitter) {
                    submitter.disabled = true;
                    submitter.setAttribute('aria-busy', 'true');
                  }
                });
                populateDoctors({ preserveTime: true });
                renderAvailableSlots();
                if (newDialog?.hasAttribute('data-open-on-load')) {
                  const serverError = wizardError?.textContent || '';
                  const restoredPatient = patientById(newField('patient_id')?.value);
                  if (restoredPatient) selectPatient(restoredPatient.id, { preserveError: true });
                  populateDoctors({ preserveTime: true });
                  renderAvailableSlots();
                  showWizardError(serverError);
                  newDialog.showModal();
                }
                consultationCalendar.appointmentFlow = {
                  open: (id) => openAppointment(id),
                  edit: (id) => openEditAppointment(appointmentById(id)),
                  reschedule: (id) => openEditAppointment(appointmentById(id), true),
                  cancel: (id) => openCancelAppointment(appointmentById(id)),
                };
                consultationCalendar.selectRoom = (roomId, date = state.date) => {
                  roomOptions.forEach(option => option.checked = option.value === String(roomId));
                  specialtyInput.value = '';
                  updateRoomSelection();
                  state.mode = 'day';
                  selectDate(date);
                };
                updateRoomSelection();
                render();
              };
              const initializeConsultationRooms = () => {
                if (!consultationRoomsWorkspace) return;

                const rooms = consultationCalendarRooms.filter((room) => room.registered !== false);
                const roomSelect = consultationRoomsWorkspace.querySelector('[data-unit-room-select]');
                const specialtySelect = consultationRoomsWorkspace.querySelector('[data-unit-room-specialty]');
                const agendaBody = consultationRoomsWorkspace.querySelector('[data-unit-room-agenda-body]');
                const agendaDate = consultationRoomsWorkspace.querySelector('[data-unit-room-agenda-date]');
                const editLink = consultationRoomsWorkspace.querySelector('[data-unit-room-edit]');
                const moreButton = consultationRoomsWorkspace.querySelector('[data-unit-room-more]');
                const moreMenu = consultationRoomsWorkspace.querySelector('[data-unit-room-more-menu]');
                if (!rooms.length) return;
                const filtersButton = consultationRoomsWorkspace.querySelector('[data-unit-room-filters]');
                const filters = consultationRoomsWorkspace.querySelector('#ce-room-filters');
                const rowTemplate = consultationRoomsWorkspace.querySelector('[data-unit-room-appointment]');
                const noResults = consultationRoomsWorkspace.querySelector('[data-unit-room-no-results]');
                const detail = consultationRoomsWorkspace.querySelector('[data-unit-room-detail]');
                const detailSymbol = detail.querySelector('[data-room-detail-symbol]');
                const cards = [...consultationRoomsWorkspace.querySelectorAll('[data-room-card]')];
                const search = consultationRoomsWorkspace.querySelector('[data-room-search]');
                const options = consultationRoomsWorkspace.querySelector('#ce-room-options');
                const optionsButton = consultationRoomsWorkspace.querySelector('[data-room-options]');
                const specialtyFilter = options.querySelector('[data-room-filter-specialty]');
                const statusFilter = options.querySelector('[data-room-filter-status]');
                const filterCount = optionsButton.querySelector('[data-room-filter-count]');

                const parseDate = (value) => {
                  const [year, month, day] = value.split('-').map(Number);
                  return new Date(year, month - 1, day);
                };
                const dateKey = (date) => [
                  date.getFullYear(),
                  String(date.getMonth() + 1).padStart(2, '0'),
                  String(date.getDate()).padStart(2, '0'),
                ].join('-');
                const longDate = (value) => {
                  const label = parseDate(value).toLocaleDateString('es-MX', {
                    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
                  });
                  return label.charAt(0).toUpperCase() + label.slice(1);
                };
                const dayLabels = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
                const state = {
                  roomId: rooms.find((room) => room.external_id === @js(session('created_consultation_room')))?.id ?? rooms[0].id,
                  date: consultationRoomsWorkspace.dataset.defaultDate,
                  specialty: '',
                };
                const roomIndex = new Map(rooms.map(room => [room.id, room]));
                const roomById = id => roomIndex.get(String(id));
                const normalizeRoom = text => text.toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                const filterRooms = () => {
                  const query = normalizeRoom(search.value.trim());
                  let visible = 0;
                  cards.forEach(card => {
                    const room = roomById(card.dataset.roomCard);
                    const matches = normalizeRoom(`Consultorio ${room.number} ${room.name} ${room.doctor_name} ${room.specialty}`).includes(query);
                    card.hidden = !matches || (specialtyFilter.value && specialtyFilter.value !== room.specialty)
                      || (statusFilter.value && statusFilter.value !== (room.schedulable ? 'active' : 'inactive'));
                    if (!card.hidden) visible++;
                    if (detail.open && card.hidden && state.roomId === room.id) detail.close();
                  });
                  consultationRoomsWorkspace.querySelector('[data-room-count-visible]').textContent = visible;
                  consultationRoomsWorkspace.querySelector('[data-room-no-match]').hidden = visible > 0;
                  const count = [specialtyFilter, statusFilter].filter(select => select.value).length;
                  filterCount.textContent = count;
                  filterCount.hidden = !count;
                  optionsButton.classList.toggle('is-filtered', count > 0);
                };
                search.addEventListener('input', filterRooms);
                options.addEventListener('change', filterRooms);
                optionsButton.addEventListener('click', () => {
                  options.hidden = !options.hidden;
                  optionsButton.setAttribute('aria-expanded', String(!options.hidden));
                });
                options.querySelector('[data-room-clear]').addEventListener('click', () => {
                  search.value = specialtyFilter.value = statusFilter.value = '';
                  filterRooms();
                });
                const roomAppointments = (roomId, date) => consultationCalendarAppointments
                  .filter(appointment => appointment.room_id === String(roomId) && appointment.date === date)
                  .sort((left, right) => left.time.localeCompare(right.time));
                const setRoomField = (field, value) => {
                  consultationRoomsWorkspace.querySelectorAll(`[data-unit-room-field="${field}"]`).forEach((target) => {
                    target.textContent = value || 'Sin registro';
                  });
                };
                const setRoomMetric = (field, value) => {
                  const target = consultationRoomsWorkspace.querySelector(`[data-unit-room-metric="${field}"]`);
                  if (target) target.textContent = value ?? '';
                };
                const scheduleSummary = (room) => {
                  if (!room.has_schedule) return {hours: '08:00 – 16:00', days: 'Horario general'};
                  const weekday = parseDate(state.date).getDay();
                  const hours = room.schedules.filter(shift => shift.day === weekday)
                    .map(shift => `${shift.start} – ${shift.end}`).sort().join(' · ');
                  const days = [1, 2, 3, 4, 5, 6, 0].filter(day => room.schedules.some(shift => shift.day === day));
                  const label = days.length === 7 ? 'Todos los días' : days.join() === '1,2,3,4,5'
                    ? 'Lun a vie' : days.map(day => dayLabels[day]).join(', ');
                  return {hours: hours || 'Sin atención', days: label || 'Sin horario activo'};
                };
                const closeRowMenus = (except = null) => {
                  consultationRoomsWorkspace.querySelectorAll('[data-unit-room-row-menu]').forEach((menu) => {
                    if (menu !== except) menu.hidden = true;
                  });
                  consultationRoomsWorkspace.querySelectorAll('[data-unit-room-appointment-menu]').forEach((button) => {
                    const menu = button.parentElement?.querySelector('[data-unit-room-row-menu]');
                    button.setAttribute('aria-expanded', menu && !menu.hidden ? 'true' : 'false');
                  });
                };
                const appointmentRow = (appointment) => {
                  const row = rowTemplate.content.firstElementChild.cloneNode(true);
                  row.dataset.unitRoomAgendaRow = appointment.id;
                  row.querySelector('time').textContent = appointment.time;
                  row.querySelector('strong').textContent = appointment.patient;
                  row.querySelector('small').textContent = [
                    appointment.patient_age != null ? `${appointment.patient_age} años` : '',
                    appointment.patient_platform === 'Sin expediente' ? 'Sin expediente' : `ID ${appointment.patient_platform}`,
                  ].filter(Boolean).join(' · ');
                  row.querySelector('.ce-room-reason').textContent = appointment.reason;
                  const badge = row.querySelector('.ce-badge');
                  badge.textContent = appointment.status_label;
                  badge.dataset.tone = {
                    waiting: 'amber', 'in-progress': 'blue', completed: 'gray', cancelled: 'red',
                  }[appointment.status] || 'mint';
                  const view = row.querySelector('[data-unit-room-appointment-view]');
                  view.dataset.unitRoomAppointmentView = appointment.id;
                  view.setAttribute('aria-label', `Ver cita de ${appointment.patient}`);
                  row.querySelector('[data-unit-room-appointment-menu]').setAttribute('aria-label', `Más acciones para ${appointment.patient}`);
                  const locked = ['cancelled', 'no_show', 'completed'].includes(appointment.status_value);
                  row.querySelectorAll('[data-unit-room-appointment-action]').forEach((button) => {
                    button.dataset.appointmentId = appointment.id;
                    button.disabled = locked;
                  });
                  return row;
                };
                const renderAgenda = (room) => {
                  const allAppointments = roomAppointments(room.id, state.date);
                  const appointments = state.specialty
                    ? allAppointments.filter(appointment => appointment.specialty === state.specialty)
                    : allAppointments;
                  const schedule = scheduleSummary(room);
                  const assignedAppointment = allAppointments.find(appointment => appointment.status !== 'cancelled' && appointment.doctor_id);
                  const isToday = state.date === consultationRoomsWorkspace.dataset.defaultDate;
                  agendaDate.dateTime = state.date;
                  agendaDate.textContent = longDate(state.date);
                  consultationRoomsWorkspace.querySelector('[data-unit-room-agenda-heading]').textContent = isToday ? 'Agenda de hoy' : 'Agenda del día';
                  setRoomMetric('appointments', appointments.filter(appointment => appointment.status !== 'cancelled').length);
                  setRoomMetric('capacity', room.capacity === 1 ? '1 paciente' : `${room.capacity} pacientes`);
                  setRoomMetric('schedule', schedule.hours);
                  setRoomMetric('days', schedule.days);
                  setRoomMetric('doctor', assignedAppointment?.doctor || room.doctor_name);
                  const license = assignedAppointment ? assignedAppointment.doctor_license : room.doctor_license;
                  setRoomMetric('license', license ? `Céd. ${license}` : '');
                  setRoomMetric('specialty', room.specialty);

                  agendaBody.replaceChildren(...appointments.map(appointmentRow));
                  noResults.hidden = appointments.length > 0;
                  noResults.querySelector('span').textContent = state.specialty ? 'Sin citas para esta especialidad' : 'Sin citas para este día';
                };
                const render = () => {
                  const room = roomById(state.roomId) || rooms[0];
                  state.roomId = room.id;
                  const name = room.name || room.number;
                  setRoomField('name', /^consultorio\b/i.test(name) ? name : `Consultorio ${name}`);
                  const floor = room.floor && room.floor !== 'Sin piso'
                    ? (/^piso\b/i.test(room.floor) ? room.floor : `Piso ${room.floor}`)
                    : '';
                  setRoomField('location', [room.location, floor].filter(Boolean).join(' · '));
                  const status = consultationRoomsWorkspace.querySelector('[data-unit-room-status]');
                  status.dataset.tone = room.status === 'active' ? 'mint' : 'gray';
                  status.textContent = room.status_label;
                  if (editLink) editLink.href = room.edit_url;
                  if (roomSelect) roomSelect.value = room.id;
                  renderAgenda(room);
                };
                const moveDate = (days) => {
                  const date = parseDate(state.date);
                  date.setDate(date.getDate() + days);
                  state.date = dateKey(date);
                  render();
                };

                const selectRoom = id => {
                  state.roomId = id;
                  specialtySelect.value = state.specialty = '';
                  filters.hidden = true;
                  filtersButton.setAttribute('aria-expanded', 'false');
                  filtersButton.classList.remove('is-filtered');
                  cards.forEach(card => {
                    const selected = card.dataset.roomCard === id;
                    card.setAttribute('aria-expanded', String(selected));
                    if (selected) detailSymbol.replaceChildren(card.querySelector('.ce-room-symbol').cloneNode(true));
                  });
                  render();
                };
                cards.forEach(card => card.addEventListener('click', () => {
                  state.date = consultationRoomsWorkspace.dataset.defaultDate;
                  selectRoom(card.dataset.roomCard);
                  detail.showModal();
                  detail.scrollTop = 0;
                }));
                roomSelect.addEventListener('change', () => selectRoom(roomSelect.value));
                consultationRoomsWorkspace.querySelector('[data-room-close]').addEventListener('click', () => detail.close());
                detail.addEventListener('close', () => {
                  if (detail.open) return;
                  cards.forEach(card => card.setAttribute('aria-expanded', 'false'));
                  closeRowMenus();
                  moreMenu.hidden = true;
                  moreButton.setAttribute('aria-expanded', 'false');
                });
                filtersButton.addEventListener('click', () => {
                  filters.hidden = !filters.hidden;
                  filtersButton.setAttribute('aria-expanded', String(!filters.hidden));
                });
                specialtySelect?.addEventListener('change', () => {
                  state.specialty = specialtySelect.value;
                  filtersButton.classList.toggle('is-filtered', Boolean(state.specialty));
                  render();
                });
                consultationRoomsWorkspace.querySelector('[data-unit-room-date-previous]')?.addEventListener('click', () => moveDate(-1));
                consultationRoomsWorkspace.querySelector('[data-unit-room-date-next]')?.addEventListener('click', () => moveDate(1));
                consultationRoomsWorkspace.querySelector('[data-unit-room-date-today]')?.addEventListener('click', () => {
                  state.date = consultationRoomsWorkspace.dataset.defaultDate;
                  render();
                });
                moreButton?.addEventListener('click', () => {
                  const willOpen = moreMenu?.hidden ?? false;
                  if (moreMenu) moreMenu.hidden = !willOpen;
                  moreButton.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                });
                consultationRoomsWorkspace.querySelectorAll('[data-unit-room-show-calendar]').forEach(button => button.addEventListener('click', () => {
                  detail.close();
                  consultationCalendar?.selectRoom?.(state.roomId, state.date);
                  setConsultationSection('agenda');
                }));
                consultationRoomsWorkspace.addEventListener('click', (event) => {
                  const viewButton = event.target.closest('[data-unit-room-appointment-view]');
                  if (viewButton) {
                    consultationCalendar?.appointmentFlow?.open(viewButton.dataset.unitRoomAppointmentView);
                    return;
                  }
                  const menuButton = event.target.closest('[data-unit-room-appointment-menu]');
                  if (menuButton) {
                    const menu = menuButton.parentElement?.querySelector('[data-unit-room-row-menu]');
                    const willOpen = menu?.hidden ?? false;
                    closeRowMenus(menu);
                    if (menu) menu.hidden = !willOpen;
                    menuButton.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    return;
                  }
                  const actionButton = event.target.closest('[data-unit-room-appointment-action]');
                  if (actionButton && !actionButton.disabled) {
                    closeRowMenus();
                    consultationCalendar?.appointmentFlow?.[actionButton.dataset.unitRoomAppointmentAction]?.(actionButton.dataset.appointmentId);
                  }
                });
                document.addEventListener('click', (event) => {
                  if (moreMenu && !event.target.closest('.unit-consultation-room-more')) {
                    moreMenu.hidden = true;
                    moreButton?.setAttribute('aria-expanded', 'false');
                  }
                  if (!event.target.closest('.unit-consultation-room-row-more')) closeRowMenus();
                });
                consultationRoomsWorkspace.addEventListener('keydown', (event) => {
                  if (event.key !== 'Escape') return;
                  if (!detail.open) {
                    if (!options.hidden) optionsButton.click();
                    return;
                  }
                  event.preventDefault();
                  const openRowButton = consultationRoomsWorkspace.querySelector('[data-unit-room-appointment-menu][aria-expanded="true"]');
                  if (moreMenu && !moreMenu.hidden) {
                    moreMenu.hidden = true;
                    moreButton.setAttribute('aria-expanded', 'false');
                    moreButton.focus();
                  } else if (openRowButton) {
                    openRowButton.focus();
                    closeRowMenus();
                  } else if (!filters.hidden) {
                    filtersButton.click();
                    filtersButton.focus();
                  } else {
                    detail.close();
                  }
                });
                consultationRoomsWorkspace.refresh = render;
                render();
              };
              const setConsultationSection = (key) => {
                if (key !== 'rooms') consultationRoomsWorkspace?.querySelector('[data-unit-room-detail][open]')?.close();
                consultationTabs.forEach((tab) => {
                  const active = tab.dataset.unitConsultationTab === key;
                  tab.classList.toggle('is-active', active);
                  tab.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                consultationViews.forEach((view) => {
                  view.hidden = view.dataset.unitConsultationView !== key;
                });

                const consultationPanel = root.querySelector('[data-unit-consultation-panel]');
                const toggle = consultationPanel?.querySelector('[data-unit-service-operation-toggle]');
                if (toggle) {
                  const operationOpen = key === 'home';
                  toggle.setAttribute('aria-expanded', String(operationOpen));
                  toggle.querySelector('span').textContent = operationOpen ? 'Volver a la agenda' : 'Ver operación';
                }

                if (key === 'home') {
                  const operation = consultationPanel?.querySelector('[data-unit-service-operation]');
                  if (operation) applyFilters(operation);
                }
                if (key === 'rooms') consultationRoomsWorkspace?.refresh?.();
              };
              const initializeRequestBoards = () => {
                root.querySelectorAll('[data-unit-request-board]').forEach((board) => {
                  const filters = [...board.querySelectorAll('[data-unit-request-filter]')];
                  const rows = [...board.querySelectorAll('[data-unit-request-row]')];
                  const noResults = board.querySelector('[data-unit-request-no-results]');
                  const dialog = board.querySelector('[data-unit-nutrition-dialog]');
                  const openButton = board.querySelector('[data-unit-nutrition-open]');
                  const showNutritionDialog = () => {
                    if (!dialog || dialog.open) return;
                    dialog.showModal();
                    window.requestAnimationFrame(() => {
                      const shell = dialog.querySelector('.unit-consultation-flow-shell');
                      if (shell) shell.scrollTop = 0;
                      dialog.querySelector('[data-unit-nutrition-close]')?.focus({ preventScroll: true });
                    });
                  };

                  const applyRequestFilter = (filter) => {
                    const categories = filter === 'all' ? [] : filter.split(',');
                    let visible = 0;
                    filters.forEach((button) => {
                      const active = button.dataset.unitRequestFilter === filter;
                      button.classList.toggle('is-active', active);
                      button.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    rows.forEach((row) => {
                      const matches = filter === 'all'
                        || (filter === 'messages' ? Number(row.dataset.messageCount) > 0
                          : filter === 'adjustments' ? Number(row.dataset.adjustmentCount) > 0
                            : categories.includes(row.dataset.category));
                      row.hidden = !matches;
                      if (matches && !row.classList.contains('drsam-table-filter-hidden')) visible += 1;
                    });
                    if (noResults) noResults.hidden = rows.length === 0 || visible > 0;
                    board.dataset.activeFilter = filter;
                  };

                  filters.forEach((button) => button.addEventListener('click', () => {
                    applyRequestFilter(button.dataset.unitRequestFilter);
                  }));
                  board.addEventListener('drsam:filtered', () => applyRequestFilter(board.dataset.activeFilter || 'all'));
                  board.addEventListener('unit:request-interactions-updated', () => {
                    const messageTotal = board.querySelector('[data-request-message-total]');
                    const adjustmentTotal = board.querySelector('[data-request-adjustment-total]');
                    if (messageTotal) messageTotal.textContent = rows.filter(row => Number(row.dataset.messageCount) > 0).length;
                    if (adjustmentTotal) adjustmentTotal.textContent = rows.filter(row => Number(row.dataset.adjustmentCount) > 0).length;
                    applyRequestFilter(board.dataset.activeFilter || 'all');
                  });
                  board.querySelectorAll('[data-unit-nutrition-status]').forEach((button) => {
                    button.addEventListener('click', () => applyRequestFilter(button.dataset.unitNutritionStatus));
                  });
                  openButton?.addEventListener('click', showNutritionDialog);
                  dialog?.querySelectorAll('[data-unit-nutrition-close]').forEach((button) => {
                    button.addEventListener('click', () => dialog.close());
                  });
                  dialog?.addEventListener('click', (event) => {
                    if (event.target === dialog) dialog.close();
                  });
                  if (dialog?.hasAttribute('data-open-on-load')) showNutritionDialog();
                  applyRequestFilter('all');
                });
              };
              const bindOperation = (panel) => {
                const overview = panel.querySelector('[data-unit-service-overview]');
                const operation = panel.querySelector('[data-unit-service-operation]');
                const toggle = panel.querySelector('[data-unit-service-operation-toggle]');
                if (!overview || !operation || !toggle) return;

                toggle.addEventListener('click', () => {
                  if (panel.hasAttribute('data-unit-consultation-panel')) {
                    setConsultationSection(operation.hidden ? 'home' : 'agenda');
                    return;
                  }
                  const willOpen = operation.hidden;
                  operation.hidden = !willOpen;
                  overview.hidden = willOpen;
                  toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                  toggle.querySelector('span').textContent = willOpen ? 'Volver al resumen' : 'Ver operación';
                  if (willOpen) applyFilters(operation);
                });
                operation.querySelectorAll('[data-unit-operation-filter]').forEach((input) => {
                  input.addEventListener(input.matches('input[type="search"]') ? 'input' : 'change', () => applyFilters(operation));
                });
                const filterToggle = operation.querySelector('[data-unit-operation-toggle-filters]');
                if (filterToggle) {
                  const extra = document.getElementById(filterToggle.getAttribute('aria-controls'));
                  filterToggle.addEventListener('click', () => {
                    extra.hidden = !extra.hidden;
                    filterToggle.setAttribute('aria-expanded', String(!extra.hidden));
                  });
                  operation.querySelector('[data-unit-operation-clear]').addEventListener('click', () => {
                    operation.querySelectorAll('[data-unit-operation-filter]').forEach((input) => { input.value = ''; });
                    applyFilters(operation);
                    filterToggle.focus();
                  });
                  operation.addEventListener('click', (event) => {
                    const link = event.target.closest('[data-unit-operation-appointment]');
                    if (!link || !consultationCalendar?.appointmentFlow || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    consultationCalendar.appointmentFlow.open(link.dataset.unitOperationAppointment);
                  });
                }
                operation.querySelectorAll('[data-unit-status-filter]').forEach((button) => {
                  button.addEventListener('click', () => {
                    const status = operation.querySelector('[data-unit-operation-filter="status"]');
                    if (!status) return;
                    status.value = button.dataset.unitStatusFilter;
                    applyFilters(operation);
                  });
                });
              };
              const setActive = (id) => {
                serviceSelect.value = id;
                panels.forEach(panel => panel.hidden = panel.dataset.unitServicePanel !== id);
                const url = new URL(window.location.href);
                url.searchParams.set('service', id);
                window.history.replaceState({}, '', url);
              };
              initializeConsultationCalendar();
              initializeConsultationRooms();
              @if ($showConsultationRooms)
                setConsultationSection('rooms');
              @endif
              initializeRequestBoards();
              panels.forEach(bindOperation);
              consultationTabs.forEach((tab) => tab.addEventListener('click', () => {
                setConsultationSection(tab.dataset.unitConsultationTab);
                tab.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
              }));
              serviceSelect?.addEventListener('change', () => setActive(serviceSelect.value));
              const serviceCatalogFilters = [...root.querySelectorAll('[data-unit-service-catalog-status]')];
              let serviceCatalogStatus = 'all';
              const filterServiceCatalog = () => {
                const query = (serviceCatalogSearch?.value ?? '').trim().toLocaleLowerCase('es');
                let visible = 0;
                serviceCatalogRows.forEach((row) => {
                  row.hidden = (query !== '' && !row.textContent.toLocaleLowerCase('es').includes(query))
                    || (serviceCatalogStatus !== 'all' && row.dataset.status !== serviceCatalogStatus);
                  if (!row.hidden) visible++;
                });
                const empty = root.querySelector('[data-unit-service-catalog-empty]');
                if (empty) empty.hidden = visible !== 0;
              };
              serviceCatalogSearch?.addEventListener('input', filterServiceCatalog);
              serviceCatalogFilters.forEach(button => button.addEventListener('click', () => {
                serviceCatalogStatus = button.dataset.unitServiceCatalogStatus;
                serviceCatalogFilters.forEach(filter => {
                  filter.classList.toggle('is-active', filter === button);
                  filter.setAttribute('aria-pressed', String(filter === button));
                });
                filterServiceCatalog();
              }));
              root.querySelectorAll('[data-unit-open-service]').forEach((button) => button.addEventListener('click', () => {
                setActive(button.dataset.unitOpenService);
                serviceSelect.focus();
              }));
            }

            document.querySelectorAll('[data-open-service-catalog]').forEach((button) => {
              button.addEventListener('click', () => document.querySelector(`[data-service-catalog-dialog="${button.dataset.openServiceCatalog}"]`).showModal());
            });
            document.querySelectorAll('[data-service-catalog-dialog]').forEach((dialog) => {
              dialog.querySelector('[data-close-service-catalog]').addEventListener('click', () => dialog.close());
              dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
            });
          })();
        </script>
      @endif

      @if ($section === 'catalog')
        @php
          $procedureAreaCount = collect(data_get($unit->metadata, 'procedure_areas', []))->count();
          $catalogModules = collect([
            ['section' => 'users', 'name' => 'Usuarios', 'description' => 'Perfiles, areas y autorizaciones operativas.', 'group' => 'operation', 'group_label' => 'Operacion', 'count' => $unit->operationalProfiles->count()],
            ['section' => 'patients', 'name' => 'Pacientes', 'description' => 'Pacientes atendidos y vinculados con la unidad.', 'group' => 'clinical', 'group_label' => 'Clinico', 'count' => $patients->count()],
            ['section' => 'doctors', 'name' => 'Medicos', 'description' => 'Personal medico adscrito y sus autorizaciones.', 'group' => 'clinical', 'group_label' => 'Clinico', 'count' => $unit->doctors->count()],
            ['section' => 'specialties', 'name' => 'Especialidades', 'description' => 'Especialidades disponibles desde el catalogo institucional.', 'group' => 'clinical', 'group_label' => 'Clinico', 'count' => $specialties->count()],
            ['section' => 'external-pharmacy', 'name' => 'Farmacia Externa', 'description' => 'Insumos institucionales habilitados para consulta.', 'group' => 'pharmacy', 'group_label' => 'Farmacia', 'count' => $externalPharmacyCatalog->count()],
            ['section' => 'procedure-areas', 'name' => 'Áreas operativas y equipamiento', 'description' => 'Consultorios, salas y subunidades asistenciales.', 'group' => 'operation', 'group_label' => 'Operacion', 'count' => $procedureAreaCount],
            ['section' => 'medications', 'name' => 'Medicamentos', 'description' => 'Catalogo farmacologico institucional y universal.', 'group' => 'pharmacy', 'group_label' => 'Farmacia', 'count' => $medicationCatalog->count()],
          ]);
        @endphp
        <div class="unit-catalog-screen" data-unit-catalog-screen>
          <section class="unit-service-panel-header unit-catalog-info-card" data-unit-catalog-info>
            <div class="unit-service-panel-copy">
              <h2>Catalogo de la unidad</h2>
              <p>Accesos operativos, clinicos, asistenciales y farmaceuticos</p>
              <div class="unit-service-panel-badges">
                <span class="unit-native-status">Activo</span>
                <span>{{ $catalogModules->count() }} catalogos disponibles</span>
              </div>
            </div>
          </section>

          <div class="unit-catalog-toolbar" data-unit-catalog-controls>
            <div class="unit-nutrition-request-tabs" role="tablist" aria-label="Filtrar catalogos">
              <button type="button" class="is-active" data-unit-catalog-group="all" role="tab" aria-selected="true">Todos</button>
              <button type="button" data-unit-catalog-group="operation" role="tab" aria-selected="false">Operacion</button>
              <button type="button" data-unit-catalog-group="clinical" role="tab" aria-selected="false">Clinicos</button>
              <button type="button" data-unit-catalog-group="pharmacy" role="tab" aria-selected="false">Farmacia</button>
            </div>
            <div class="unit-catalog-toolbar-actions">
              <label class="unit-catalog-search">
                <span class="sr-only">Buscar catalogo</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" placeholder="Buscar catalogo" data-unit-catalog-search>
              </label>
              <button type="button" class="unit-catalog-secondary-action" data-unit-catalog-export>Descargar catalogo</button>
            </div>
          </div>

          <section class="unit-native-table-card unit-catalog-content-card" data-unit-catalog-content>
            <div class="unit-native-table-scroll">
              <table class="unit-native-table unit-catalog-overview-table" data-unit-catalog-table>
                <thead><tr><th>Catalogo</th><th>Ambito</th><th>Registros</th><th>Estatus</th><th>Acciones</th></tr></thead>
                <tbody>
                  @foreach ($catalogModules as $module)
                    <tr data-unit-catalog-row data-group="{{ $module['group'] }}" data-status="active">
                      <td><strong>{{ $module['name'] }}</strong><small>{{ $module['description'] }}</small></td>
                      <td>{{ $module['group_label'] }}</td>
                      <td>{{ $module['count'] }}</td>
                      <td><span class="unit-native-status">Disponible</span></td>
                      <td><a class="unit-native-button" href="{{ route('unit.dashboard', ['unit' => $unit->id, 'section' => $module['section']]) }}">Abrir</a></td>
                    </tr>
                  @endforeach
                  <tr data-unit-catalog-empty hidden><td colspan="5" class="unit-native-empty">No se encontraron catalogos.</td></tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      @endif

      @if ($section === 'users')
        @include('unit._users')
      @endif

      @if ($section === 'patients')
        @php $patientCatalogUrl = route('unit.dashboard', ['unit' => $unit->id, 'section' => 'patients']); @endphp
        <div class="unit-catalog-screen" data-unit-catalog-screen data-unit-patient-panel="catalog">
          <section class="unit-service-panel-header unit-catalog-info-card" data-unit-catalog-info>
            <div class="unit-service-panel-copy">
              <h2>Pacientes</h2>
              <p>Catálogo compartido con todas las áreas operativas de la unidad</p>
              <div class="unit-service-panel-badges">
                <span class="unit-native-status">Activo</span>
                <span>{{ $patients->count() }} pacientes registrados</span>
              </div>
            </div>
          </section>

          <div class="unit-catalog-toolbar" data-unit-catalog-controls>
            <div class="unit-nutrition-request-tabs" role="tablist" aria-label="Filtrar pacientes">
              <button type="button" class="is-active" data-unit-catalog-status="all" role="tab" aria-selected="true">Todos</button>
              <button type="button" data-unit-catalog-status="active" role="tab" aria-selected="false">Activos <span>{{ $patients->where('status', 'active')->count() }}</span></button>
              <button type="button" data-unit-catalog-status="inactive" role="tab" aria-selected="false">Inactivos <span>{{ $patients->where('status', 'inactive')->count() }}</span></button>
            </div>
            <div class="unit-catalog-toolbar-actions">
              <label class="unit-catalog-search">
                <span class="sr-only">Buscar paciente</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" placeholder="Buscar paciente" data-unit-catalog-search>
              </label>
              <button type="button" class="unit-catalog-secondary-action" data-unit-catalog-export>Descargar catalogo</button>
              <a class="unit-catalog-primary-action" href="{{ $patientCatalogUrl }}&modal=patient">+ Nuevo paciente</a>
            </div>
          </div>

          <section class="unit-native-table-card unit-catalog-content-card" data-unit-catalog-content>
            <div class="unit-native-table-scroll">
              @include('patients._catalog-table', ['patientWorkspace' => 'unit'])
            </div>
          </section>
        </div>
        @include('patients._editor', ['patientWorkspace' => 'unit', 'patientUnit' => $unit])
      @endif

      @if ($section === 'patients')
        @include('unit._patient_sections')
      @endif

      @if ($section === 'doctors')
        <div class="unit-catalog-screen" data-unit-catalog-screen>
          <section class="unit-service-panel-header unit-catalog-info-card" data-unit-catalog-info>
            <div class="unit-service-panel-copy">
              <h2>Medicos</h2>
              <p>Personal medico, especialidades y autorizaciones de servicio</p>
              <div class="unit-service-panel-badges">
                <span class="unit-native-status">Activo</span>
                <span>{{ $unit->doctors->count() }} medicos adscritos</span>
              </div>
            </div>
          </section>

          <div class="unit-catalog-toolbar" data-unit-catalog-controls>
            <div class="unit-catalog-filter-row">
            @include('unit._clinical-tabs')
            <div class="unit-nutrition-request-tabs" role="tablist" aria-label="Filtrar medicos">
              <button type="button" class="is-active" data-unit-catalog-status="all" role="tab" aria-selected="true">Todos</button>
              <button type="button" data-unit-catalog-status="active" role="tab" aria-selected="false">Activos <span>{{ $unit->doctors->where('status', 'active')->count() }}</span></button>
              <button type="button" data-unit-catalog-status="pending" role="tab" aria-selected="false">Pendientes <span>{{ $unit->doctors->where('status', 'pending')->count() }}</span></button>
              <button type="button" data-unit-catalog-status="inactive" role="tab" aria-selected="false">Inactivos <span>{{ $unit->doctors->where('status', 'inactive')->count() }}</span></button>
            </div>
            </div>
            <div class="unit-catalog-toolbar-actions">
              <label class="unit-catalog-search">
                <span class="sr-only">Buscar medico</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" placeholder="Buscar medico" data-unit-catalog-search>
              </label>
              <button type="button" class="unit-catalog-secondary-action" data-doctor-export>Descargar catalogo</button>
              <button type="button" class="unit-nutrition-new-request" data-open-doctor-dialog><span aria-hidden="true">+</span>Nuevo medico</button>
            </div>
          </div>

        <section class="unit-native-table-card unit-catalog-content-card" data-unit-catalog-content>
          <div class="unit-native-table-scroll">
            <table class="unit-native-table unit-doctors-table" data-unit-catalog-table>
              <thead><tr><th>Medico</th><th>Cedula</th><th>Especialidad</th><th>Servicio</th><th>Autorizacion</th><th>Acciones</th></tr></thead>
              <tbody>
                @forelse ($unit->doctors as $doctor)
                  <tr data-doctor-row data-unit-catalog-row data-status="{{ $doctor->status }}">
                    <td><strong>{{ $doctor->full_name }}</strong><small>{{ $doctor->subspecialty ?? 'Atencion clinica' }}</small><span>Usuario plataforma: {{ $doctor->user?->username ?? data_get($doctor->metadata, 'platform_user', 'Sin usuario de plataforma') }}</span></td>
                    <td>{{ $doctor->professional_license ?? 'Sin cedula' }}</td>
                    <td>{{ $doctor->specialty ?? 'Sin especialidad' }}</td>
                    <td>{{ $doctor->service_name ?? 'Sin servicio' }}</td>
                    <td><span @class(['unit-native-status', 'is-warning' => $doctor->status === 'pending'])>{{ $statusText($doctor->status) }}</span></td>
                    <td><button type="button">Editar autorizaciones</button><form method="post" action="{{ route('unit.doctors.destroy', $doctor) }}" onsubmit="return confirm('Â¿Eliminar este medico?')">@csrf @method('delete')<button type="submit">Eliminar</button></form></td>
                  </tr>
                  <tr class="unit-doctor-authorization-row" data-doctor-authorization hidden><td colspan="6">
                    <form method="post" action="{{ route('unit.doctors.authorizations.update', $doctor) }}" class="unit-doctor-authorization-form">
                      @csrf @method('put')
                      <header><strong>Editar autorizaciones</strong><span>{{ $doctor->full_name }}</span></header>
                      <label>Estatus de autorizacion<select name="status"><option value="active" @selected($doctor->status === 'active')>Autorizado</option><option value="pending" @selected($doctor->status === 'pending')>Pendiente</option><option value="inactive" @selected($doctor->status === 'inactive')>Inactivo</option></select></label>
                      <fieldset><legend>Servicios autorizados</legend><div class="unit-native-choice-grid">
                        @php
                          $authorizedServices = data_get($doctor->metadata, 'services', [$doctor->service_name]);
                        @endphp
                        @forelse ($unit->contractedServices->pluck('service.name')->filter()->unique()->values() as $serviceName)
                          <label><input type="checkbox" name="services[]" value="{{ $serviceName }}" @checked(in_array($serviceName, $authorizedServices, true))><span><strong>{{ $serviceName }}</strong><small>Servicio habilitado para este medico.</small></span></label>
                        @empty
                          @foreach ($serviceChoices as $serviceName)<label><input type="checkbox" name="services[]" value="{{ $serviceName }}" @checked(in_array($serviceName, $authorizedServices, true))><span><strong>{{ $serviceName }}</strong><small>Servicio habilitado para este medico.</small></span></label>@endforeach
                        @endforelse
                      </div></fieldset>
                      <div class="unit-doctor-authorization-actions"><button type="submit">Guardar autorizaciones</button><button type="button" data-close-doctor-authorization>Regresar</button></div>
                    </form>
                  </td></tr>
                @empty
                  <tr><td colspan="6" class="unit-native-empty">Sin medicos adscritos registrados.</td></tr>
                @endforelse
                <tr data-unit-catalog-empty hidden><td colspan="6" class="unit-native-empty">No se encontraron medicos.</td></tr>
              </tbody>
            </table>
          </div>
        </section>

        <dialog class="unit-doctor-create-dialog" data-doctor-dialog aria-labelledby="unit-doctor-dialog-title">
          <form method="post" action="{{ route('unit.doctors.store') }}" class="unit-doctor-dialog-form">
            @csrf
            <input type="hidden" name="_doctor_form" value="1">
            <header class="unit-doctor-dialog-header">
              <div><h2 id="unit-doctor-dialog-title">Nuevo medico adscrito</h2><p>Complete la informacion del medico para registrarlo en el sistema.</p></div>
              <button type="button" class="unit-doctor-dialog-close" data-close-doctor-dialog aria-label="Cerrar" title="Cerrar">&times;</button>
            </header>
            <div class="unit-doctor-dialog-body">
              @if (old('_doctor_form') && $errors->any())
                <div class="unit-doctor-dialog-errors" role="alert"><strong>No se pudo guardar el medico.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
              @endif
              <label><span>Nombre <em aria-hidden="true">*</em></span><input name="first_name" value="{{ old('first_name') }}" placeholder="Ej. Juan" required></label>
              <label><span>Apellido <em aria-hidden="true">*</em></span><input name="last_name" value="{{ old('last_name') }}" placeholder="Ej. Perez" required></label>
              <label><span>Usuario de la plataforma</span><input name="platform_user" value="{{ old('platform_user') }}" placeholder="Ej. juan.perez"></label>
              <label><span>Cedula profesional <em aria-hidden="true">*</em></span><input name="professional_license" value="{{ old('professional_license') }}" placeholder="Ej. 12345678" required></label>
              <label><span>Especialidad <em aria-hidden="true">*</em></span><select name="specialty" required><option value="">Selecciona una especialidad</option>@foreach ($specialties->pluck('specialty')->filter()->unique()->sort() as $specialty)<option value="{{ $specialty }}" @selected(old('specialty') === $specialty)>{{ $specialty }}</option>@endforeach</select></label>
              <label>Subespecialidad<input name="subspecialty" value="{{ old('subspecialty') }}"></label>
              <fieldset class="wide">
                <legend>Servicio adscrito <em aria-hidden="true">*</em></legend>
                <div class="unit-native-choice-grid">
                  @forelse ($unit->contractedServices as $contract)
                    <label><input type="checkbox" name="services[]" value="{{ $contract->service?->name }}" @checked(in_array($contract->service?->name, (array) old('services', old('_doctor_form') ? [] : [$unit->contractedServices->first()?->service?->name]), true))><span><strong>{{ $contract->service?->name }}</strong><small>Servicio habilitado para adscripcion medica.</small></span></label>
                  @empty
                    @foreach ($serviceChoices as $choice)<label><input type="checkbox" name="services[]" value="{{ $choice }}" @checked(in_array($choice, (array) old('services', old('_doctor_form') ? [] : [$serviceChoices[0] ?? null]), true))><span><strong>{{ $choice }}</strong><small>Servicio habilitado para adscripcion medica.</small></span></label>@endforeach
                  @endforelse
                </div>
              </fieldset>
            </div>
            <footer class="unit-doctor-dialog-actions"><button type="button" data-close-doctor-dialog>Cancelar</button><button type="submit" class="is-primary">Guardar</button></footer>
          </form>
        </dialog>
        <dialog class="unit-doctor-success-dialog" data-doctor-success-dialog aria-labelledby="unit-doctor-success-title">
          <button type="button" class="unit-doctor-dialog-close" data-close-doctor-success aria-label="Cerrar" title="Cerrar">&times;</button>
          <span class="unit-doctor-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m7 12 3 3 7-7"/></svg></span>
          <h2 id="unit-doctor-success-title">Guardado con éxito</h2>
          <p>El medico fue registrado correctamente.</p>
          <button type="button" class="unit-doctor-success-action" data-close-doctor-success>Cerrar</button>
        </dialog>
        </div>
        <script>
          document.querySelector('[data-doctor-export]').addEventListener('click', () => { const rows=[['Medico','Cedula','Especialidad','Servicio','Autorizacion']]; document.querySelectorAll('[data-doctor-row]').forEach(row => rows.push([...row.cells].slice(0,5).map(cell => cell.innerText.trim()))); const blob=new Blob([rows.map(row=>row.map(value=>`"${value.replaceAll('"','""')}"`).join(',')).join('\n')],{type:'text/csv;charset=utf-8'}); const link=document.createElement('a'); link.href=URL.createObjectURL(blob); link.download='catalogo-medicos.csv'; link.click(); URL.revokeObjectURL(link.href); });
          document.querySelectorAll('[data-doctor-row]').forEach(row => { const panel = row.nextElementSibling; const editButton = row.querySelector('td:last-child > button'); editButton?.addEventListener('click', () => { document.querySelectorAll('[data-doctor-authorization]').forEach(item => item.hidden = item !== panel); panel.hidden = false; }); panel?.querySelector('[data-close-doctor-authorization]')?.addEventListener('click', () => panel.hidden = true); });
          const doctorDialog = document.querySelector('[data-doctor-dialog]');
          const doctorSuccessDialog = document.querySelector('[data-doctor-success-dialog]');
          document.querySelector('[data-open-doctor-dialog]')?.addEventListener('click', () => doctorDialog?.showModal());
          doctorDialog?.querySelectorAll('[data-close-doctor-dialog]').forEach(button => button.addEventListener('click', () => doctorDialog.close()));
          doctorSuccessDialog?.querySelectorAll('[data-close-doctor-success]').forEach(button => button.addEventListener('click', () => doctorSuccessDialog.close()));
          @if (old('_doctor_form') && $errors->any())
            doctorDialog?.showModal();
          @elseif (session('doctor_created'))
            doctorSuccessDialog?.showModal();
          @endif
        </script>
      @endif

      @if ($section === 'specialties')
        <div class="unit-catalog-screen" data-unit-catalog-screen>
          <section class="unit-service-panel-header unit-catalog-info-card" data-unit-catalog-info>
            <div class="unit-service-panel-copy">
              <h2>Especialidades</h2>
              <p>Especialidades habilitadas desde el catalogo de la institucion</p>
              <div class="unit-service-panel-badges">
                <span class="unit-native-status">Activo</span>
                <span>{{ $specialties->count() }} especialidades habilitadas</span>
              </div>
            </div>
          </section>

          <div class="unit-catalog-toolbar" data-unit-catalog-controls>
            <div class="unit-catalog-filter-row">
            @include('unit._clinical-tabs')
            <div class="unit-nutrition-request-tabs" role="tablist" aria-label="Filtrar especialidades">
              <button type="button" class="is-active" data-unit-catalog-status="all" role="tab" aria-selected="true">Todas</button>
              <button type="button" data-unit-catalog-status="active" role="tab" aria-selected="false">Activas <span>{{ $specialties->where('status', 'active')->count() }}</span></button>
              <button type="button" data-unit-catalog-status="inactive" role="tab" aria-selected="false">Inactivas <span>{{ $specialties->where('status', 'inactive')->count() }}</span></button>
            </div>
            </div>
            <div class="unit-catalog-toolbar-actions">
              <label class="unit-catalog-search">
                <span class="sr-only">Buscar especialidad</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" placeholder="Buscar especialidad" data-unit-catalog-search>
              </label>
              <button type="button" class="unit-catalog-secondary-action" data-unit-catalog-export>Descargar catalogo</button>
            </div>
          </div>

          <section class="unit-native-table-card unit-catalog-content-card" data-unit-catalog-content>
            <div class="unit-native-table-scroll">
              <table class="unit-native-table" data-unit-catalog-table>
                <thead><tr><th>No.</th><th>Especialidad</th><th>Estatus</th></tr></thead>
                <tbody>
                  @forelse ($specialties as $service)
                    <tr data-unit-catalog-row data-status="{{ $service->status }}">
                      <td>{{ $loop->iteration }}</td>
                      <td><strong>{{ $service->specialty ?? $service->name }}</strong><span>{{ $unit->institution?->name ?? 'Institucion' }} - Catalogo institucional</span></td>
                      <td><span class="unit-native-status">{{ $statusText($service->status) }}</span></td>
                    </tr>
                  @empty
                    <tr><td colspan="3" class="unit-native-empty">Sin especialidades habilitadas.</td></tr>
                  @endforelse
                  <tr data-unit-catalog-empty hidden><td colspan="3" class="unit-native-empty">No se encontraron especialidades.</td></tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      @endif

      @if ($section === 'procedure-areas')
        @php
          $procedureCatalogs = \App\Support\UnitAreaCatalog::definitions();
          $procedureAreas = \App\Support\UnitAreaCatalog::records($unit);
          $allProcedureAreas = $procedureAreas
              ->filter(fn ($area) => array_key_exists((string) data_get($area, 'type'), $procedureCatalogs))
              ->values();
          $requestedProcedureCatalog = request('create') ?: request('catalog');
          $editingProcedureArea = request('edit') ? $procedureAreas->firstWhere('id', request('edit')) : null;
          $editingProcedureCatalog = data_get($editingProcedureArea, 'type');
          $activeProcedureCatalog = $requestedProcedureCatalog === 'all'
              ? 'all'
              : (($requestedProcedureCatalog && array_key_exists($requestedProcedureCatalog, $procedureCatalogs))
                  ? $requestedProcedureCatalog
                  : (($editingProcedureCatalog && array_key_exists($editingProcedureCatalog, $procedureCatalogs)) ? $editingProcedureCatalog : 'all'));
          $scheduleDays = ['monday' => 'Lunes', 'tuesday' => 'Martes', 'wednesday' => 'Miercoles', 'thursday' => 'Jueves', 'friday' => 'Viernes', 'saturday' => 'Sabado', 'sunday' => 'Domingo'];
          $oldProcedureCatalog = (string) old('type', '');
          $initialProcedureCreateCatalog = array_key_exists($oldProcedureCatalog, $procedureCatalogs)
              ? $oldProcedureCatalog
              : (array_key_exists($activeProcedureCatalog, $procedureCatalogs) ? $activeProcedureCatalog : array_key_first($procedureCatalogs));
          $openProcedureCreateDialog = array_key_exists((string) request('create'), $procedureCatalogs)
              || ($errors->any() && ! $editingProcedureArea && array_key_exists($oldProcedureCatalog, $procedureCatalogs));
          $openProcedureEditDialog = (bool) $editingProcedureArea;
          $procedureAreaPayload = $procedureAreas->mapWithKeys(fn ($area) => [(string) data_get($area, 'id') => $area])->all();
          $editingProcedureLabel = $editingProcedureCatalog && array_key_exists($editingProcedureCatalog, $procedureCatalogs)
              ? $procedureCatalogs[$editingProcedureCatalog]['singular']
              : 'subunidad';
          $editingResponsible = old('responsible', data_get($editingProcedureArea, 'responsible', ''));
        @endphp
        <div class="unit-catalog-screen unit-procedure-screen" data-unit-catalog-screen>
          <section class="unit-service-panel-header unit-catalog-info-card" data-unit-catalog-info>
            <div class="unit-service-panel-copy">
              <h2>Áreas operativas y equipamiento</h2>
              <p>Consultorios, salas y subunidades asistenciales de la unidad</p>
              <div class="unit-service-panel-badges">
                <span class="unit-native-status">Activo</span>
                <span>{{ $allProcedureAreas->count() }} subunidades registradas</span>
              </div>
            </div>
          </section>

          <div class="unit-area-workspace-switch" role="tablist" aria-label="Vista del área">
            <button type="button" role="tab" aria-selected="true" data-area-workspace="catalog">Catálogo</button>
            <button type="button" role="tab" aria-selected="false" data-area-workspace="operation">Operación</button>
            <button type="button" role="tab" aria-selected="false" data-area-workspace="validations">Validaciones</button>
          </div>
          @include('unit._area-validations')
          <section class="unit-area-operation-pane" data-area-pane="operation" hidden>
            <p class="unit-area-operation-placeholder" data-area-operation-placeholder>Selecciona un área del carrusel para consultar su operación.</p>
            <iframe title="Operación del área seleccionada" data-unit-operation-frame hidden></iframe>
          </section>
          <div class="unit-catalog-toolbar unit-procedure-toolbar" data-unit-catalog-controls data-area-pane="catalog">
            <div class="unit-catalog-toolbar-actions">
              <button type="button" class="unit-catalog-secondary-action" data-procedure-toolbar-export>Descargar catalogo</button>
              @foreach ($procedureCatalogs as $catalogKey => $catalog)
                <a class="unit-nutrition-new-request"
                   href="{{ route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'create' => $catalogKey]) }}"
                   @if ($catalogKey === 'consulting') data-room-create aria-haspopup="dialog" aria-controls="unit-new-room" @else data-procedure-create @endif
                   data-procedure-create-toolbar="{{ $catalogKey }}"
                   data-procedure-create-category="{{ $catalogKey }}"
                   data-procedure-create-label="{{ ucfirst($catalog['singular']) }}"
                   @if (($activeProcedureCatalog === 'all' ? array_key_first($procedureCatalogs) : $activeProcedureCatalog) !== $catalogKey) hidden @endif><span aria-hidden="true">+</span>{{ $catalog['create'] }}</a>
              @endforeach
            </div>
          </div>

        <div class="unit-procedure-catalogs" data-unit-catalog-content data-area-pane="catalog">
          <section class="unit-native-table-card unit-procedure-card" data-procedure-catalog="all" @if ($activeProcedureCatalog !== 'all') hidden @endif>
            <div class="unit-native-table-scroll">
              <table class="unit-native-table unit-procedure-table">
                <caption class="sr-only">Catalogo de subunidades</caption>
                <thead><tr><th>Ubicacion</th><th>Piso</th><th>Numero de unidad</th><th>Capacidad simultanea</th><th>Responsable de area</th><th>Horario de atencion</th><th>Acciones</th></tr></thead>
                <tbody>
                  @forelse ($allProcedureAreas as $area)
                    @php($areaCatalog = $procedureCatalogs[(string) data_get($area, 'type')] ?? null)
                    @php($activeSchedule = collect($area['schedule'] ?? [])->filter(fn ($day) => data_get($day, 'enabled'))->map(fn ($day, $key) => ($scheduleDays[$key] ?? ucfirst($key)).' '.data_get($day, 'start', '08:00').' - '.data_get($day, 'end', '16:00'))->implode(', '))
                    <tr data-procedure-row><td>{{ $area['location'] }}</td><td>{{ $area['floor'] }}</td><td><strong>{{ $area['unit_number'] }}</strong><small>{{ $areaCatalog['button'] ?? 'Subunidad' }}</small></td><td>{{ $area['capacity'] }} {{ $area['capacity'] == 1 ? 'paciente simultaneo' : 'pacientes simultaneos' }}</td><td>{{ $area['responsible'] }}</td><td>{{ $activeSchedule ?: 'Sin horario' }}</td><td><a class="unit-native-button" href="{{ route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'edit' => $area['id']]) }}" data-procedure-edit data-procedure-edit-id="{{ $area['id'] }}" data-procedure-edit-action="{{ route('unit.procedure-areas.update', $area['id']) }}" data-procedure-edit-label="{{ $areaCatalog['singular'] ?? 'subunidad' }}">Editar</a></td></tr>
                  @empty
                    <tr><td colspan="7" class="unit-native-empty">Sin subunidades registradas.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </section>
          @foreach ($procedureCatalogs as $catalogKey => $catalog)
            @php($catalogAreas = $procedureAreas->where('type', $catalogKey)->values())
            <section class="unit-native-table-card unit-procedure-card" data-procedure-catalog="{{ $catalogKey }}" @if ($catalogKey !== $activeProcedureCatalog) hidden @endif>
              <div class="unit-native-table-scroll">
                <table class="unit-native-table unit-procedure-table">
                  <caption class="sr-only">{{ $catalog['title'] }}</caption>
                  <thead><tr><th>Ubicacion</th><th>Piso</th><th>Numero de unidad</th><th>Capacidad simultanea</th><th>Responsable de area</th><th>Horario de atencion</th><th>Acciones</th></tr></thead>
                  <tbody>
                    @forelse ($catalogAreas as $area)
                      @php($activeSchedule = collect($area['schedule'] ?? [])->filter(fn ($day) => data_get($day, 'enabled'))->map(fn ($day, $key) => ($scheduleDays[$key] ?? ucfirst($key)).' '.data_get($day, 'start', '08:00').' - '.data_get($day, 'end', '16:00'))->implode(', '))
                      <tr data-procedure-row><td>{{ $area['location'] }}</td><td>{{ $area['floor'] }}</td><td><strong>{{ $area['unit_number'] }}</strong><small>{{ $catalog['button'] }}</small></td><td>{{ $area['capacity'] }} {{ $area['capacity'] == 1 ? 'paciente simultaneo' : 'pacientes simultaneos' }}</td><td>{{ $area['responsible'] }}</td><td>{{ $activeSchedule ?: 'Sin horario' }}</td><td><a class="unit-native-button" href="{{ route('unit.dashboard', ['unit' => $unit->id, 'section' => 'procedure-areas', 'edit' => $area['id']]) }}" data-procedure-edit data-procedure-edit-id="{{ $area['id'] }}" data-procedure-edit-action="{{ route('unit.procedure-areas.update', $area['id']) }}" data-procedure-edit-label="{{ $catalog['singular'] }}">Editar</a></td></tr>
                    @empty
                      <tr><td colspan="7" class="unit-native-empty">{{ $catalog['empty'] }}</td></tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </section>
          @endforeach
        </div>
        </div>

        <dialog class="unit-procedure-dialog"
                data-procedure-create-dialog
                aria-labelledby="unit-procedure-dialog-title"
                @if ($openProcedureCreateDialog && $initialProcedureCreateCatalog !== 'consulting') data-open-on-load @endif>
          <form method="post" action="{{ route('unit.procedure-areas.store') }}" class="unit-procedure-dialog-form" data-procedure-create-form>
            @csrf
            <header class="unit-procedure-dialog-header">
              <span class="unit-procedure-dialog-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"/><path d="M16 9h2a2 2 0 0 1 2 2v10"/><path d="M8 7h4M8 11h4M8 15h4M2 21h20"/></svg>
              </span>
              <div>
                <strong id="unit-procedure-dialog-title">Nueva subunidad</strong>
                <span data-procedure-create-dialog-label>{{ ucfirst($procedureCatalogs[$initialProcedureCreateCatalog]['singular']) }}</span>
              </div>
              <button type="button" class="unit-procedure-dialog-close" data-procedure-dialog-close aria-label="Cerrar" title="Cerrar">&times;</button>
            </header>

            <div class="unit-procedure-dialog-body">
              <input type="hidden" name="unit" value="{{ $unit->id }}">
              <input type="hidden" name="type" value="{{ $initialProcedureCreateCatalog }}" data-procedure-create-type>

              @if (!$roomFormErrors && $errors->any() && array_key_exists($oldProcedureCatalog, $procedureCatalogs))
                <div class="unit-procedure-dialog-error wide" role="alert" data-procedure-edit-error>
                  <strong>No fue posible guardar la subunidad.</strong>
                  <span>{{ $errors->first() }}</span>
                </div>
              @endif

              <label>Ubicacion<input name="location" value="{{ old('location') }}" maxlength="180" autocomplete="off" autofocus required></label>
              <label>Piso<input name="floor" value="{{ old('floor') }}" maxlength="40" autocomplete="off" required></label>
              <label>Numero de unidad<input name="unit_number" value="{{ old('unit_number') }}" maxlength="80" autocomplete="off" required></label>
              <label>Capacidad simultanea de pacientes<input type="number" min="1" max="999" name="capacity" value="{{ old('capacity') }}" required></label>
              <label class="wide">Responsable de area<select name="responsible"><option value="" @selected(old('responsible', '') === '')>Sin responsable asignado</option>@foreach ($unit->operationalProfiles as $profile)<option value="{{ $profile->user?->name }}" @selected(old('responsible') === $profile->user?->name)>{{ $profile->user?->name }}</option>@endforeach</select></label>

              <fieldset class="wide">
                <legend>Horario de atencion de la unidad</legend>
                <div class="unit-procedure-schedule">
                  @foreach ($scheduleDays as $dayKey => $dayLabel)
                    @php($dayEnabled = (bool) old("schedule.$dayKey.enabled", $loop->iteration <= 5))
                    <div @class(['is-enabled' => $dayEnabled]) data-procedure-schedule-day>
                      <label><input type="hidden" name="schedule[{{ $dayKey }}][enabled]" value="0"><input type="checkbox" name="schedule[{{ $dayKey }}][enabled]" value="1" @checked($dayEnabled) data-procedure-schedule-toggle>{{ $dayLabel }}</label>
                      <span aria-hidden="true">+</span>
                      <label>Hora inicio<input type="time" name="schedule[{{ $dayKey }}][start]" value="{{ old("schedule.$dayKey.start", '08:00') }}"></label>
                      <label>Hora fin<input type="time" name="schedule[{{ $dayKey }}][end]" value="{{ old("schedule.$dayKey.end", '16:00') }}"></label>
                    </div>
                  @endforeach
                </div>
              </fieldset>
            </div>

            <footer class="unit-procedure-dialog-actions">
              <button type="button" data-procedure-dialog-close>Cancelar</button>
              <button type="submit" class="is-primary">Guardar subunidad</button>
            </footer>
          </form>
        </dialog>

        <dialog class="unit-procedure-dialog"
                data-procedure-edit-dialog
                aria-labelledby="unit-procedure-edit-dialog-title"
                @if ($openProcedureEditDialog) data-open-on-load @endif>
          <form method="post"
                action="{{ $editingProcedureArea ? route('unit.procedure-areas.update', data_get($editingProcedureArea, 'id')) : '' }}"
                class="unit-procedure-dialog-form"
                data-procedure-edit-form>
            @csrf
            @method('put')
            <header class="unit-procedure-dialog-header">
              <span class="unit-procedure-dialog-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"/><path d="M16 9h2a2 2 0 0 1 2 2v10"/><path d="M8 7h4M8 11h4M8 15h4M2 21h20"/></svg>
              </span>
              <div>
                <strong id="unit-procedure-edit-dialog-title" data-procedure-edit-title>Editar {{ $editingProcedureLabel }}</strong>
                <span data-procedure-edit-dialog-label>Actualiza la informacion de la unidad seleccionada.</span>
              </div>
              <button type="button" class="unit-procedure-dialog-close" data-procedure-edit-dialog-close aria-label="Cerrar" title="Cerrar">&times;</button>
            </header>

            <div class="unit-procedure-dialog-body">
              <input type="hidden" name="unit" value="{{ $unit->id }}">
              <input type="hidden" name="type" value="{{ old('type', $editingProcedureCatalog) }}" data-procedure-edit-type>

              @if ($openProcedureEditDialog && $errors->any())
                <div class="unit-procedure-dialog-error wide" role="alert">
                  <strong>No fue posible guardar los cambios.</strong>
                  <span>{{ $errors->first() }}</span>
                </div>
              @endif

              <label>Ubicacion<input name="location" value="{{ old('location', data_get($editingProcedureArea, 'location', '')) }}" maxlength="180" autocomplete="off" autofocus required></label>
              <label>Piso<input name="floor" value="{{ old('floor', data_get($editingProcedureArea, 'floor', '')) }}" maxlength="40" autocomplete="off" required></label>
              <label>Numero de unidad<input name="unit_number" value="{{ old('unit_number', data_get($editingProcedureArea, 'unit_number', '')) }}" maxlength="80" autocomplete="off" required></label>
              <label>Capacidad simultanea de pacientes<input type="number" min="1" max="999" name="capacity" value="{{ old('capacity', data_get($editingProcedureArea, 'capacity', '')) }}" required></label>
              <label class="wide">Responsable de area<select name="responsible"><option value="" @selected(in_array($editingResponsible, ['', 'Sin responsable'], true))>Sin responsable asignado</option>@foreach ($unit->operationalProfiles as $profile)<option value="{{ $profile->user?->name }}" @selected($editingResponsible === $profile->user?->name)>{{ $profile->user?->name }}</option>@endforeach</select></label>

              <fieldset class="wide">
                <legend>Horario de atencion de la unidad</legend>
                <div class="unit-procedure-schedule">
                  @foreach ($scheduleDays as $dayKey => $dayLabel)
                    @php($dayEnabled = (bool) old("schedule.$dayKey.enabled", data_get($editingProcedureArea, "schedule.$dayKey.enabled", false)))
                    <div @class(['is-enabled' => $dayEnabled]) data-procedure-edit-schedule-day data-procedure-day="{{ $dayKey }}">
                      <label><input type="hidden" name="schedule[{{ $dayKey }}][enabled]" value="0"><input type="checkbox" name="schedule[{{ $dayKey }}][enabled]" value="1" @checked($dayEnabled) data-procedure-edit-schedule-toggle>{{ $dayLabel }}</label>
                      <span aria-hidden="true">+</span>
                      <label>Hora inicio<input type="time" name="schedule[{{ $dayKey }}][start]" value="{{ old("schedule.$dayKey.start", data_get($editingProcedureArea, "schedule.$dayKey.start", '08:00')) }}"></label>
                      <label>Hora fin<input type="time" name="schedule[{{ $dayKey }}][end]" value="{{ old("schedule.$dayKey.end", data_get($editingProcedureArea, "schedule.$dayKey.end", '16:00')) }}"></label>
                    </div>
                  @endforeach
                </div>
              </fieldset>
            </div>

            <footer class="unit-procedure-dialog-actions">
              <button type="button" data-procedure-edit-dialog-close>Cancelar</button>
              <button type="submit" class="is-primary">Guardar cambios</button>
            </footer>
          </form>
        </dialog>
        <script>
          (() => {
            const catalogCards = [...document.querySelectorAll('[data-procedure-catalog]')];
            const createToolbarActions = [...document.querySelectorAll('[data-procedure-create-toolbar]')];
            const exportButton = document.querySelector('[data-procedure-toolbar-export]');
            const createDialog = document.querySelector('[data-procedure-create-dialog]');
            const createForm = createDialog?.querySelector('[data-procedure-create-form]');
            const createType = createDialog?.querySelector('[data-procedure-create-type]');
            const createLabel = createDialog?.querySelector('[data-procedure-create-dialog-label]');
            const editDialog = document.querySelector('[data-procedure-edit-dialog]');
            const editForm = editDialog?.querySelector('[data-procedure-edit-form]');
            const editType = editDialog?.querySelector('[data-procedure-edit-type]');
            const editTitle = editDialog?.querySelector('[data-procedure-edit-title]');
            const procedureAreaData = {{ Illuminate\Support\Js::from($procedureAreaPayload) }};
            const operationUrls = {{ Illuminate\Support\Js::from(collect($procedureCatalogs)->mapWithKeys(fn ($definition, $key) => [$key => \App\Support\UnitAreaCatalog::operationUrl($key, $unit->id)])->all()) }};
            const operationFrame = document.querySelector('[data-unit-operation-frame]');
            let selectedArea = @json($activeProcedureCatalog);
            let workspace = {{ Illuminate\Support\Js::from(in_array(request('workspace'), ['catalog', 'operation', 'validations'], true) ? request('workspace') : 'catalog') }};
            const selectWorkspace = (value) => {
              workspace = value;
              document.querySelectorAll('[data-area-workspace]').forEach(button => button.setAttribute('aria-selected', String(button.dataset.areaWorkspace === value)));
              document.querySelectorAll('[data-area-pane]').forEach(pane => { pane.hidden = pane.dataset.areaPane !== value; });
              const url = operationUrls[selectedArea];
              document.querySelector('[data-area-operation-placeholder]').hidden = Boolean(url);
              operationFrame.hidden = !url;
              if (value === 'operation' && url && operationFrame.getAttribute('src') !== url) operationFrame.src = url;
              const pageUrl = new URL(location.href);
              pageUrl.searchParams.set('workspace', value);
              pageUrl.searchParams.set('catalog', selectedArea);
              history.replaceState({}, '', pageUrl);
            };
            document.querySelectorAll('[data-area-workspace]').forEach(button => button.addEventListener('click', () => {
              if (workspace === 'operation' && button.dataset.areaWorkspace === 'catalog' && operationFrame.getAttribute('src')) {
                const url = new URL(location.href);
                url.searchParams.set('catalog', selectedArea);
                url.searchParams.set('workspace', 'catalog');
                location.assign(url.href);
                return;
              }
              selectWorkspace(button.dataset.areaWorkspace);
            }));
            const setActiveCatalog = (key) => {
              selectedArea = key;
              selectWorkspace(workspace);
              document.dispatchEvent(new CustomEvent('unit-area-selected', { detail: key }));
              document.querySelectorAll('[data-unit-carousel-menu="procedure-areas"] [data-unit-carousel-filter]').forEach((button) => {
                const active = button.dataset.unitCarouselFilter === key;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
              });
              catalogCards.forEach((card) => { card.hidden = card.dataset.procedureCatalog !== key; });
              const actionKey = key === 'all' ? @json(array_key_first($procedureCatalogs)) : key;
              createToolbarActions.forEach((action) => { action.hidden = action.dataset.procedureCreateToolbar !== actionKey; });
            };
            document.querySelectorAll('[data-unit-carousel-menu="procedure-areas"] [data-unit-carousel-filter]').forEach(button => {
              button.addEventListener('click', () => setActiveCatalog(button.dataset.unitCarouselFilter));
            });

            const syncScheduleRows = (dialog, toggleSelector, rowSelector) => {
              dialog?.querySelectorAll(toggleSelector).forEach((checkbox) => {
                checkbox.closest(rowSelector)?.classList.toggle('is-enabled', checkbox.checked);
              });
            };

            const cleanCreateUrl = () => {
              const url = new URL(window.location.href);
              if (!url.searchParams.has('create')) return;
              url.searchParams.delete('create');
              if (createType?.value) url.searchParams.set('catalog', createType.value);
              window.history.replaceState({}, '', url);
            };

            const cleanEditUrl = () => {
              const url = new URL(window.location.href);
              if (!url.searchParams.has('edit')) return;
              url.searchParams.delete('edit');
              if (editType?.value) url.searchParams.set('catalog', editType.value);
              window.history.replaceState({}, '', url);
            };

            const fillEditForm = (button) => {
              const area = procedureAreaData[button.dataset.procedureEditId];
              if (!area || !editForm) return false;

              editForm.reset();
              editForm.action = button.dataset.procedureEditAction;
              editForm.elements.namedItem('type').value = area.type || '';
              editForm.elements.namedItem('location').value = area.location || '';
              editForm.elements.namedItem('floor').value = area.floor || '';
              editForm.elements.namedItem('unit_number').value = area.unit_number || '';
              editForm.elements.namedItem('capacity').value = area.capacity || '';
              editForm.elements.namedItem('responsible').value = area.responsible === 'Sin responsable' ? '' : (area.responsible || '');
              editDialog.querySelector('[data-procedure-edit-error]')?.setAttribute('hidden', '');
              if (editTitle) editTitle.textContent = `Editar ${button.dataset.procedureEditLabel}`;

              editDialog.querySelectorAll('[data-procedure-edit-schedule-day]').forEach((row) => {
                const schedule = area.schedule?.[row.dataset.procedureDay] || {};
                const checkbox = row.querySelector('[data-procedure-edit-schedule-toggle]');
                const startsAt = row.querySelector('input[name$="[start]"]');
                const endsAt = row.querySelector('input[name$="[end]"]');
                checkbox.checked = schedule.enabled === true || schedule.enabled === 1 || schedule.enabled === '1';
                startsAt.value = schedule.start || '08:00';
                endsAt.value = schedule.end || '16:00';
              });

              syncScheduleRows(editDialog, '[data-procedure-edit-schedule-toggle]', '[data-procedure-edit-schedule-day]');
              return true;
            };


            document.querySelectorAll('[data-procedure-create]').forEach((button) => {
              button.addEventListener('click', (event) => {
                if (!createDialog?.showModal) return;
                event.preventDefault();
                createForm?.reset();
                const key = button.dataset.procedureCreateCategory;
                if (createType) createType.value = key;
                if (createLabel) createLabel.textContent = button.dataset.procedureCreateLabel;
                setActiveCatalog(key);
                window.history.replaceState({}, '', button.href);
                syncScheduleRows(createDialog, '[data-procedure-schedule-toggle]', '[data-procedure-schedule-day]');
                createDialog.showModal();
                window.requestAnimationFrame(() => createDialog.querySelector('[autofocus]')?.focus({ preventScroll: true }));
              });
            });

            document.querySelectorAll('[data-procedure-edit]').forEach((button) => {
              button.addEventListener('click', (event) => {
                if (!editDialog?.showModal || !fillEditForm(button)) return;
                event.preventDefault();
                setActiveCatalog(editType.value);
                window.history.replaceState({}, '', button.href);
                editDialog.showModal();
                window.requestAnimationFrame(() => editDialog.querySelector('[autofocus]')?.focus({ preventScroll: true }));
              });
            });

            createDialog?.querySelectorAll('[data-procedure-dialog-close]').forEach((button) => {
              button.addEventListener('click', () => createDialog.close());
            });
            createDialog?.addEventListener('click', (event) => {
              if (event.target === createDialog) createDialog.close();
            });
            createDialog?.addEventListener('close', cleanCreateUrl);
            createDialog?.querySelectorAll('[data-procedure-schedule-toggle]').forEach((checkbox) => {
              checkbox.addEventListener('change', () => syncScheduleRows(createDialog, '[data-procedure-schedule-toggle]', '[data-procedure-schedule-day]'));
            });
            createForm?.addEventListener('reset', () => window.requestAnimationFrame(() => syncScheduleRows(createDialog, '[data-procedure-schedule-toggle]', '[data-procedure-schedule-day]')));

            editDialog?.querySelectorAll('[data-procedure-edit-dialog-close]').forEach((button) => {
              button.addEventListener('click', () => editDialog.close());
            });
            editDialog?.addEventListener('click', (event) => {
              if (event.target === editDialog) editDialog.close();
            });
            editDialog?.addEventListener('close', cleanEditUrl);
            editDialog?.querySelectorAll('[data-procedure-edit-schedule-toggle]').forEach((checkbox) => {
              checkbox.addEventListener('change', () => syncScheduleRows(editDialog, '[data-procedure-edit-schedule-toggle]', '[data-procedure-edit-schedule-day]'));
            });

            if (createDialog?.hasAttribute('data-open-on-load') && !createDialog.open) {
              createDialog.showModal();
              window.requestAnimationFrame(() => createDialog.querySelector('[autofocus]')?.focus({ preventScroll: true }));
            }

            if (editDialog?.hasAttribute('data-open-on-load') && !editDialog.open) {
              syncScheduleRows(editDialog, '[data-procedure-edit-schedule-toggle]', '[data-procedure-edit-schedule-day]');
              editDialog.showModal();
              window.requestAnimationFrame(() => editDialog.querySelector('[autofocus]')?.focus({ preventScroll: true }));
            }

            exportButton?.addEventListener('click', () => {
              const card = catalogCards.find((item) => !item.hidden);
              if (!card) return;
              const headers = [...card.querySelectorAll('thead th')].map((cell) => cell.innerText.trim());
              const rows = [...card.querySelectorAll('[data-procedure-row]:not([hidden])')]
                .map((row) => [...row.cells].map((cell) => cell.innerText.replace(/\s+/g, ' ').trim()));
              const csv = [headers, ...rows].map((row) => row.map((value) => `"${value.replaceAll('"', '""')}"`).join(',')).join('\n');
              const link = document.createElement('a');
              link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
              link.download = `${card.dataset.procedureCatalog}.csv`;
              link.click();
              URL.revokeObjectURL(link.href);
            });
            setActiveCatalog(selectedArea);
          })();
        </script>
      @endif

      @if ($section === 'external-pharmacy')
        <div class="unit-catalog-screen" data-unit-catalog-screen>
          <section class="unit-service-panel-header unit-catalog-info-card" data-unit-catalog-info>
            <div class="unit-service-panel-copy">
              <h2>Farmacia Externa</h2>
              <p>Medicamentos institucionales disponibles para consulta de la unidad</p>
              <div class="unit-service-panel-badges">
                <span class="unit-native-status">Activo</span>
                <span><strong data-pharmacy-visible data-unit-catalog-visible>{{ $externalPharmacyCatalog->count() }}</strong> de {{ $externalPharmacyCatalog->count() }} medicamentos visibles</span>
              </div>
            </div>
          </section>

          <div class="unit-catalog-toolbar" data-unit-catalog-controls>
            <div class="unit-nutrition-request-tabs" role="tablist" aria-label="Filtrar farmacia externa">
              <button type="button" class="is-active" data-unit-catalog-status="all" role="tab" aria-selected="true">Todos</button>
              <button type="button" data-unit-catalog-status="active" role="tab" aria-selected="false">Activos <span>{{ $externalPharmacyCatalog->where('status', 'active')->count() }}</span></button>
              <button type="button" data-unit-catalog-status="inactive" role="tab" aria-selected="false">Inactivos <span>{{ $externalPharmacyCatalog->where('status', 'inactive')->count() }}</span></button>
            </div>
            <div class="unit-catalog-toolbar-actions">
              <label class="unit-catalog-search">
                <span class="sr-only">Buscar medicamento</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" placeholder="Buscar medicamento" data-unit-catalog-search>
              </label>
              <button type="button" class="unit-catalog-secondary-action" data-unit-catalog-export>Descargar catalogo</button>
            </div>
          </div>

          <section class="unit-native-table-card unit-catalog-content-card" data-unit-catalog-content>
            <div class="unit-native-table-scroll">
              <table class="unit-native-table unit-external-pharmacy-table" data-pharmacy-table data-unit-catalog-table>
                <thead><tr><th>CNIS</th><th>Insumo</th><th>Grupo</th><th>Descripcion</th><th>Cobertura</th><th>Estatus</th></tr></thead>
                <tbody>
                  @forelse ($externalPharmacyCatalog as $item)
                    <tr data-pharmacy-row data-unit-catalog-row data-status="{{ $item->status }}">
                      <td>{{ $item->cnis ?? 'Sin CNIS' }}</td>
                      <td><strong>{{ $item->name }}</strong><small>Farmacia Externa</small></td>
                      <td>{{ data_get($item->metadata, 'group', 'Sin grupo') }}</td>
                      <td>{{ $item->presentation ?? $item->generic_name ?? 'Sin descripcion' }}</td>
                      <td>{{ data_get($item->metadata, 'coverage', 'Unidades moviles, Nucleos basicos, CESSA') }}</td>
                      <td><span @class(['unit-native-status', 'is-warning' => $item->status === 'inactive'])>{{ $statusText($item->status) }}</span><form method="post" action="{{ route('unit.external-pharmacy.status', $item) }}">@csrf @method('patch')<input type="hidden" name="status" value="{{ $item->status === 'active' ? 'inactive' : 'active' }}"><button type="submit">{{ $item->status === 'active' ? 'Desactivar' : 'Activar' }}</button></form></td>
                    </tr>
                  @empty
                    <tr><td colspan="6" class="unit-native-empty">Sin medicamentos institucionales para esta unidad.</td></tr>
                  @endforelse
                  <tr data-unit-catalog-empty hidden><td colspan="6" class="unit-native-empty">No se encontraron medicamentos.</td></tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      @endif

      @if ($section === 'medications')
        @include('unit._medications_catalog')
      @endif

      @if (in_array($section, $catalogSections, true) && $section !== 'medications')
        <script>
          (() => {
            document.querySelectorAll('[data-unit-catalog-screen]').forEach((root) => {
              const rows = [...root.querySelectorAll('[data-unit-catalog-row]')];
              const statusButtons = [...root.querySelectorAll('[data-unit-catalog-status]')];
              const groupButtons = [...root.querySelectorAll('[data-unit-catalog-group]')];
              const search = root.querySelector('[data-unit-catalog-search]');
              const visible = root.querySelector('[data-unit-catalog-visible]');
              const empty = root.querySelector('[data-unit-catalog-empty]');
              let activeStatus = 'all';
              let activeGroup = 'all';

              const applyFilters = () => {
                const query = search?.value.trim().toLocaleLowerCase('es') || '';
                let visibleRows = 0;
                rows.forEach((row) => {
                  const matchesStatus = activeStatus === 'all' || row.dataset.status === activeStatus;
                  const matchesGroup = activeGroup === 'all' || row.dataset.group === activeGroup;
                  const matchesSearch = query === '' || row.innerText.toLocaleLowerCase('es').includes(query);
                  const show = matchesStatus && matchesGroup && matchesSearch;
                  row.hidden = !show;
                  if (show) visibleRows++;
                  if (!show && row.nextElementSibling?.matches('[data-doctor-authorization]')) {
                    row.nextElementSibling.hidden = true;
                  }
                });
                if (visible) visible.textContent = visibleRows;
                if (empty) empty.hidden = visibleRows !== 0 || rows.length === 0;
              };

              const activate = (buttons, selected) => buttons.forEach((button) => {
                const active = button === selected;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', active ? 'true' : 'false');
              });

              statusButtons.forEach((button) => button.addEventListener('click', () => {
                activeStatus = button.dataset.unitCatalogStatus;
                activate(statusButtons, button);
                applyFilters();
              }));
              groupButtons.forEach((button) => button.addEventListener('click', () => {
                activeGroup = button.dataset.unitCatalogGroup;
                activate(groupButtons, button);
                applyFilters();
              }));
              search?.addEventListener('input', applyFilters);

              root.querySelectorAll('[data-unit-scroll-target]').forEach((button) => {
                button.addEventListener('click', () => {
                  const target = document.getElementById(button.dataset.unitScrollTarget);
                  target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                  window.setTimeout(() => target?.querySelector('input, select, button')?.focus({ preventScroll: true }), 350);
                });
              });

              root.querySelector('[data-unit-catalog-export]')?.addEventListener('click', () => {
                const table = root.querySelector('[data-unit-catalog-table]');
                if (!table) return;
                const headers = [...table.querySelectorAll('thead tr:first-child th')].map((cell) => cell.innerText.trim());
                const dataRows = rows.filter((row) => !row.hidden && row.cells)
                  .map((row) => [...row.cells].map((cell) => cell.innerText.replace(/\s+/g, ' ').trim()));
                const csv = [headers, ...dataRows]
                  .map((row) => row.map((value) => `"${value.replaceAll('"', '""')}"`).join(','))
                  .join('\n');
                const link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
                link.download = `catalogo-${@json($section)}.csv`;
                link.click();
                URL.revokeObjectURL(link.href);
              });

              applyFilters();
            });
          })();
        </script>
      @endif
      @if (($section === 'services' && $consultationContract) || $section === 'procedure-areas')
        @include('unit.consultation.new-room', [
            'openNewRoom' => $roomFormErrors || ($section === 'procedure-areas' && $openProcedureCreateDialog && $initialProcedureCreateCatalog === 'consulting'),
        ])
      @endif

      @if ($unitFeedbackStatus || $unitFeedbackErrors)
        <dialog class="unit-feedback-dialog" data-unit-feedback-dialog aria-labelledby="unit-feedback-dialog-title">
          <header class="unit-feedback-dialog-header">
            <h2 id="unit-feedback-dialog-title">{{ $unitFeedbackErrors ? 'No se pudo actualizar' : 'Confirmación' }}</h2>
            <button type="button" data-unit-feedback-close aria-label="Cerrar mensaje" title="Cerrar">&times;</button>
          </header>
          <div class="unit-feedback-dialog-body" @if ($unitFeedbackErrors) role="alert" @endif>
            @if ($unitFeedbackStatus)
              <p>{{ $unitFeedbackStatus }}</p>
            @endif
            @if ($unitFeedbackErrors)
              <ul>
                @foreach ($errors->all() as $error)
                  <li>{{ $error }}</li>
                @endforeach
              </ul>
            @endif
          </div>
        </dialog>
        <script>
          (() => {
            const dialog = document.querySelector('[data-unit-feedback-dialog]');
            dialog?.querySelector('[data-unit-feedback-close]')?.addEventListener('click', () => dialog.close());
            dialog?.addEventListener('click', (event) => {
              if (event.target === dialog) dialog.close();
            });
            if (dialog && !document.querySelector('dialog[open]')) dialog.showModal();
          })();
        </script>
      @endif
      @include('unit._request-interactions')
      @include('unit.agents.dialog')
    </section>
    @include('unit._footer')
  </div>
@endsection
