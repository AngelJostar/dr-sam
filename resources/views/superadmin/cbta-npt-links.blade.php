@extends('layouts.app', ['title' => 'Vínculos hospitalarios con MezclasPro'])

@section('body_class', 'superadmin-native-body superadmin-catalog-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/superadmin-hospital-links.css') }}?v={{ filemtime(public_path('css/superadmin-hospital-links.css')) }}">
@endpush

@push('scripts')
  <script src="{{ asset('js/superadmin-hospital-links.js') }}?v={{ filemtime(public_path('js/superadmin-hospital-links.js')) }}" defer></script>
@endpush

@section('content')
@php
  $inProgress = $invitations->contains(fn ($link) => in_array($link->status, ['sending', 'pending'], true));
  $canLink = $unit && ! $unit->nptExternalCode() && ! $hospitalLink && ! $setupRequired && ! $inProgress;
  $directoryItems = $directory['items'] ?? [];
  $previousLink = $invitations->first(fn ($link) => $link->status === 'revoked' && $link->remote_hospital_id);
  $pageFilters = ['unit' => $unit?->id, 'q' => $query];
  $labels = ['sending' => 'Confirmación pendiente de MezclasPro', 'pending' => 'Invitación anterior pendiente', 'accepted' => 'Vínculo activo', 'rejected' => 'Rechazado', 'expired' => 'Vencido', 'failed' => 'No activado', 'revoked' => 'Desvinculado'];
