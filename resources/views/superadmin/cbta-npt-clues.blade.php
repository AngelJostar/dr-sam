@extends('layouts.app', ['title' => 'Vincular hospitales por CLUES'])

@section('body_class', 'superadmin-native-body superadmin-catalog-body')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/superadmin-hospital-links.css') }}?v={{ filemtime(public_path('css/superadmin-hospital-links.css')) }}">
@endpush

@section('content')
@php
  $labels = [
    'ready' => ['Lista para vincular', true],
    'no_clues' => ['La unidad no tiene CLUES', false],
    'no_match' => ['Sin coincidencia en MezclasPro', false],
    'ambiguous' => ['Varios hospitales con esa CLUES', false],
    'duplicate' => ['CLUES repetida entre unidades de Klini', false],
    'no_npt' => ['Hospital sin NPT habilitado', false],
    'taken' => ['Hospital ya vinculado a otra unidad', false],
  ];
  $ready = collect($rows)->where('state', 'ready')->count();
  $review = count($rows) - $ready;
@endphp
<div class="superadmin-native-screen">
  @include('superadmin._topbar')
  @include('superadmin._sidebar', ['active' => 'cbta-npt-links'])

  <main class="superadmin-native-workspace hospital-links" aria-labelledby="hospital-clues-title">
    <h1 class="superadmin-native-page-title" id="hospital-clues-title">Vincular hospitales por CLUES</h1>

    @if($batch)
      <section class="superadmin-native-catalog-card" role="status" aria-labelledby="hospital-clues-result">
        <header class="superadmin-native-section-heading"><div><h2 id="hospital-clues-result">Resultado</h2>
          <p>{{ count($batch['linked']) }} vinculadas · {{ count($batch['pending']) }} en proceso · {{ count($batch['failed']) + count($batch['skipped']) }} sin vincular</p></div></header>
        @foreach($batch['linked'] as $item)
          <p class="hospital-links-note"><span class="superadmin-native-status-pill is-active">Vinculada</span> {{ $item['name'] }} → {{ $item['hospital'] }}</p>
        @endforeach
        @foreach($batch['pending'] as $item)
          <p class="hospital-links-note"><span class="superadmin-native-status-pill">En proceso</span> {{ $item['name'] }}. Revisa su estado en el historial de vínculos.</p>
        @endforeach
        @foreach(array_merge($batch['failed'], $batch['skipped']) as $item)
          <p class="hospital-links-note" role="alert"><span class="superadmin-native-status-pill">No vinculada</span> {{ $item['name'] ?? 'Unidad #'.$item['unit_id'] }}: {{ $item['message'] }}</p>
        @endforeach
      </section>
    @endif

    <section class="superadmin-native-catalog-card">
      <header class="superadmin-native-section-heading">
        <div>
          <h2>Coincidencias entre Klini y MezclasPro</h2>
          <p>Cada unidad de Klini se compara por su CLUES con los hospitales de MezclasPro. Solo se vinculan las coincidencias exactas con NPT habilitado.</p>
        </div>
        <nav class="superadmin-native-heading-actions"><a href="{{ route('superadmin.cbta-npt-links.index') }}">Vincular una por una</a></nav>
      </header>

      @if($setupRequired)
        <p class="hospital-links-note" role="alert">Para vincular hospitales, aplica las migraciones de integración y configura la credencial administrativa de MezclasPro.</p>
      @elseif($connectionError)
        <p class="hospital-links-note" role="alert">No se pudo consultar MezclasPro. Revisa la conexión y la credencial administrativa de NPT.</p>
      @elseif($rows === [])
        <p class="hospital-links-note">No hay unidades activas pendientes de vincular{{ $skipped ? ' ('.$skipped.' ya vinculadas o en proceso)' : '' }}.</p>
      @else
        <p class="hospital-links-hint">{{ $ready }} lista(s) para vincular · {{ $review }} requieren revisión{{ $skipped ? ' · '.$skipped.' ya vinculadas o en proceso' : '' }}.</p>
        <form method="post" action="{{ route('superadmin.cbta-npt-links.matches.confirm') }}">
          @csrf
          <div class="superadmin-native-catalog-scroll">
            <table class="superadmin-native-catalog-table" data-drsam-table-filter-skip>
              <thead><tr><th scope="col">Vincular</th><th scope="col">Unidad en Klini</th><th scope="col">CLUES</th><th scope="col">Hospital en MezclasPro</th><th scope="col">Estado</th></tr></thead>
              <tbody>
              @foreach($rows as $row)
                @php [$label, $isReady] = $labels[$row['state']] ?? [$row['state'], false]; @endphp
                <tr>
                  <td>
                    @if($isReady)
                      <input type="checkbox" name="units[]" value="{{ $row['unit_id'] }}" checked aria-label="Vincular {{ $row['unit_name'] }}">
                    @else
                      —
                    @endif
                  </td>
                  <td><strong>{{ $row['unit_name'] }}</strong>@if($row['institution'])<small class="hospital-links-reference">{{ $row['institution'] }}</small>@endif</td>
                  <td>{{ $row['clues'] !== '' ? $row['clues'] : '—' }}</td>
                  <td>
                    @if($row['hospital'])
                      {{ $row['hospital']['name'] }}<small class="hospital-links-reference">#{{ $row['hospital']['id'] }}{{ $row['hospital']['municipality'] ? ' · '.$row['hospital']['municipality'] : '' }}</small>
                    @elseif($row['candidates'] > 1)
                      {{ $row['candidates'] }} hospitales
                    @else
                      —
                    @endif
                  </td>
                  <td><span @class(['superadmin-native-status-pill', 'is-active' => $isReady])>{{ $label }}</span></td>
                </tr>
              @endforeach
              </tbody>
            </table>
          </div>
          @if($ready > 0)
            @error('units')<p class="hospital-links-note" role="alert">Selecciona al menos una unidad.</p>@enderror
            <label class="hospital-links-check"><input type="checkbox" name="confirm" value="1" required> <span>Confirmo que cada CLUES corresponde al mismo hospital en ambos sistemas.</span></label>
            <div class="hospital-links-activation-footer">
              <small>Vincular no envía pedidos ni autoriza la preparación de mezclas. Habilita NPT en las unidades seleccionadas.</small>
              <button type="submit">Vincular {{ $ready }} {{ $ready === 1 ? 'unidad' : 'unidades' }}</button>
            </div>
          @endif
        </form>
      @endif
    </section>
  </main>
</div>
@endsection
