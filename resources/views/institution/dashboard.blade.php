@extends('layouts.app', ['title' => 'Institución'])

@section('body_class', 'institution-native-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/institution-workspace.css') }}?v={{ filemtime(public_path('css/institution-workspace.css')) }}">
@endpush

@php
  $statusLabels = [
    'active' => 'Activo',
    'inactive' => 'Inactivo',
    'maintenance' => 'Mantenimiento',
    'suspended' => 'Suspendido',
    'available' => 'Disponible',
    'requested' => 'Solicitada',
    'accepted' => 'Aceptada',
    'preparing' => 'Preparacion',
    'in_route' => 'En ruta',
    'delivered' => 'Entregada',
    'cancelled' => 'Cancelada',
    'rejected' => 'Rechazada',
    'scheduled' => 'Programada',
  ];

  $statusText = fn (?string $value) => $statusLabels[$value ?? ''] ?? ($value ? ucfirst(str_replace('_', ' ', $value)) : 'Sin estatus');
  $unitPasswordText = function ($unit): string {
    $storedPassword = data_get($unit->metadata, 'demo_password');

    if (filled($storedPassword)) {
      return (string) $storedPassword;
    }

    return data_get($unit->metadata, 'review_scope') ? 'Demo2026' : 'No registrada';
  };
  $institutionLabel = $institution->name;
  $institutionUnitServiceOrderIndex = $servicesCatalog->pluck('id')->flip();
  $institutionUnitServiceContracts = $institution->medicalUnits
      ->mapWithKeys(function ($unit) use ($institutionUnitServiceOrderIndex) {
          $contracts = $unit->contractedServices
              ->where('institution_id', $unit->institution_id)
              ->where('status', 'active')
              ->filter(fn ($contract) => $institutionUnitServiceOrderIndex->has($contract->service_id))
              ->sortBy(fn ($contract) => $institutionUnitServiceOrderIndex->get($contract->service_id))
              ->values();

          return [$unit->id => $contracts];
      });
  $activeSection = in_array(request('section'), ['subunits', 'pharmacies', 'services', 'medications', 'doctors', 'specialties', 'create-unit', 'create-service', 'edit-unit', 'agents'], true) ? request('section') : 'units';
  $openAgentCenter = $activeSection === 'agents';
  $openUnitDialog = $activeSection === 'create-unit';
  if ($openAgentCenter || $openUnitDialog) {
    $activeSection = 'units';
  }
  $activeMenu = match ($activeSection) {
    'edit-unit', 'pharmacies' => 'units',
    'create-service' => 'services',
    default => $activeSection,
  };
  $institutionSpecialtyItems = $servicesCatalog
      ->map(fn ($service) => (object) [
          'id' => $service->id,
          'name' => $service->specialty ?? $service->name,
          'status' => $service->status,
      ])
      ->unique(fn ($specialty) => strtolower($specialty->name))
      ->sortBy('name')
      ->values();
  $institutionDoctorRows = $institution->medicalUnits
      ->flatMap(fn ($unit) => $unit->doctors->map(fn ($doctor) => [
          'doctor' => $doctor,
          'unit' => $unit,
      ]))
      ->sortBy(fn ($row) => $row['doctor']->full_name)
      ->values();
  $institutionSubunitCount = max(
      count(config('drsam_subunits', [])),
      $institution->medicalUnits->sum(fn ($unit) => max(
          $unit->procedureAreas->count(),
          collect(data_get($unit->metadata, 'procedure_areas', []))->count(),
      )),
  );
  $institutionCatalogUiBySection = [
    'units' => [
      'key' => 'units',
      'title' => 'Catálogo de Hospitales',
      'count' => $institution->medicalUnits->count(),
      'singular' => 'unidad registrada',
      'plural' => 'unidades registradas',
      'groups' => [
        'all' => 'Catálogo',
        'third-level' => 'Hospitales de tercer nivel',
        'second-level' => 'Hospitales de segundo nivel',
        'first-level' => 'Hospitales de primer nivel',
      ],
      'filters' => ['all' => 'Todas las unidades', 'active' => 'Activas', 'maintenance' => 'En mantenimiento', 'inactive' => 'Inactivas'],
      'counts' => [
        'active' => $institution->medicalUnits->where('status', 'active')->count(),
        'maintenance' => $institution->medicalUnits->where('status', 'maintenance')->count(),
        'inactive' => $institution->medicalUnits->where('status', 'inactive')->count(),
      ],
      'search' => 'Buscar unidad, CLUES o ubicación',
      'action' => 'create-unit',
    ],
    'subunits' => [
      'key' => 'subunits',
      'title' => 'Catálogo de centros de atención y servicios',
      'count' => $institutionSubunitCount,
      'singular' => 'subunidad en catálogo',
      'plural' => 'subunidades en catálogo',
      'filters' => ['all' => 'Todas', 'active' => 'Activas', 'maintenance' => 'Mantenimiento', 'inactive' => 'Inactivas'],
      'counts' => [],
      'search' => 'Buscar subunidad, clave o tipo',
      'action' => null,
    ],
    'pharmacies' => [
      'key' => 'pharmacies',
      'title' => 'Catálogo de farmacias institucionales',
      'description' => 'Farmacias vinculadas con las unidades de '.$institutionLabel,
      'count' => $institution->medicalUnits->count(),
      'singular' => 'farmacia registrada',
      'plural' => 'farmacias registradas',
      'filters' => ['all' => 'Todas', 'active' => 'Activas', 'maintenance' => 'Mantenimiento', 'inactive' => 'Inactivas'],
      'counts' => [
        'active' => $institution->medicalUnits->filter(fn ($unit) => data_get($unit->metadata, 'pharmacy_status', 'active') === 'active')->count(),
        'maintenance' => $institution->medicalUnits->filter(fn ($unit) => data_get($unit->metadata, 'pharmacy_status') === 'maintenance')->count(),
        'inactive' => $institution->medicalUnits->filter(fn ($unit) => data_get($unit->metadata, 'pharmacy_status') === 'inactive')->count(),
      ],
      'search' => 'Buscar farmacia, unidad o responsable',
      'action' => null,
    ],
    'medications' => [
      'key' => 'medications',
      'title' => 'Catálogo institucional de medicamentos',
      'count' => $catalogItems->count(),
      'singular' => 'medicamento registrado',
      'plural' => 'medicamentos registrados',
      'filters' => ['all' => 'Todos', 'active' => 'Activos', 'inactive' => 'Inactivos'],
      'counts' => [
        'active' => $catalogItems->where('status', 'active')->count(),
        'inactive' => $catalogItems->where('status', 'inactive')->count(),
      ],
      'search' => 'Buscar clave, medicamento o categoría',
      'action' => 'create-medication',
    ],
    'doctors' => [
      'key' => 'doctors',
      'title' => 'Catálogo de médicos',
      'count' => $institutionDoctorRows->count(),
      'singular' => 'médico adscrito',
      'plural' => 'médicos adscritos',
      'filters' => ['all' => 'Todos', 'active' => 'Activos', 'pending' => 'Pendientes', 'inactive' => 'Inactivos'],
      'counts' => [
        'active' => $institutionDoctorRows->filter(fn ($row) => $row['doctor']->status === 'active')->count(),
        'pending' => $institutionDoctorRows->filter(fn ($row) => $row['doctor']->status === 'pending')->count(),
        'inactive' => $institutionDoctorRows->filter(fn ($row) => $row['doctor']->status === 'inactive')->count(),
      ],
      'search' => 'Buscar médico, cédula o unidad',
      'action' => null,
    ],
    'specialties' => [
      'key' => 'specialties',
      'title' => 'Catálogo institucional de especialidades',
      'count' => $institutionSpecialtyItems->count(),
      'singular' => 'especialidad registrada',
      'plural' => 'especialidades registradas',
      'filters' => ['all' => 'Todas', 'active' => 'Activas', 'inactive' => 'Inactivas'],
      'counts' => [
        'active' => $institutionSpecialtyItems->where('status', 'active')->count(),
        'inactive' => $institutionSpecialtyItems->where('status', 'inactive')->count(),
      ],
      'search' => 'Buscar especialidad',
      'action' => 'create-specialty',
    ],
  ];
  $institutionCatalogUi = $institutionCatalogUiBySection[$activeSection] ?? null;
  $catalogDialog = match ($activeSection) {
    'units' => 'unit',
    'medications' => 'medication',
    default => null,
  };
  $retryCatalogDialog = $catalogDialog && $errors->any() && old('form_context') === $catalogDialog
      && (int) old('institution') === $institution->id;
  $editingMedication = null;
  if ($retryCatalogDialog && $catalogDialog === 'medication' && old('form_mode') === 'edit') {
    $editingMedication = $catalogItems->firstWhere('id', (int) old('medication_id'));
    $retryCatalogDialog = $editingMedication !== null;
  }
  $retryServiceDialog = $activeSection === 'services' && $errors->any()
      && in_array(old('service_dialog'), ['units', 'edit', 'contract'], true)
      && $servicesCatalog->contains('id', old('service_id'));
