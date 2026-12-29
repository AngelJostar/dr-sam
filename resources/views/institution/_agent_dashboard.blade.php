@php
  $reports = config('institution_agents.reports');
  $icons = [
    'units' => 'M3 21V9h5m8 0h5v12M8 21V3h8v18M2 21h20M10 8h4m-2-2v4m-2 11v-5h4v5M5.5 13h.1m12.9 0h.1M5.5 17h.1m12.9 0h.1',
    'capacity' => 'M2 5v15m20 0v-8a2 2 0 0 0-2-2h-9v6m-9 0h20M9 11a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0Z',
    'services' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
    'contracts' => 'M5 2h9l5 5v15H5zM14 2v6h5M9 12h6m-6 4h4',
    'maintenance' => 'M20.8 7a6 6 0 0 1-7.5 7.5l-6.6 6.6a2.8 2.8 0 0 1-4-4l6.6-6.6A6 6 0 0 1 17 3l-4 4 4 4z',
    'medications' => 'M4 12 12 4a5.65 5.65 0 0 1 8 8l-8 8a5.65 5.65 0 0 1-8-8ZM8 8l8 8',
    'doctors' => 'M4 4h2m4 0h2M4 4v5a4 4 0 0 0 8 0V4M8 13v2.5a5.5 5.5 0 0 0 11 0V12M21.5 9.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0Z',
    'specialties' => 'm12 2 3.1 6.4 7 1-5 5 1.1 7L12 18l-6.2 3.4 1.1-7-5-5 7-1z',
    'requests' => 'M9 5H5v17h14V5h-4M9 2h6v5H9zM8 14l3 3 5-6',
    'appointments' => 'M4 5h16a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1ZM7 3v4m10-4v4M3 10h18M8 14h1m3 0h1m3 0h1M8 17h1m3 0h1',
  ];
@endphp

<div class="ia-dashboard" data-reports data-csrf="{{ csrf_token() }}">
  <nav class="ia-carousel" aria-label="Carrusel de agentes">
    <button type="button" class="ia-button ia-arrow" data-slide="-1" aria-label="Agentes anteriores" disabled>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>
    </button>
    <div class="ia-track" data-report-track>
      <button type="button" class="ia-button ia-tile" data-home aria-pressed="true">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m2 11 10-9 10 9M5 9v12h5v-7h4v7h5V9"/></svg>
        Inicio
      </button>
      @foreach ($reports as $key => $report)
        <button type="button" class="ia-button ia-tile" data-report="{{ $key }}" aria-label="{{ $report['name'] }}" aria-pressed="false">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$key] }}"/></svg>
          {{ $report['label'] }}
        </button>
      @endforeach
    </div>
    <button type="button" class="ia-button ia-arrow" data-slide="1" aria-label="Agentes siguientes">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
    </button>
  </nav>

  <section data-overview aria-labelledby="ia-overview-title">
    <div class="ia-controls">
      <h3 id="ia-overview-title" tabindex="-1">Todos los agentes</h3>
      <span class="ia-count" data-total role="status">{{ count($reports) }} agentes</span>
      <label class="ia-search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
        <input type="search" placeholder="Buscar agente" aria-label="Buscar agente" data-report-search>
      </label>
      <button type="button" class="ia-button ia-secondary" data-show-templates>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3h13v14H8zM3 8v13h13M12 8h5m-5 4h3"/></svg>
        Plantillas
      </button>
    </div>
    <div class="ia-grid">
      @foreach ($reports as $key => $report)
        <button type="button" class="ia-button ia-card" data-report="{{ $key }}" data-scope="{{ $report['scope'] }}"
                data-url="{{ route('institution.agents.run', ['agent' => $key, 'institution' => $institution->id], false) }}">
          <span class="ia-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$key] }}"/></svg></span>
          <span><strong>{{ $report['name'] }}</strong><small>{{ $report['description'] }}</small></span>
          <svg class="ia-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
        </button>
      @endforeach
    </div>
    <p hidden data-no-match>No se encontraron agentes. Prueba con otro término.</p>
  </section>

  <section hidden data-detail aria-labelledby="ia-report-title">
    <button type="button" class="ia-button ia-back" data-home>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12H3m7-7-7 7 7 7"/></svg>
      Volver al inicio
    </button>
    <div class="ia-info">
      <div class="ia-icon" data-detail-icon></div>
      <div>
        <h3 id="ia-report-title" tabindex="-1"></h3>
        <p data-purpose></p>
      </div>
      <button type="button" class="ia-button ia-run" data-run>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4v16l13-8z"/></svg>
        <span>Correr agente</span>
      </button>
    </div>
    <section class="ia-result" aria-labelledby="ia-result-title">
      <header>
        <h4 id="ia-result-title">Resultado</h4>
        <time hidden></time>
      </header>
      <p role="status" data-message></p>
      <div data-output></div>
    </section>
  </section>
</div>