@endphp
<div class="superadmin-native-screen">
  @include('superadmin._topbar')
  @include('superadmin._sidebar', ['active' => 'cbta-npt-links'])

  <main class="superadmin-native-workspace hospital-links" aria-labelledby="hospital-links-title">
    <h1 class="superadmin-native-page-title" id="hospital-links-title">Vínculos hospitalarios</h1>
    <section class="superadmin-native-catalog-card">
      <header class="superadmin-native-section-heading">
        <div><h2>Vínculos hospitalarios con MezclasPro</h2><p>Consulta el directorio o vincula la misma unidad entre ambos sistemas.</p></div>
        <nav class="superadmin-native-heading-actions"><a href="{{ route('superadmin.cbta-npt-links.matches') }}">Vincular por CLUES</a></nav>
      </header>

      <form method="get" action="{{ route('superadmin.cbta-npt-links.index') }}" class="superadmin-native-catalog-filters hospital-links-filters">
        <label>Hospital en Klini
          <select name="unit" data-hospital-links-unit>
            <option value="">Consultar sin vincular</option>
            @foreach($units as $option)
              <option value="{{ $option->id }}" @selected($unit?->id === $option->id)>{{ $option->name }}{{ $option->institution ? ' · '.$option->institution->name : '' }}{{ $option->nptExternalCode() ? ' · Ya vinculado' : '' }}</option>
            @endforeach
          </select>
        </label>
        @if($canLink)
          <noscript>
            <label>Buscar hospital en MezclasPro<input name="q" value="{{ $query }}" maxlength="100"></label>
            <button type="submit">Consultar hospitales</button>
          </noscript>
        @else
          <label>Buscar hospital en MezclasPro
            <input name="q" value="{{ $query }}" maxlength="100" placeholder="Nombre, institución o municipio" class="superadmin-native-search">
          </label>
          <button type="submit">Consultar hospitales</button>
        @endif
      </form>

      @if($hospitalLink)
        <div class="hospital-links-current">
          <div class="hospital-links-note">
            <strong>{{ $unit->name }}</strong>
            <p><span class="superadmin-native-status-pill is-active">Vínculo hospitalario activo</span> Unidad #{{ $hospitalLink->remote_hospital_id }} de MezclasPro · NPT: {{ $unit->nptLinkId() ? 'habilitado' : 'no habilitado' }}.</p>
          </div>
          <details class="hospital-links-revoke">
            <summary>Desvincular hospital</summary>
            <form method="post" action="{{ route('superadmin.cbta-npt-links.revoke', $hospitalLink->id) }}" class="hospital-links-confirm">
              @csrf
              <p>Vas a desvincular <strong>{{ $unit->name }}</strong> de la unidad #{{ $hospitalLink->remote_hospital_id }} de MezclasPro. Se bloquearán nuevos envíos por este vínculo; los pedidos ya enviados no se cancelan.</p>
              <label class="hospital-links-check"><input type="checkbox" name="confirm_revoke" value="1" required> <span>Confirmo la desvinculación de este hospital.</span></label>
              <button type="submit">Confirmar desvinculación</button>
            </form>
          </details>
        </div>
      @elseif($unit?->nptExternalCode())
        <div class="hospital-links-note">
          <strong>{{ $unit->name }}</strong>
          <p><span class="superadmin-native-status-pill">Vínculo anterior</span> {{ $unit->nptExternalCode() }}. Solo los vínculos hospitalarios directos se pueden desvincular desde esta pantalla.</p>
        </div>
      @elseif($inProgress)
        <p class="hospital-links-note">Esta unidad tiene un vínculo en proceso. Consulta su estado en el historial antes de seleccionar otro hospital.</p>
      @endif
    </section>

    @if($canLink)
      <section class="superadmin-native-catalog-card" aria-labelledby="hospital-link-confirm-title">
        <header class="superadmin-native-section-heading">
          <div><h2 id="hospital-link-confirm-title">{{ $previousLink ? 'Volver a vincular hospital' : 'Vincular hospital' }}</h2><p>Unidad de Klini: {{ $unit->name }}{{ $unit->institution ? ' · '.$unit->institution->name : '' }}</p></div>
        </header>
        <form class="hospital-links-activation" method="post" action="{{ route('superadmin.cbta-npt-links.store', $unit) }}">
          @csrf
          <label class="hospital-links-destination" data-hospital-links-fallback>Hospital de destino en MezclasPro
            <select name="hospital_id" required data-hospital-links-native>
              <option value="">Selecciona un hospital</option>
              @foreach($directoryItems as $hospital)
                <option value="{{ $hospital['id'] }}">{{ $hospital['name'] }}{{ $hospital['municipality'] ? ' · '.$hospital['municipality'] : '' }} · #{{ $hospital['id'] }}{{ $previousLink && (int) $previousLink->remote_hospital_id === (int) $hospital['id'] ? ' · Destino anterior' : '' }}</option>
              @endforeach
            </select>
          </label>
          <div class="hospital-links-destination" data-hospital-links-picker data-search-url="{{ route('superadmin.cbta-npt-links.hospitals') }}" data-previous-id="{{ $previousLink?->remote_hospital_id }}" hidden>
            <label id="hospital-links-destination-label" for="hospital-links-destination-trigger">Hospital de destino en MezclasPro</label>
            <button id="hospital-links-destination-trigger" type="button" data-hospital-links-trigger aria-expanded="false" aria-controls="hospital-links-menu" aria-labelledby="hospital-links-destination-label hospital-links-destination-value">
              <span id="hospital-links-destination-value" data-hospital-links-value>Selecciona un hospital</span><span aria-hidden="true">▾</span>
            </button>
            <input type="hidden" name="hospital_id" data-hospital-links-destination-id disabled>
            <div id="hospital-links-menu" class="hospital-links-menu" data-hospital-links-menu hidden>
              <input id="hospital-links-destination-search" type="search" role="combobox" aria-label="Filtrar hospitales de MezclasPro" aria-autocomplete="list" aria-expanded="false"
                aria-controls="hospital-links-results" aria-describedby="hospital-links-search-status" maxlength="100" autocomplete="off"
                placeholder="Buscar por nombre, institución o municipio" data-hospital-links-search>
              <ul id="hospital-links-results" class="hospital-links-results" role="listbox" aria-label="Hospitales en MezclasPro" hidden></ul>
              <small id="hospital-links-search-status" role="status" aria-live="polite"></small>
              <button type="button" class="hospital-links-more" data-hospital-links-more hidden>Mostrar más hospitales</button>
            </div>
          </div>
          @if($previousLink)
            <p class="hospital-links-hint">Destino anterior: hospital #{{ $previousLink->remote_hospital_id }} de MezclasPro.</p>
          @endif
          <label class="hospital-links-check"><input type="checkbox" name="enable_npt" value="1"> <span>Habilitar NPT si el destino tiene un catálogo activo.</span></label>
          <label class="hospital-links-check"><input type="checkbox" name="confirm" value="1" required> <span>Confirmo que ambas unidades corresponden al mismo hospital.</span></label>
          <div class="hospital-links-activation-footer">
            <small>Vincular no envía pedidos ni autoriza la preparación de mezclas.</small>
            <button type="submit">{{ $previousLink ? 'Volver a vincular' : 'Vincular hospitales' }}</button>
          </div>
        </form>
      </section>
    @endif

    <section class="superadmin-native-catalog-card" aria-label="Directorio de MezclasPro">
      <header class="superadmin-native-section-heading">
        <div><h2>Hospitales de MezclasPro</h2><p>{{ $canLink ? 'Elige el hospital que corresponde a la unidad seleccionada en Klini.' : 'Consulta el directorio. Para vincular, selecciona una unidad de Klini sin vínculo.' }}</p></div>
      </header>
      @if($setupRequired)
        <p class="hospital-links-note" role="alert">Para vincular hospitales, aplica las migraciones de integración y configura la credencial administrativa de MezclasPro.</p>
      @elseif($connectionError)
        <p class="hospital-links-note" role="alert">No se pudo consultar MezclasPro. Revisa la conexión y la credencial administrativa de NPT.</p>
      @else
        <div class="superadmin-native-catalog-scroll">
          <table class="superadmin-native-catalog-table" data-drsam-table-filter-skip>
            <thead><tr><th scope="col">Hospital</th><th scope="col">Municipio</th><th scope="col">Institución</th><th scope="col">NPT</th></tr></thead>
            <tbody>
            @forelse($directoryItems as $hospital)
              <tr>
                <td><strong>{{ $hospital['name'] }}</strong><small class="hospital-links-reference">#{{ $hospital['id'] }}{{ $hospital['clues'] ? ' · CLUES: '.$hospital['clues'] : '' }}</small></td>
                <td>{{ $hospital['municipality'] ?: '—' }}</td>
                <td>{{ $hospital['institutions'] ? implode(', ', $hospital['institutions']) : '—' }}</td>
                <td><span @class(['superadmin-native-status-pill', 'is-active' => $hospital['npt_available']])>{{ $hospital['npt_available'] ? 'Disponible' : 'No disponible' }}</span></td>
              </tr>
            @empty
              <tr><td colspan="4">No hay hospitales activos para esta búsqueda.</td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
        @if($page > 1 || ! empty($directory['more']))
          <nav class="superadmin-native-heading-actions hospital-links-pagination" aria-label="Páginas del directorio de MezclasPro">
            @if($page > 1)<a href="{{ route('superadmin.cbta-npt-links.index', $pageFilters + ['page' => $page - 1]) }}">Anterior</a>@endif
            <span>Página {{ $page }}</span>
            @if(! empty($directory['more']) && $page < 1000)<a href="{{ route('superadmin.cbta-npt-links.index', $pageFilters + ['page' => $page + 1]) }}">Siguiente</a>@endif
          </nav>
        @endif
      @endif
    </section>

    @if($unit)
      <section class="superadmin-native-catalog-card">
        <header class="superadmin-native-section-heading">
          <div><h2>Historial de vínculos</h2><p>{{ $unit->name }}</p></div>
        </header>
        <div class="superadmin-native-catalog-scroll">
          <table class="superadmin-native-catalog-table" data-drsam-table-filter-skip>
            <thead><tr><th scope="col">Destino</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
            <tbody>
            @forelse($invitations as $invitation)
              <tr>
                <td>{{ $invitation->remote_hospital_id ? 'Hospital #'.$invitation->remote_hospital_id : $invitation->external_code }}</td>
                <td><span @class(['superadmin-native-status-pill', 'is-active' => $invitation->status === 'accepted'])>{{ $labels[$invitation->status] ?? $invitation->status }}</span></td>
                <td class="superadmin-native-row-actions">
                  @if(in_array($invitation->status, ['sending', 'pending'], true))
                    <form method="post" action="{{ route('superadmin.cbta-npt-links.refresh', $invitation) }}">
                      @csrf
                      <button type="submit">{{ $invitation->status === 'sending' ? 'Reintentar confirmación' : 'Actualizar estado' }}</button>
                    </form>
                  @else
                    —
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="3">No hay vínculos registrados desde esta pantalla.</td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
      </section>
    @endif
  </main>
</div>
@endsection