@endphp

@section('content')
  @if (in_array($activeSection, ['units', 'subunits', 'services'], true))
    @push('styles')
      <link rel="stylesheet" href="{{ asset('css/operational-table-scroll.css') }}?v={{ filemtime(public_path('css/operational-table-scroll.css')) }}">
    @endpush
    @push('scripts')
      <script src="{{ asset('js/operational-table-scroll.js') }}?v={{ filemtime(public_path('js/operational-table-scroll.js')) }}" defer></script>
    @endpush
  @endif
  <div class="institution-native-screen">
    @include('institution._navigation')

    <section class="institution-native-workspace">
      @if (session('status'))
        <div class="notice success">{{ session('status') }}</div>
      @endif

      @if ($errors->any() && ! $retryServiceDialog && ! $retryCatalogDialog)
        <div class="notice danger">
          <strong>No se pudo actualizar.</strong>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      @if ($activeSection === 'subunits')
        @include('institution._subunits')
      @elseif ($institutionCatalogUi)
        @include('institution._catalog_workspace_header', ['institutionCatalogUi' => $institutionCatalogUi])
      @elseif ($activeSection !== 'services')
        @include('institution._heading', ['heading' => $activeSection === 'edit-unit' ? 'Editar unidad' : 'Alta de servicios'])

        @if ($activeSection === 'edit-unit')
          <nav class="institution-native-tabs" aria-label="Acciones de unidades">
            <a class="is-active" href="{{ route('institution.dashboard', ['institution' => $institution->id]) }}">Ver unidades</a>
            <a href="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => 'create-unit']) }}">Alta de unidad</a>
          </nav>
        @endif
      @endif

      @if ($activeSection === 'edit-unit' && ($editingUnit = $institution->medicalUnits->firstWhere('id', (int) request('unit'))))
        <section class="institution-edit-unit-page">
          <div class="institution-edit-unit-bar"><div><strong>{{ $editingUnit->name }}</strong><small>{{ $editingUnit->clues ?? $editingUnit->code }} · {{ $editingUnit->municipality ?? $editingUnit->city }}</small></div><a href="{{ route('institution.dashboard', ['institution' => $institution->id]) }}">← Volver a Unidades</a></div>
        <section class="institution-unit-create-card institution-unit-edit-card">
          <header><div><h2>Editar unidad</h2><p>{{ $editingUnit->name }} · {{ $editingUnit->clues ?? $editingUnit->code }}</p></div><a href="{{ route('institution.dashboard', ['institution' => $institution->id]) }}">Cancelar</a></header>
          <form method="post" action="{{ route('institution.units.update', $editingUnit) }}" class="institution-unit-create-form">
            <input type="hidden" name="institution" value="{{ $institution->id }}">
            @csrf @method('PATCH')
            <label class="is-half">Nombre de la unidad<input name="name" value="{{ $editingUnit->name }}" required></label><label class="is-half">CLUES<input name="clues" value="{{ $editingUnit->clues }}"></label>
            <label>Código interno<input name="code" value="{{ $editingUnit->code }}"></label><label>Estatus<select name="status">@foreach(['active'=>'Activo','inactive'=>'Inactivo','maintenance'=>'Mantenimiento','suspended'=>'Suspendido'] as $value=>$label)<option value="{{ $value }}" @selected($editingUnit->status === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Usuario de unidad<input name="unit_username" value="{{ $editingUnit->unit_username }}"></label><label>Nueva contraseña de unidad<input name="unit_password" type="password" value=""></label>
            <label>Entidad<input name="entity" value="{{ $editingUnit->entity ?? $editingUnit->state }}"></label><label>Municipio<input name="municipality" value="{{ $editingUnit->municipality ?? $editingUnit->city }}"></label>
            <label>Nivel de atención<input name="care_level" value="{{ $editingUnit->care_level }}"></label><label>Tipología<input name="typology" value="{{ $editingUnit->typology ?? $editingUnit->type }}"></label><label>Tipo de unidad<input name="type" value="{{ $editingUnit->type }}"></label><label>Camas<input type="number" min="0" name="beds" value="{{ $editingUnit->beds }}"></label>
            <label class="is-wide">Domicilio<textarea name="address" rows="4">{{ $editingUnit->address }}</textarea></label><label>Latitud<input type="number" step="any" name="latitude" value="{{ $editingUnit->latitude }}"></label><label>Longitud<input type="number" step="any" name="longitude" value="{{ $editingUnit->longitude }}"></label><div class="institution-edit-actions"><a href="{{ route('institution.dashboard', ['institution' => $institution->id]) }}">Cancelar</a><button type="submit">Guardar cambios</button></div>
          </form>
        </section>
        </section>
      @elseif ($activeSection === 'units')
      <section id="units" class="institution-native-table-card">
        <div class="institution-native-table-scroll" data-operational-table-scroll>
          <table class="institution-native-table institution-units-table" aria-label="Unidades registradas" data-drsam-table-filter-empty>
            <thead>
              <tr>
                <th>Unidad</th>
                <th>CLUES</th>
                <th>Usuario</th>
                <th>Contraseña</th>
                <th>Ubicación</th>
                <th>Nivel / Tipo</th>
                <th>Servicios activos</th>
                <th>Estatus</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($institution->medicalUnits as $unit)
                @php
                  $unitActiveServiceContracts = $institutionUnitServiceContracts->get($unit->id, collect());
                  $unitActiveServiceCount = $unitActiveServiceContracts->count();
                  $unitPassword = $unitPasswordText($unit);
                  $unitLevelText = str($unit->care_level ?? '')->lower()->ascii()->toString();
                  $unitCarouselGroups = collect();
                  if (str_contains($unitLevelText, 'tercer')) $unitCarouselGroups->push('third-level');
                  if (str_contains($unitLevelText, 'segundo')) $unitCarouselGroups->push('second-level');
                  if (str_contains($unitLevelText, 'primer')) $unitCarouselGroups->push('first-level');
                @endphp
                <tr data-unit-row
                    data-institution-catalog-row="units"
                    data-institution-catalog-status="{{ $unit->status }}"
                    data-institution-catalog-groups="{{ $unitCarouselGroups->implode(' ') }}"
                    data-institution-catalog-search="{{ str($unit->name.' '.$unit->clues.' '.$unit->code.' '.$unit->city.' '.$unit->municipality.' '.$unit->state.' '.$unit->type.' '.$unit->care_level)->lower() }}"
                    data-unit-search-value="{{ str($unit->name.' '.$unit->city.' '.$unit->municipality.' '.$unit->state.' '.$unit->type.' '.$unit->care_level)->lower() }}"
                    data-unit-type="{{ $unit->type }}"
                    data-unit-level="{{ $unit->care_level }}"
                    data-unit-status="{{ $unit->status }}">
                  <td>
                    <strong>{{ $unit->name }}</strong>
                    <span>{{ $unit->code ?? $unit->external_id ?? 'Sin codigo' }}</span>
                  </td>
                  <td>{{ $unit->clues ?? $unit->code ?? 'Sin CLUES' }}</td>
                  <td><strong>{{ $unit->unit_username ?? 'unidad-'.$unit->id }}</strong></td>
                  <td data-drsam-table-filter-value="{{ $unitPassword === 'No registrada' ? 'No registrada' : 'Registrada' }}">
                    <div class="institution-unit-password-cell">
                      <span>{{ $unitPassword }}</span>
                      <button type="button"
                              class="institution-unit-password-edit icon-button"
                              data-unit-password-open="{{ $unit->id }}"
                              aria-label="Editar contraseña de {{ $unit->name }}"
                              title="Editar contraseña">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="m16.5 3.5 4 4L8 20H4v-4Z"/></svg>
                      </button>
                    </div>
                  </td>
                  <td>
                    {{ $unit->city ?? $unit->municipality ?? 'Sin ciudad' }}
                    <span>{{ $unit->state ?? $unit->entity ?? 'Sin estado' }}</span>
                  </td>
                  <td>
                    <strong>{{ $unit->care_level ?? 'Tercer Nivel' }}</strong>
                    <span>{{ $unit->type ?? $unit->typology ?? 'Hospital general' }}</span>
                  </td>
                  <td>
                    <button type="button"
                            class="institution-services-count-button"
                            data-unit-services-open="{{ $unit->id }}"
                            aria-label="Ver {{ $unitActiveServiceCount }} servicios activos de {{ $unit->name }}">
                      {{ $unitActiveServiceCount }}
                    </button>
                  </td>
                  <td><span class="institution-native-status">{{ $statusText($unit->status) }}</span></td>
                  <td data-drsam-table-filter-value="{{ $unit->status === 'inactive' ? 'Editar y reactivar' : 'Editar y eliminar' }}">
                    <div class="institution-native-actions">
                      <a href="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => 'edit-unit', 'unit' => $unit->id]) }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="m16.5 3.5 4 4L8 20H4v-4Z"/></svg>
                        Editar
                      </a>
                      <form method="post" action="{{ route('institution.units.status', $unit) }}" onsubmit="return confirm('&iquest;{{ $unit->status === 'inactive' ? 'Reactivar' : 'Desactivar' }} esta unidad?')">
                        @csrf
                        <input type="hidden" name="institution" value="{{ $institution->id }}">
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $unit->status === 'inactive' ? 'active' : 'inactive' }}">
                        <button type="submit" @class(['danger' => $unit->status !== 'inactive'])>
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>
                          {{ $unit->status === 'inactive' ? 'Reactivar' : 'Eliminar' }}
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="institution-unit-empty" data-unit-empty @if ($institution->medicalUnits->isNotEmpty()) hidden @endif>
          <svg viewBox="0 0 80 64" aria-hidden="true">
            <path d="M3 60h74M23 60V8a4 4 0 0 1 4-4h26a4 4 0 0 1 4 4v52M23 18H11a4 4 0 0 0-4 4v38m50-42h12a4 4 0 0 1 4 4v38M32 60V47h16v13M37 10h6v5h5v6h-5v5h-6v-5h-5v-6h5z"/>
            <path d="M15 29v2m0 7v2m50-11v2m0 7v2M31 34h1m8 0h1m8 0h1" stroke-width="5" opacity=".22"/>
          </svg>
          @if ($institution->medicalUnits->isEmpty())
            <strong>Aún no hay unidades registradas</strong>
            <p>Agrega la primera unidad a tu institución.</p>
          @else
            <strong>No hay unidades que coincidan con los filtros</strong>
            <p>Prueba con otro nombre, tipo de unidad o estatus.</p>
          @endif
        </div>
      </section>

      @foreach ($institution->medicalUnits as $unit)
        @php
          $unitPassword = $unitPasswordText($unit);
          $reopenPasswordDialog = old('form_context') === 'unit-password' && (int) old('unit_id') === $unit->id;
        @endphp
        <dialog class="institution-unit-password-dialog"
                data-unit-password-dialog="{{ $unit->id }}"
                @if ($reopenPasswordDialog) data-open-on-load="true" @endif
                aria-labelledby="unit-password-title-{{ $unit->id }}">
          <header>
            <span aria-hidden="true">
              <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="m16.5 3.5 4 4L8 20H4v-4Z"/></svg>
            </span>
            <div>
              <h2 id="unit-password-title-{{ $unit->id }}">Editar contraseña</h2>
              <p>{{ $unit->name }}</p>
            </div>
            <button type="button" class="icon-button" data-unit-password-close aria-label="Cerrar">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg>
            </button>
          </header>
          <form method="post" action="{{ route('institution.units.password', $unit) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="institution" value="{{ $institution->id }}">
            <input type="hidden" name="form_context" value="unit-password">
            <input type="hidden" name="unit_id" value="{{ $unit->id }}">
            <label for="unit-password-input-{{ $unit->id }}">Contraseña de unidad</label>
            <div class="institution-unit-password-input">
              <svg viewBox="0 0 24 24" aria-hidden="true"><rect width="16" height="12" x="4" y="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
              <input id="unit-password-input-{{ $unit->id }}"
                     name="unit_password"
                     type="text"
                     minlength="6"
                     maxlength="255"
                     value="{{ $reopenPasswordDialog ? old('unit_password', $unitPassword) : $unitPassword }}"
                     autocomplete="new-password"
                     required>
            </div>
            <footer>
              <button type="button" class="is-secondary" data-unit-password-close>Cancelar</button>
              <button type="submit" class="is-primary">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>
                Guardar contraseña
              </button>
            </footer>
          </form>
        </dialog>
      @endforeach

      @include('institution._unit_services_mirror', ['unitServiceContractsByUnit' => $institutionUnitServiceContracts])
      <script>
        (() => {
          const closeUnitServicesDialog = (dialog) => {
            if (! dialog) return;
            if (typeof dialog.close === 'function') {
              dialog.close();
              return;
            }

            dialog.removeAttribute('open');
          };

          const closeUnitServicesDialogFromEvent = (event) => {
            const target = event.target instanceof Element ? event.target : event.target?.parentElement;
            const closeButton = target?.closest('[data-unit-services-close]');
            if (! closeButton) return;

            event.preventDefault();
            event.stopPropagation();
            closeUnitServicesDialog(closeButton.closest('[data-unit-services-dialog]'));
          };

          document.querySelectorAll('[data-unit-services-open]').forEach((button) => {
            button.addEventListener('click', () => {
              const dialog = document.querySelector(`[data-unit-services-dialog="${button.dataset.unitServicesOpen}"]`);
              dialog?.showModal();
            });
          });

          document.addEventListener('click', closeUnitServicesDialogFromEvent, true);

          document.querySelectorAll('[data-unit-services-dialog]').forEach((dialog) => {
            dialog.addEventListener('click', (event) => {
              if (event.target === dialog) closeUnitServicesDialog(dialog);
            });
          });

          document.querySelectorAll('[data-unit-password-open]').forEach((button) => {
            button.addEventListener('click', () => {
              const dialog = document.querySelector(`[data-unit-password-dialog="${button.dataset.unitPasswordOpen}"]`);
              dialog?.showModal();
              dialog?.querySelector('input[name="unit_password"]')?.focus();
            });
          });

          document.querySelectorAll('[data-unit-password-dialog]').forEach((dialog) => {
            dialog.querySelectorAll('[data-unit-password-close]').forEach((button) => {
              button.addEventListener('click', () => dialog.close());
            });
            dialog.addEventListener('click', (event) => {
              if (event.target === dialog) dialog.close();
            });
            if (dialog.dataset.openOnLoad === 'true') dialog.showModal();
          });

          document.querySelectorAll('[data-institution-unit-service-dashboard]').forEach((root) => {
            const carousel = root.querySelector('[data-unit-service-carousel]');
            const tabs = [...root.querySelectorAll('[data-unit-service-tab]')];
            const panels = [...root.querySelectorAll('[data-unit-service-panel]')];
            const setActive = (id) => {
              tabs.forEach((tab) => tab.classList.toggle('is-active', tab.dataset.unitServiceTab === id));
              panels.forEach((panel) => panel.hidden = panel.dataset.unitServicePanel !== id);
            };

            tabs.forEach((tab) => tab.addEventListener('click', () => setActive(tab.dataset.unitServiceTab)));
            root.querySelector('[data-unit-service-carousel-prev]')?.addEventListener('click', () => carousel?.scrollBy({ left: -260, behavior: 'smooth' }));
            root.querySelector('[data-unit-service-carousel-next]')?.addEventListener('click', () => carousel?.scrollBy({ left: 260, behavior: 'smooth' }));
          });
        })();
      </script>
      @elseif ($activeSection === 'pharmacies')
        @php
          $pharmacyRows = $institution->medicalUnits;
          $pharmacyCount = $pharmacyRows->count();
          $pharmacyColumns = [
            'pharmacy' => 'Farmacia',
            'key' => 'Clave',
            'unit' => 'Unidad relacionada',
            'responsible' => 'Responsable',
            'location' => 'Ubicacion',
            'schedule' => 'Horario',
            'status' => 'Estatus',
          ];
          $pharmacyStatusText = fn (?string $value) => [
            'active' => 'Activa',
            'inactive' => 'Inactiva',
            'maintenance' => 'Mantenimiento',
            'suspended' => 'Suspendida',
          ][$value ?? ''] ?? $statusText($value);
        @endphp
        <section class="institution-native-table-card institution-native-table-card-wide institution-native-pharmacy-card">
          <div class="institution-native-table-scroll">
            <table class="institution-native-table institution-native-pharmacy-table">
              <thead>
                <tr>
                  @foreach ($pharmacyColumns as $columnKey => $columnLabel)
                    <th>
                      <div class="institution-table-head-control">
                        <span>{{ $columnLabel }}</span>
                        <span class="institution-table-head-buttons">
                          <button type="button" data-pharmacy-sort="{{ $columnKey }}" aria-label="Ordenar {{ strtolower($columnLabel) }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4v16"/><path d="M4 8l4-4 4 4"/><path d="M16 20V4"/><path d="m12 16 4 4 4-4"/></svg>
                          </button>
                          <button type="button" data-pharmacy-filter-toggle aria-label="Filtrar {{ strtolower($columnLabel) }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v5l-4 2v-7Z"/></svg>
                          </button>
                        </span>
                      </div>
                    </th>
                  @endforeach
                  <th>Acciones</th>
                </tr>
                <tr class="institution-table-filter-row" data-pharmacy-filter-row hidden>
                  <th><input type="search" data-pharmacy-filter="pharmacy" placeholder="Filtrar farmacia"></th>
                  <th><input type="search" data-pharmacy-filter="key" placeholder="Filtrar clave"></th>
                  <th><input type="search" data-pharmacy-filter="unit" placeholder="Filtrar unidad"></th>
                  <th><input type="search" data-pharmacy-filter="responsible" placeholder="Filtrar responsable"></th>
                  <th><input type="search" data-pharmacy-filter="location" placeholder="Filtrar ubicacion"></th>
                  <th><input type="search" data-pharmacy-filter="schedule" placeholder="Filtrar horario"></th>
                  <th>
                    <select data-pharmacy-filter="status">
                      <option value="">Todos</option>
                      <option value="activa">Activa</option>
                      <option value="inactiva">Inactiva</option>
                      <option value="mantenimiento">Mantenimiento</option>
                      <option value="suspendida">Suspendida</option>
                    </select>
                  </th>
                  <th><button type="button" data-pharmacy-filter-clear>Limpiar</button></th>
                </tr>
              </thead>
              <tbody>
                @forelse ($pharmacyRows as $unit)
                  @php
                    $pharmacyName = data_get($unit->metadata, 'pharmacy_name', 'Farmacia institucional '.$unit->name);
                    $pharmacyKey = data_get($unit->metadata, 'pharmacy_key', 'FAR-'.str_pad((string) $unit->id, 3, '0', STR_PAD_LEFT));
                    $pharmacyResponsible = data_get($unit->metadata, 'pharmacy_responsible', 'Responsable por asignar');
                    $pharmacySchedule = (string) data_get($unit->metadata, 'pharmacy_schedule', 'Lun - Vie 08:00 - 20:00|Sab 08:00 - 14:00');
                    $pharmacyStatus = data_get($unit->metadata, 'pharmacy_status', 'active');
                    $pharmacyStatusLabel = $pharmacyStatusText($pharmacyStatus);
                    $pharmacyLocation = collect([
                      $unit->city ?? $unit->municipality ?? 'Sin ciudad',
                      $unit->state ?? $unit->entity ?? 'Sin estado',
                    ])->filter()->implode(', ');
                  @endphp
                  <tr data-pharmacy-row
                      data-institution-catalog-row="pharmacies"
                      data-institution-catalog-status="{{ $pharmacyStatus }}"
                      data-institution-catalog-search="{{ str($pharmacyName.' '.$pharmacyKey.' '.$unit->name.' '.$pharmacyResponsible.' '.$pharmacyLocation.' '.$pharmacySchedule)->lower() }}"
                      data-pharmacy="{{ str($pharmacyName.' '.$institutionLabel)->lower() }}"
                      data-key="{{ str($pharmacyKey)->lower() }}"
                      data-unit="{{ str($unit->name)->lower() }}"
                      data-responsible="{{ str($pharmacyResponsible)->lower() }}"
                      data-location="{{ str($pharmacyLocation)->lower() }}"
                      data-schedule="{{ str(str_replace('|', ' ', $pharmacySchedule))->lower() }}"
                      data-status="{{ str($pharmacyStatusLabel)->lower() }}">
                    <td>
                      <strong>{{ $pharmacyName }}</strong>
                      <span>{{ $institutionLabel }}</span>
                    </td>
                    <td>{{ $pharmacyKey }}</td>
                    <td>{{ $unit->name }}</td>
                    <td>{{ $pharmacyResponsible }}</td>
                    <td>{{ $pharmacyLocation }}</td>
                    <td>
                      @foreach (explode('|', $pharmacySchedule) as $scheduleLine)
                        <span>{{ trim($scheduleLine) }}</span>
                      @endforeach
                    </td>
                    <td><span class="institution-native-status">{{ $pharmacyStatusLabel }}</span></td>
                    <td>
                      <div class="institution-native-actions">
                        <a href="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => 'edit-unit', 'unit' => $unit->id]) }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="m16.5 3.5 4 4L8 20H4v-4Z"/></svg>
                          Editar
                        </a>
                        <button type="button" class="danger" aria-label="Eliminar farmacia {{ data_get($unit->metadata, 'pharmacy_name', 'Farmacia institucional '.$unit->name) }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>
                          Eliminar
                        </button>
                      </div>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="8">No hay farmacias institucionales registradas.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <footer class="institution-native-table-footer institution-native-table-footer-all-results">
            <span data-pharmacy-footer-summary>Mostrando {{ $pharmacyCount }} de {{ $pharmacyCount }} {{ $pharmacyCount === 1 ? 'farmacia' : 'farmacias' }}</span>
          </footer>
        </section>

        <script>
          (() => {
            const table = document.querySelector('.institution-native-pharmacy-table');
            if (! table) return;

            const tbody = table.querySelector('tbody');
            const rows = [...table.querySelectorAll('[data-pharmacy-row]')];
            const filterRow = table.querySelector('[data-pharmacy-filter-row]');
            const filterControls = [...table.querySelectorAll('[data-pharmacy-filter]')];
            const filterButtons = [...table.querySelectorAll('[data-pharmacy-filter-toggle]')];
            const sortButtons = [...table.querySelectorAll('[data-pharmacy-sort]')];
            const clearButton = table.querySelector('[data-pharmacy-filter-clear]');
            const footerSummary = document.querySelector('[data-pharmacy-footer-summary]');
            const normalize = (value) => (value ?? '').toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const sortState = { key: null, direction: 'asc' };
            const visibleRows = () => rows.filter((row) => ! row.hidden);
            const updateFooter = () => {
              const visible = visibleRows().length;
              footerSummary.textContent = `Mostrando ${visible} de ${rows.length} ${rows.length === 1 ? 'farmacia' : 'farmacias'}`;
            };
            const applyFilters = () => {
              rows.forEach((row) => {
                const matches = filterControls.every((control) => {
                  const value = control.value.trim();
                  return value === '' || normalize(row.dataset[control.dataset.pharmacyFilter]).includes(normalize(value));
                });
                row.dataset.institutionLocalMatch = matches ? 'true' : 'false';
              });
              document.dispatchEvent(new CustomEvent('institution:catalog-local-filter'));
              updateFooter();
            };
            const sortRows = (key) => {
              sortState.direction = sortState.key === key && sortState.direction === 'asc' ? 'desc' : 'asc';
              sortState.key = key;

              rows.sort((first, second) => {
                const firstValue = normalize(first.dataset[key]);
                const secondValue = normalize(second.dataset[key]);
                return sortState.direction === 'asc'
                  ? firstValue.localeCompare(secondValue, 'es', { numeric: true })
                  : secondValue.localeCompare(firstValue, 'es', { numeric: true });
              }).forEach((row) => tbody.appendChild(row));

              sortButtons.forEach((button) => {
                const active = button.dataset.pharmacySort === key;
                button.classList.toggle('is-active', active);
                button.dataset.direction = active ? sortState.direction : '';
              });
            };

            filterButtons.forEach((button) => button.addEventListener('click', () => {
              filterRow.hidden = ! filterRow.hidden;
              if (! filterRow.hidden) {
                filterRow.querySelector('input, select')?.focus();
              }
            }));
            filterControls.forEach((control) => control.addEventListener(control.tagName === 'SELECT' ? 'change' : 'input', applyFilters));
            sortButtons.forEach((button) => button.addEventListener('click', () => sortRows(button.dataset.pharmacySort)));
            clearButton?.addEventListener('click', () => {
              filterControls.forEach((control) => control.value = '');
              applyFilters();
            });
            document.addEventListener('institution:catalog-applied', (event) => {
              if (event.detail?.section === 'pharmacies') updateFooter();
            });
            updateFooter();
          })();
        </script>
      @elseif ($activeSection === 'services')
        <div class="institution-service-catalog" data-service-catalog>
          @include('institution._heading', [
            'heading' => 'Servicios',
            'headingAction' => 'create-service',
          ])
          <dialog class="institution-service-create-dialog" data-service-create-dialog @if ($errors->any() && old('form_context') === 'service') data-open-on-load="true" @endif>
            <header>
              <div>
                <h2>Nuevo servicio</h2>
                <p>Captura los datos y las unidades donde estará habilitado.</p>
              </div>
              <button type="button" data-service-create-close aria-label="Cerrar">&times;</button>
            </header>
            @include('institution._service_create_form')
          </dialog>
          @if ($servicesCatalog->isNotEmpty())
            <section class="institution-service-carousel-card institution-catalog-carousel-card" data-carousel-style="compact">
              <button type="button" class="institution-service-carousel-arrow" data-service-carousel-prev aria-label="Servicio anterior">&lsaquo;</button>
              <div class="institution-service-carousel institution-catalog-carousel" data-service-carousel aria-label="Servicios institucionales">
                <button type="button" class="institution-service-carousel-button"
                        data-service-carousel-button="all" aria-pressed="false">
                  <span class="institution-service-carousel-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                  </span>
                  <strong>Todos</strong>
                  <small>{{ $servicesCatalog->count() }} {{ $servicesCatalog->count() === 1 ? 'servicio' : 'servicios' }}</small>
                </button>
                @foreach ($servicesCatalog as $service)
                  @php
                    $contracts = $service->contractedServices;
                    $activeContracts = $contracts->where('status', 'active');
                    $serviceIcon = match ($service->external_id) {
                      'consulta-externa' => 'consultation',
                      'hemodinamia' => 'heart',
                      'laboratorio' => 'microscope',
                      'nutricion-parenteral' => 'nutrition',
                      'quimioterapias' => 'infusion',
                      'central-de-mezclas' => 'mixtures',
                      'mantenimiento-equipo-medico' => 'maintenance',
                      'osteosintesis' => 'osteosynthesis',
                      'farmacia-externa' => 'pharmacy',
                      default => 'service',
                    };
                  @endphp
                  <button type="button"
                          @class(['institution-service-carousel-button', 'is-active' => $loop->first])
                          data-service-carousel-button="{{ $service->id }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                    <span class="institution-service-carousel-icon is-{{ $serviceIcon }}" aria-hidden="true">
                      @switch($serviceIcon)
                        @case('consultation')
                          <svg viewBox="0 0 24 24"><path d="M6 4v5a4 4 0 0 0 8 0V4"/><path d="M10 13v2a5 5 0 0 0 10 0v-2"/><circle cx="20" cy="10" r="2"/><path d="M4 4h4M12 4h4"/></svg>
                          @break
                        @case('heart')
                          <svg viewBox="0 0 24 24"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8Z"/><path d="M3 12h4l2-4 4 8 2-4h6"/></svg>
                          @break
                        @case('microscope')
                          <svg viewBox="0 0 24 24"><path d="M6 18h8"/><path d="M3 22h18"/><path d="M14 22a7 7 0 0 0 7-7h-4a3 3 0 0 1-3 3"/><path d="m9 14 6-6"/><path d="m7 12 4 4"/><path d="M10 5 7 8l6 6 3-3Z"/></svg>
                          @break
                        @case('nutrition')
                          <svg viewBox="0 0 24 24"><path d="M9 2h6"/><path d="M10 2v7l-4 8a3.5 3.5 0 0 0 3.1 5h5.8a3.5 3.5 0 0 0 3.1-5l-4-8V2"/><path d="M8 15h8"/></svg>
                          @break
                        @case('infusion')
                          <svg viewBox="0 0 24 24"><path d="M9 2h6v9a3 3 0 0 1-6 0V2Z"/><path d="M12 14v8"/><path d="M8 22h8"/><path d="M9 6h6"/></svg>
                          @break
                        @case('mixtures')
                          <svg viewBox="0 0 24 24"><path d="M8 3h8"/><path d="M10 3v6l-4.5 8.5A3 3 0 0 0 8.2 22h7.6a3 3 0 0 0 2.7-4.5L14 9V3"/><path d="M8 16h8"/></svg>
                          @break
                        @case('maintenance')
                          <svg viewBox="0 0 24 24"><path d="m14.7 6.3 3-3a4 4 0 0 1-5 5l-7 7a2 2 0 0 0 2.8 2.8l7-7a4 4 0 0 1 5-5l-3 3"/><path d="m3 21 5-5"/></svg>
                          @break
                        @case('osteosynthesis')
                          <svg viewBox="0 0 24 24"><path d="M8.5 8.5 15.5 15.5"/><path d="M6.5 11.5a3 3 0 1 1 3-5l8 8a3 3 0 1 1-5 3Z"/></svg>
                          @break
                        @case('pharmacy')
                          <svg viewBox="0 0 24 24"><path d="M5 4h6a4 4 0 0 1 0 8H5V4Z"/><path d="M5 20V4M10 12l7 8M18 14l-6 6"/></svg>
                          @break
                        @default
                          <svg viewBox="0 0 24 24"><path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/></svg>
                      @endswitch
                    </span>
                    <strong>{{ $service->name }}</strong>
                    <small>{{ $activeContracts->count() }} {{ $activeContracts->count() === 1 ? 'hospital' : 'hospitales' }}</small>
                  </button>
                @endforeach
              </div>
              <button type="button" class="institution-service-carousel-arrow" data-service-carousel-next aria-label="Servicio siguiente">&rsaquo;</button>
            </section>

            <div class="institution-service-panels">
              <article class="institution-service-panel institution-catalog-section-panel" data-service-panel="all" hidden>
                <header class="institution-service-panel-header">
                  <div class="institution-service-copy">
                    <h2>Todos los servicios</h2>
                    <p>Catálogo institucional de {{ $institution->name }}</p>
                    <div><span class="institution-native-status">{{ $servicesCatalog->count() }} {{ $servicesCatalog->count() === 1 ? 'servicio' : 'servicios' }}</span></div>
                  </div>
                </header>
                @include('institution._service_filter_toolbar', [
                  'filterScope' => 'all',
                  'totalCount' => $servicesCatalog->count(),
                  'activeCount' => $servicesCatalog->where('status', 'active')->count(),
                  'inactiveCount' => $servicesCatalog->where('status', 'inactive')->count(),
                  'searchPlaceholder' => 'Buscar servicio o categoría',
                ])
                <div class="institution-native-table-scroll" data-operational-table-scroll>
                  <table class="institution-native-table institution-service-all-table" aria-label="Todos los servicios" data-drsam-table-filter-empty>
                    <thead><tr><th>Servicio</th><th>Categoría</th><th>Hospitales habilitados</th><th>Estatus</th><th>Acciones</th></tr></thead>
                    <tbody>
                      @foreach ($servicesCatalog as $service)
                        @php $enabledUnits = $service->contractedServices->where('status', 'active')->count(); @endphp
                        <tr data-institution-service-row
                            data-service-row-status="{{ $service->status }}"
                            data-service-row-search="{{ str($service->name.' '.$service->specialty.' '.$service->category)->lower() }}">
                          <td><strong>{{ $service->name }}</strong><small>{{ $service->specialty ?? 'Servicio general' }}</small></td>
                          <td>{{ $service->category ?? 'Sin categoria' }}</td>
                          <td>{{ $enabledUnits }} {{ $enabledUnits === 1 ? 'hospital' : 'hospitales' }}</td>
                          <td><span class="institution-native-status">{{ $statusText($service->status) }}</span></td>
                          <td><button type="button" data-service-select="{{ $service->id }}">Ver detalle</button></td>
                        </tr>
                      @endforeach
                      <tr data-service-empty hidden>
                        <td colspan="5">
                          <div class="institution-service-empty">
                            <strong>No hay servicios que coincidan con los filtros</strong>
                            <p>Prueba con otro nombre, categoría o estatus.</p>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </article>
              @foreach ($servicesCatalog as $service)
                @php
                  $contracts = $service->contractedServices;
                  $activeContracts = $contracts->where('status', 'active');
                  $latestEnd = $contracts->pluck('ends_at')->filter()->sortDesc()->first();
                @endphp
                <article class="institution-service-panel institution-catalog-section-panel" data-service-panel="{{ $service->id }}" @if (! $loop->first) hidden @endif>
                  <header class="institution-service-panel-header">
                    <div class="institution-service-copy">
                      <h2>{{ $service->name }}</h2>
                      <p>
                        {{ $service->category ?? 'Sin categoria' }} &middot;
                        {{ $service->specialty ?? 'Servicio general' }} &middot;
                        {{ $latestEnd ? 'Vigencia '.$latestEnd->format('d/m/Y') : 'Sin vigencia' }}
                      </p>
                      <div>
                        <span class="institution-native-status">{{ $statusText($service->status) }}</span>
                        <small>{{ $activeContracts->count() }} {{ $activeContracts->count() === 1 ? 'hospital habilitado' : 'hospitales habilitados' }}</small>
                      </div>
                    </div>
                    <div class="institution-service-actions">
                      <button type="button" data-service-units-toggle="{{ $service->id }}" aria-haspopup="dialog" aria-controls="institution-service-units-{{ $service->id }}">+&nbsp; Habilitar servicio a unidades</button>
                      <button type="button" data-service-edit="{{ $service->id }}" aria-haspopup="dialog" aria-controls="institution-service-edit-{{ $service->id }}">Editar</button>
                      <button type="button" class="is-info" data-service-contract="{{ $service->id }}" aria-haspopup="dialog" aria-controls="institution-service-contract-{{ $service->id }}">Información del contrato</button>
                    </div>
                  </header>

                  @include('institution._service_filter_toolbar', [
                    'filterScope' => (string) $service->id,
                    'totalCount' => $contracts->count(),
                    'activeCount' => $activeContracts->count(),
                    'inactiveCount' => $contracts->where('status', 'inactive')->count(),
                    'searchPlaceholder' => 'Buscar hospital, CLUES o ubicación',
                  ])

                  <div class="institution-native-table-scroll" data-operational-table-scroll>
                    <table class="institution-native-table institution-service-hospitals-table" aria-label="Hospitales de {{ $service->name }}" data-drsam-table-filter-empty>
                      <thead>
                        <tr>
                          <th>Hospital</th>
                          <th>CLUES</th>
                          <th>Ubicación</th>
                          <th>Vigencia</th>
                          <th>Contrato</th>
                          <th>Estatus</th>
                        </tr>
                      </thead>
                      <tbody>
                        @foreach ($contracts as $contract)
                          @php
                            $unit = $contract->medicalUnit;
                            $unitLocation = collect([
                              $unit?->city ?? $unit?->municipality,
                              $unit?->state ?? $unit?->entity,
                            ])->filter()->implode(', ');
                          @endphp
                          <tr data-institution-service-row
                              data-service-row-status="{{ $contract->status }}"
                              data-service-row-search="{{ str(($unit?->name ?? '').' '.($unit?->clues ?? $unit?->code ?? '').' '.$unitLocation.' '.$contract->contract_number)->lower() }}">
                            <td>
                              <strong>{{ $unit?->name ?? 'Sin unidad' }}</strong>
                              <small>{{ $unit?->type ?? $unit?->typology ?? 'Unidad medica' }}</small>
                            </td>
                            <td>{{ $unit?->clues ?? $unit?->code ?? 'Sin CLUES' }}</td>
                            <td>{{ $unitLocation ?: 'Sin ubicacion' }}</td>
                            <td>{{ $contract->starts_at?->format('d/m/Y') ?? 'Sin inicio' }} - {{ $contract->ends_at?->format('d/m/Y') ?? 'Sin vencimiento' }}</td>
                            <td>{{ $contract->contract_number ?? 'Sin contrato' }}</td>
                            <td><span class="institution-native-status">{{ $statusText($contract->status) }}</span></td>
                          </tr>
                        @endforeach
                        <tr data-service-empty @if ($contracts->isNotEmpty()) hidden @endif>
                          <td colspan="6">
                            <div class="institution-service-empty">
                              <svg viewBox="0 0 48 48" aria-hidden="true">
                                <path d="M3 43h42M13 43V7a2 2 0 0 1 2-2h18a2 2 0 0 1 2 2v36M13 17H5v26m30-26h8v26M20 43V32h8v11M24 11v10m-5-5h10"/>
                              </svg>
                              @if ($contracts->isEmpty())
                                <strong>No hay hospitales habilitados para este servicio</strong>
                                <p>Usa «Habilitar servicio a unidades» para asignar el primer hospital.</p>
                              @else
                                <strong>No hay hospitales que coincidan con los filtros</strong>
                                <p>Prueba con otro hospital, CLUES o estatus.</p>
                              @endif
                            </div>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>

                </article>
              @endforeach
            </div>
          @else
            <section class="institution-native-table-card institution-native-table-card-wide">
              <div class="institution-native-table-heading"><p>No hay servicios registrados.</p></div>
            </section>
          @endif
        </div>
        @include('institution._service_details', ['services' => $servicesCatalog])
        @push('scripts')
          <script defer src="{{ asset('js/institution-service-dialogs.js') }}?v={{ filemtime(public_path('js/institution-service-dialogs.js')) }}"></script>
        @endpush
        <script>
          (() => {
            const serviceCarousel = document.querySelector('[data-service-carousel]');
            const serviceCreateDialog = document.querySelector('[data-service-create-dialog]');
            const serviceCarouselButtons = [...document.querySelectorAll('[data-service-carousel-button]')];
            const servicePanels = [...document.querySelectorAll('[data-service-panel]')];
            const showServicePanel = (id) => {
              serviceCarouselButtons.forEach((button) => {
                const active = button.dataset.serviceCarouselButton === id;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', String(active));
              });
              servicePanels.forEach((panel) => panel.hidden = panel.dataset.servicePanel !== id);
            };
            serviceCarouselButtons.forEach((button) => button.addEventListener('click', () => showServicePanel(button.dataset.serviceCarouselButton)));
            document.querySelectorAll('[data-service-select]').forEach((button) => button.addEventListener('click', () => showServicePanel(button.dataset.serviceSelect)));
            document.querySelectorAll('[data-service-create-open]').forEach((button) => {
              button.addEventListener('click', () => serviceCreateDialog?.showModal());
            });
            document.querySelector('[data-service-create-close]')?.addEventListener('click', () => serviceCreateDialog?.close());
            serviceCreateDialog?.addEventListener('click', (event) => {
              if (event.target === serviceCreateDialog) serviceCreateDialog.close();
            });
            if (serviceCreateDialog?.dataset.openOnLoad === 'true') serviceCreateDialog.showModal();
            document.querySelector('[data-service-carousel-prev]')?.addEventListener('click', () => serviceCarousel?.scrollBy({ left: -280, behavior: 'smooth' }));
            document.querySelector('[data-service-carousel-next]')?.addEventListener('click', () => serviceCarousel?.scrollBy({ left: 280, behavior: 'smooth' }));
            document.querySelectorAll('[data-service-filter-scope]').forEach((toolbar) => {
              const panel = toolbar.closest('[data-service-panel]');
              const rows = [...panel.querySelectorAll('[data-institution-service-row]')];
              const empty = panel.querySelector('[data-service-empty]');
              const buttons = [...toolbar.querySelectorAll('[data-service-row-filter]')];
              const search = toolbar.querySelector('[data-service-row-search]');
              let status = 'all';
              const normalize = (value) => (value ?? '').toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
              const apply = () => {
                const term = normalize(search.value);
                rows.forEach((row) => {
                  const statusMatches = status === 'all' || row.dataset.serviceRowStatus === status;
                  const searchMatches = !term || normalize(row.dataset.serviceRowSearch || row.textContent).includes(term);
                  row.hidden = ! statusMatches || ! searchMatches;
                });
                empty.hidden = rows.some(row => !row.hidden && !row.classList.contains('drsam-table-filter-hidden'));
              };
              panel.addEventListener('drsam:filtered', apply);
              buttons.forEach((button) => button.addEventListener('click', () => {
                status = button.dataset.serviceRowFilter;
                buttons.forEach((candidate) => {
                  const active = candidate === button;
                  candidate.classList.toggle('is-active', active);
                  candidate.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                apply();
              }));
              search.addEventListener('input', apply);
            });
            const selected = @js((string) old('service_id', session('service_id', '')));
            const selectedButton = serviceCarouselButtons.find(button => button.dataset.serviceCarouselButton === selected);
            if (selectedButton) {
              showServicePanel(selected);
              selectedButton.scrollIntoView({block: 'nearest', inline: 'nearest'});
            }
          })();
        </script>
      @elseif ($activeSection === 'medications')
        @php
          $medicationCount = $catalogItems->count();
        @endphp
        <section class="institution-native-table-card institution-native-table-card-wide institution-medication-card" data-medication-list-panel>
          <div class="institution-native-table-scroll">
            <table class="institution-native-table institution-medication-table">
              <thead>
                <tr>
                  <th>Activo</th>
                  <th>Medicamento</th>
                  <th>Clave</th>
                  <th>Categoria</th>
                  <th>Presentacion</th>
                  <th>Concentracion</th>
                  <th>Via de administracion</th>
                  <th>Estatus</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($catalogItems as $item)
                  @php
                    $itemGroup = data_get($item->metadata, 'group', $item->therapeutic_group ?? 'Grupo no clasificado');
                    $rawDescription = (string) ($item->description ?? '');
                    $itemDescription = $rawDescription !== '' ? $rawDescription : ($item->presentation ?? $item->generic_name ?? 'Sin descripcion');
                    $itemPresentation = $item->presentation ?? data_get($item->metadata, 'presentation');
                    if (!$itemPresentation && preg_match('/^[^,\d]+/', $itemDescription, $presentationMatches)) {
                      $itemPresentation = trim($presentationMatches[0]);
                    }
                    $itemConcentration = data_get($item->metadata, 'concentration') ?? data_get($item->metadata, 'dose');
                    if (!$itemConcentration && preg_match('/\b\d+(?:[.,]\d+)?\s*(?:mg|mcg|g|ml|ui|%|mg\/ml|mg\/dosis)\b/i', $itemDescription, $concentrationMatches)) {
                      $itemConcentration = $concentrationMatches[0];
                    }
                    $routeSource = strtolower($itemDescription.' '.($itemPresentation ?? ''));
                    $itemRoute = data_get($item->metadata, 'route') ?? data_get($item->metadata, 'administration_route');
                    if (!$itemRoute) {
                      $itemRoute = match (true) {
                        str_contains($routeSource, 'inhal') || str_contains($routeSource, 'aerosol') => 'Inhalatoria',
                        str_contains($routeSource, 'inyect') || str_contains($routeSource, 'intraven') || str_contains($routeSource, 'intramus') => 'Parenteral',
                        str_contains($routeSource, 'crema') || str_contains($routeSource, 'unguento') || str_contains($routeSource, 'gel') => 'Topica',
                        str_contains($routeSource, 'tableta') || str_contains($routeSource, 'capsula') || str_contains($routeSource, 'suspension') || str_contains($routeSource, 'jarabe') => 'Oral',
                        default => 'No especificada',
                      };
                    }
                    $mobileUnits = data_get($item->metadata, 'mobile_units', 'No');
                    $basicUnits = data_get($item->metadata, 'basic_units', 'Si');
                    $cessa = data_get($item->metadata, 'cessa', 'Si');
                    $availabilityValue = fn ($value) => match (strtolower((string) $value)) {
                      'si', 'sÃ­', '1', 'true' => 'yes',
                      'no', '0', 'false' => 'no',
                      default => 'undefined',
                    };
                  @endphp
                  <tr data-medication-row
                      data-institution-catalog-row="medications"
                      data-institution-catalog-status="{{ $item->status }}"
                      data-institution-catalog-search="{{ str($item->name.' '.$item->cnis.' '.$itemGroup.' '.$itemPresentation.' '.$itemConcentration.' '.$itemRoute)->lower() }}">
                    <td>
                      <form method="post"
                            action="{{ route('institution.medications.status', $item) }}"
                            class="institution-medication-status-toggle"
                            data-institution-medication-toggle>
                        @csrf
                        @method('patch')
                        <input type="hidden" name="institution" value="{{ $institution->id }}">
                        <input type="hidden" name="status" value="{{ $item->status === 'active' ? 'inactive' : 'active' }}">
                        <button type="submit"
                                @class(['institution-medication-status-switch', 'is-on' => $item->status === 'active'])
                                role="switch"
                                aria-checked="{{ $item->status === 'active' ? 'true' : 'false' }}"
                                aria-label="{{ $item->status === 'active' ? 'Desactivar' : 'Activar' }} {{ $item->name }}"
                                title="{{ $item->status === 'active' ? 'Desactivar' : 'Activar' }}">
                          <span aria-hidden="true"></span>
                        </button>
                      </form>
                    </td>
                    <td><strong>{{ $item->name }}</strong></td>
                    <td>{{ $item->cnis ?? 'Sin clave' }}</td>
                    <td>{{ $itemGroup }}</td>
                    <td>{{ $itemPresentation ?? 'Sin presentacion' }}</td>
                    <td>{{ $itemConcentration ?? 'No especificada' }}</td>
                    <td>{{ $itemRoute }}</td>
                    <td><span @class(['institution-native-status', 'is-inactive' => $item->status === 'inactive'])
                              data-institution-medication-status-label>{{ $statusText($item->status) }}</span></td>
                    <td>
                      <div class="institution-native-actions institution-medication-actions">
                        <button type="button" class="institution-medication-edit"
                                    data-edit-medication="{{ $item->id }}" aria-haspopup="dialog" aria-controls="institution-medication-dialog"
                                    data-update-url="{{ route('institution.medications.update', $item) }}"
                                    data-cnis="{{ $item->cnis }}"
                                    data-group="{{ $itemGroup }}"
                                    data-name="{{ $item->name }}"
                                    data-description="{{ $itemDescription }}"
                                    data-mobile-units="{{ $availabilityValue($mobileUnits) }}"
                                    data-basic-units="{{ $availabilityValue($basicUnits) }}"
                                    data-cessa="{{ $availabilityValue($cessa) }}"
                                    data-status="{{ $item->status }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="m16.5 3.5 4 4L8 20H4v-4Z"/></svg>
                          Editar
                        </button>
                        <button type="button" class="danger" aria-label="Eliminar medicamento {{ $item->name }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>
                          Eliminar
                        </button>
                      </div>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="9">No hay medicamentos institucionales registrados.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <footer class="institution-native-table-footer institution-native-table-footer-all-results">
            <span>Mostrando {{ number_format($medicationCount) }} de {{ number_format($medicationCount) }} {{ $medicationCount === 1 ? 'medicamento' : 'medicamentos' }}</span>
          </footer>
        </section>

        <script>
          (() => {
            const updateMedicationCounts = () => {
              const rows = [...document.querySelectorAll('[data-institution-catalog-row="medications"]')];
              const counts = rows.reduce((totals, row) => {
                const status = row.dataset.institutionCatalogStatus;
                if (status === 'active' || status === 'inactive') totals[status] += 1;
                return totals;
              }, { active: 0, inactive: 0 });

              Object.entries(counts).forEach(([status, count]) => {
                const badge = document.querySelector(`[data-institution-toolbar-filter="${status}"] b`);
                if (badge) badge.textContent = count;
              });
            };
            document.querySelectorAll('[data-institution-medication-toggle]').forEach((toggleForm) => {
              toggleForm.addEventListener('submit', async (event) => {
                event.preventDefault();

                const button = toggleForm.querySelector('[role="switch"]');
                if (! button || button.disabled) return;

                const row = toggleForm.closest('[data-medication-row]');
                const scrollPosition = { x: window.scrollX, y: window.scrollY };
                button.disabled = true;

                try {
                  const response = await fetch(toggleForm.action, {
                    method: 'POST',
                    body: new FormData(toggleForm),
                    credentials: 'same-origin',
                    headers: {
                      Accept: 'application/json',
                      'X-Requested-With': 'XMLHttpRequest',
                    },
                  });

                  if (! response.ok) throw new Error(`HTTP ${response.status}`);

                  const { status } = await response.json();
                  const isActive = status === 'active';
                  const actionLabel = isActive ? 'Desactivar' : 'Activar';
                  const medicationName = row?.querySelector('td:nth-child(2) strong')?.textContent?.trim() ?? 'medicamento';

                  toggleForm.elements.namedItem('status').value = isActive ? 'inactive' : 'active';
                  button.classList.toggle('is-on', isActive);
                  button.setAttribute('aria-checked', isActive ? 'true' : 'false');
                  button.setAttribute('aria-label', `${actionLabel} ${medicationName}`);
                  button.title = actionLabel;

                  if (row) {
                    row.dataset.institutionCatalogStatus = status;
                    row.querySelector('[data-institution-medication-status-label]')?.classList.toggle('is-inactive', ! isActive);
                    const statusLabel = row.querySelector('[data-institution-medication-status-label]');
                    if (statusLabel) statusLabel.textContent = isActive ? 'Activo' : 'Inactivo';
                    const editButton = row.querySelector('[data-edit-medication]');
                    if (editButton) editButton.dataset.status = status;
                  }

                  updateMedicationCounts();
                  document.dispatchEvent(new CustomEvent('institution:catalog-local-filter'));
                } catch (error) {
                  console.error('No se pudo actualizar el estado del medicamento.', error);
                } finally {
                  button.disabled = false;
                  window.scrollTo(scrollPosition.x, scrollPosition.y);
                }
              });
            });
          })();
        </script>
      @elseif ($activeSection === 'doctors')
        <section class="institution-native-table-card institution-native-table-card-wide">
          <div class="institution-native-table-scroll">
            <table class="institution-native-table">
              <thead>
                <tr>
                  <th>Medico</th>
                  <th>Cedula</th>
                  <th>Especialidad</th>
                  <th>Unidad</th>
                  <th>Servicio</th>
                  <th>Estatus</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($institutionDoctorRows as $doctorRow)
                  @php
                    $doctor = $doctorRow['doctor'];
                    $doctorUnit = $doctorRow['unit'];
                  @endphp
                  <tr data-institution-catalog-row="doctors"
                      data-institution-catalog-status="{{ $doctor->status }}"
                      data-institution-catalog-search="{{ str($doctor->full_name.' '.$doctor->professional_license.' '.$doctor->specialty.' '.$doctor->subspecialty.' '.$doctor->service_name.' '.$doctorUnit->name.' '.$doctorUnit->clues.' '.$doctorUnit->code)->lower() }}">
                    <td><strong>{{ $doctor->full_name }}</strong><small>{{ $doctor->subspecialty ?? 'Atencion clinica' }}</small></td>
                    <td>{{ $doctor->professional_license ?? 'Sin cedula' }}</td>
                    <td>{{ $doctor->specialty ?? 'Sin especialidad' }}</td>
                    <td><strong>{{ $doctorUnit->name }}</strong><small>{{ $doctorUnit->clues ?? $doctorUnit->code ?? 'Sin clave' }}</small></td>
                    <td>{{ $doctor->service_name ?? 'Sin servicio' }}</td>
                    <td><span class="institution-native-status">{{ $statusText($doctor->status) }}</span></td>
                  </tr>
                @empty
                  <tr><td colspan="6" class="institution-native-empty">Sin medicos adscritos registrados.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </section>
      @elseif ($activeSection === 'specialties')
        @php
          $specialtyItems = $institutionSpecialtyItems;
        @endphp
        <section class="institution-native-table-card institution-native-table-card-wide institution-specialty-card" data-specialty-list-panel>
          <div class="institution-native-table-scroll">
            <table class="institution-native-table institution-specialty-table">
              <thead><tr><th>No.</th><th>Especialidad</th><th>Estatus</th><th>Acciones</th></tr></thead>
              <tbody>
                @forelse ($specialtyItems as $specialty)
                  <tr data-specialty-row
                      data-institution-catalog-row="specialties"
                      data-institution-catalog-status="{{ $specialty->status }}"
                      data-institution-catalog-search="{{ str($specialty->name)->lower() }}"
                      data-name="{{ str($specialty->name)->lower() }}"
                      data-status="{{ $specialty->status }}">
                    <td>{{ $loop->iteration }}</td>
                    <td><strong>{{ $specialty->name }}</strong><span>Catálogo institucional</span></td>
                    <td><span class="institution-native-status">{{ $statusText($specialty->status) }}</span></td>
                    <td>
                      <div class="institution-native-actions institution-specialty-actions" role="group" aria-label="Acciones de {{ $specialty->name }}">
                        <button type="button" class="institution-specialty-action" data-edit-specialty
                                data-update-url="{{ route('institution.specialties.update', $specialty->id) }}"
                                data-name="{{ $specialty->name }}"
                                data-status="{{ $specialty->status }}">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9M16.5 3.5l4 4L8 20H4v-4Z"/></svg>
                          Editar
                        </button>
                        <form method="post" action="{{ route('institution.specialties.status', $specialty->id) }}">
                          @csrf
                          @method('patch')
                          <input type="hidden" name="institution" value="{{ $institution->id }}">
                          <input type="hidden" name="status" value="{{ $specialty->status === 'active' ? 'inactive' : 'active' }}">
                          <button type="submit" class="institution-specialty-action status-action">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                              <circle cx="12" cy="12" r="9"/>
                              <path d="{{ $specialty->status === 'active' ? 'M9.5 9v6M14.5 9v6' : 'M10 8.5v7l5-3.5Z' }}"/>
                            </svg>
                            {{ $specialty->status === 'active' ? 'Inactivar' : 'Activar' }}
                          </button>
                        </form>
                        <form method="post" action="{{ route('institution.specialties.destroy', $specialty->id) }}"
                              onsubmit="return confirm('¿Deseas eliminar definitivamente esta especialidad? Esta acción no se puede deshacer.')">
                          @csrf
                          @method('delete')
                          <input type="hidden" name="institution" value="{{ $institution->id }}">
                          <button type="submit" class="institution-specialty-action danger">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/></svg>
                            Eliminar
                          </button>
                        </form>
                      </div>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="4">No hay especialidades institucionales registradas.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </section>

        <section class="institution-native-table-card institution-native-table-card-wide institution-specialty-form-card"
                 data-specialty-form-panel hidden>
          <div class="institution-native-table-heading">
            <div>
              <h2 data-specialty-form-title>Nueva especialidad</h2>
              <p>Captura o actualiza especialidades disponibles para las unidades de la institucion.</p>
            </div>
            <button type="button" data-hide-specialty-form>Regresar</button>
          </div>
          <form method="post" action="{{ route('institution.specialties.store') }}"
                data-store-action="{{ route('institution.specialties.store') }}"
                class="institution-specialty-form" data-specialty-form>
            @csrf
            <input type="hidden" name="_method" value="patch" data-specialty-method disabled>
            <input type="hidden" name="institution" value="{{ $institution->id }}">
            <input type="hidden" name="form_context" value="specialty">
            <input type="hidden" name="form_mode" value="create" data-specialty-mode>
            <label>Nombre de especialidad
              <input name="name" value="{{ old('form_context') === 'specialty' ? old('name') : '' }}" required>
            </label>
            <label>Estatus
              <select name="status" required>
                <option value="active" @selected(old('form_context') !== 'specialty' || old('status', 'active') === 'active')>Activo</option>
                <option value="inactive" @selected(old('form_context') === 'specialty' && old('status') === 'inactive')>Inactivo</option>
              </select>
            </label>
            <button type="submit">Guardar especialidad</button>
          </form>
        </section>

        <script>
          (() => {
            const listPanel = document.querySelector('[data-specialty-list-panel]');
            const formPanel = document.querySelector('[data-specialty-form-panel]');
            const specialtyForm = document.querySelector('[data-specialty-form]');
            const methodField = document.querySelector('[data-specialty-method]');
            const modeField = document.querySelector('[data-specialty-mode]');
            const formTitle = document.querySelector('[data-specialty-form-title]');
            const showForm = () => {
              listPanel.hidden = true;
              formPanel.hidden = false;
              formPanel.querySelector('input:not([type="hidden"])')?.focus();
            };
            document.querySelector('[data-show-specialty-form]').addEventListener('click', () => {
              specialtyForm.reset();
              specialtyForm.action = specialtyForm.dataset.storeAction;
              methodField.disabled = true;
              modeField.value = 'create';
              formTitle.textContent = 'Nueva especialidad';
              showForm();
            });
            document.querySelectorAll('[data-edit-specialty]').forEach((button) => {
              button.addEventListener('click', () => {
                specialtyForm.action = button.dataset.updateUrl;
                methodField.disabled = false;
                modeField.value = 'edit';
                formTitle.textContent = 'Editar especialidad';
                specialtyForm.elements.namedItem('name').value = button.dataset.name;
                specialtyForm.elements.namedItem('status').value = button.dataset.status;
                showForm();
              });
            });
            document.querySelector('[data-hide-specialty-form]').addEventListener('click', () => {
              formPanel.hidden = true;
              listPanel.hidden = false;
            });

            @if ($errors->any() && old('form_context') === 'specialty')
              showForm();
            @endif
          })();
        </script>

      @elseif ($activeSection === 'create-service')
        <section class="institution-unit-create-card institution-service-create-card">
          <header><h2>Nuevo servicio</h2></header>
          @include('institution._service_create_form')
        </section>

      @endif

      @if ($catalogDialog)
        @include('institution._catalog_dialog')
      @endif
    </section>

    <footer class="institution-footer">
      <button type="button" aria-haspopup="dialog" aria-controls="institution-help" data-center-open>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 14v-2a9 9 0 0 1 18 0v6a3 3 0 0 1-3 3h-5M3 12h4v6H5a2 2 0 0 1-2-2zm18 0h-4v6h4"/></svg>
        Centro de ayuda
      </button>
      <a class="institution-agent-menu-link" href="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => 'agents']) }}"
         aria-haspopup="dialog" aria-controls="institution-agents" data-center-open>
        <span aria-hidden="true">@include('unit.agents.icon')</span>
        Centro de agentes
      </a>
    </footer>
    @include('institution._centers')
  </div>
@endsection
