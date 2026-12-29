@php
  $navigation = [
    'units' => ['Hospitales', 'M3 21h18M5 21V4h10v17M15 9h4v12M8 8h4M8 12h4M9 21v-5h2v5'],
    'subunits' => ['Centros de Atención y Servicios', 'M9 3h6v5H9zM12 8v4M4 16v-4h16v4M12 12v4M2 16h4v5H2zM10 16h4v5h-4zM18 16h4v5h-4z'],
    'services' => ['Servicios integrales', 'M5 3H3v5a5 5 0 0 0 10 0V3h-2M8 13v2a5.5 5.5 0 0 0 11 0v-3M19 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 1 0 0 5'],
    'medications' => ['Medicamentos', 'M4 20a5 5 0 0 1 0-7l9-9a5 5 0 0 1 7 7l-9 9a5 5 0 0 1-7 0ZM8 9l7 7M6 16l2-2'],
    'doctors' => ['Médicos', 'M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM3 21v-3a5 5 0 0 1 5-5l4 4 4-4a5 5 0 0 1 5 5v3M12 17v4M16 18h2'],
    'specialties' => ['Especialidades', 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9Z'],
  ];
  $currentUser = auth()->user();
  $canChooseInstitution = in_array($currentUser->role, ['superadmin', 'admin'], true)
    && ! $currentUser->institution && $availableInstitutions->count() > 1;
  $region = $institution->state ?: data_get($institution->metadata, 'state');
@endphp

<header class="institution-masthead">
  <div class="institution-top-row">
    <x-klini-brand label="Institución" />
    <div class="institution-workspace-context">
      <strong>{{ $institutionLabel }}</strong>
      @if ($canChooseInstitution)
        <details class="institution-picker">
          <summary aria-label="Cambiar institución, {{ $region ?: $institutionLabel }}">
            {{ $region ?: 'Cambiar institución' }}
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
          </summary>
          <nav aria-label="Cambiar institución">
            @foreach ($availableInstitutions as $option)
              <a href="{{ route('institution.dashboard', ['institution' => $option->id, 'section' => $activeMenu]) }}"
                 @if ($option->is($institution)) aria-current="true" @endif>{{ $option->name }}</a>
            @endforeach
          </nav>
        </details>
      @elseif ($region)
        <small>{{ $region }}</small>
      @endif
    </div>
    <div class="institution-workspace-session">
      <a href="{{ route('dashboard') }}">Módulos Klini</a>
      @if ($currentUser->role === 'superadmin')
        <a href="{{ route('superadmin.catalog', 'access') }}">Administrar accesos</a>
      @endif
      <x-klini-session-menu :show-profile="true" />
    </div>
  </div>
</header>

<nav class="institution-navigation" aria-label="Navegación institucional">
  @foreach ($navigation as $section => [$label, $path])
    <a href="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => $section]) }}"
       @if ($activeMenu === $section) aria-current="page" @endif>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
      {{ $label }}
    </a>
  @endforeach
</nav>
