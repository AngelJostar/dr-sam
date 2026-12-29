@php
  $links = [
    'profile' => ['Perfil', 'M20 21a8 8 0 0 0-16 0M16 7a4 4 0 1 0-8 0 4 4 0 0 0 8 0'],
    'services' => ['Servicios integrales', 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z'],
    'patients' => ['Pacientes', 'M19 21a7 7 0 0 0-14 0M16 7a4 4 0 1 0-8 0 4 4 0 0 0 8 0M12 14v4M10 16h4'],
    'doctors' => ['Médicos y Especialidades', 'M5 3H3v5a5 5 0 0 0 10 0V3h-2M8 13v2a5.5 5.5 0 0 0 11 0v-3M19 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 1 0 0 5'],
    'operation' => ['Operación', 'M4 20h16M7 20V8h4v12M13 20V4h4v16M9 12h.01M15 8h.01'],
    'medications' => ['Medicamentos', 'M4 20a5 5 0 0 1 0-7l9-9a5 5 0 0 1 7 7l-9 9a5 5 0 0 1-7 0ZM8 9l7 7M6 16l2-2'],
    'administration' => ['Administración', 'M3 21h18M5 17V9h3v8zM11 17V3h3v14zM17 17v-5h3v5z'],
    'users' => ['Usuarios', 'M9 3h6v5H9zM12 8v4M4 16v-4h16v4M12 12v4M2 16h4v5H2zM10 16h4v5h-4zM18 16h4v5h-4z'],
  ];
  $operationLinks = [
    'procedure-areas' => 'Áreas operativas y equipamiento',
    'personnel-services' => 'Personal, mantenimientos y servicios',
    'catalog' => 'Catálogo de la unidad',
  ];
  $unitLink = fn ($key) => route('unit.dashboard', ['unit' => $unit->id, 'section' => $key]);
@endphp

<header class="unit-masthead">
  <div class="unit-identity">
    <x-klini-brand />
    <span>Unidad</span>
    <div>
      @if ($unit->institution)<small>{{ $unit->institution->name }}</small>@endif
      <strong>{{ $unit->name }}</strong>
    </div>
  </div>
  <div class="unit-session">
    <a href="{{ route('dashboard') }}">← Módulos Klini</a>
    <x-klini-session-menu :show-profile="true" />
  </div>
</header>

<nav class="unit-native-menu">
  @foreach ($links as $key => [$label, $path])
    @if ($key === 'operation')
      <details class="unit-operation-links">
        <summary @class(['is-active' => isset($operationLinks[$section])])>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $label }}
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div>
          @foreach ($operationLinks as $item => $text)
            <a href="{{ $unitLink($item) }}" @if ($item === $section) aria-current="page" @endif>{{ $text }}</a>
          @endforeach
        </div>
      </details>
    @else
      <a href="{{ $unitLink($key) }}" @if ($key === $section || ($key === 'doctors' && $section === 'specialties')) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $label }}
      </a>
    @endif
  @endforeach
</nav>
