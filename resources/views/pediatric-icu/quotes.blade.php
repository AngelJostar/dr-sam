@extends('pediatric-icu.layout')

@push('scripts')
    <script defer src="{{ asset('js/pediatric-icu-board-refresh.js') }}?v={{ filemtime(public_path('js/pediatric-icu-board-refresh.js')) }}"></script>
@endpush
@isset($quoteModal)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/pediatric-icu-quote.css') }}?v={{ filemtime(public_path('css/pediatric-icu-quote.css')) }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('js/pediatric-icu-quote.js') }}?v={{ filemtime(public_path('js/pediatric-icu-quote.js')) }}"></script>
    @endpush
@endisset

@section('content')
@if ($unit)
  <header class="hero">
    <div>
      <p class="kicker">Nutrición parenteral</p>
      <h1>Cotizaciones<i>.</i></h1>
      <p class="sub">{{ $unit->name }}</p>
    </div>
    @if ($canWrite)
      <a class="primary" href="{{ route('pediatric-icu.quotes.create', ['unit' => $unit->id]) }}"><span class="icu-plus">+</span> Nueva cotización</a>
    @endif
  </header>
  <form class="icu-filters" method="get" action="{{ route('pediatric-icu.quotes') }}">
    <input type="hidden" name="unit" value="{{ $unit->id }}">
    <label class="icu-field icu-search">Buscar cotización
      <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Folio o paciente">
    </label>
    <label class="icu-field">Estado
      <select name="status">
        <option value="">Todos los estados</option>
        @foreach ($states as $value => $label)
          <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
    <button class="soft" type="submit">Buscar</button>
    @if (filled($filters['q'] ?? null) || filled($filters['status'] ?? null))
      <a class="textbtn" href="{{ route('pediatric-icu.quotes', ['unit' => $unit->id]) }}">Limpiar</a>
    @endif
  </form>
  {{-- Se actualiza sola, como Preparación: el script consulta la ruta de estado y reemplaza filas y paginación. --}}
  <section class="surface" data-icu-live-board="{{ route('pediatric-icu.quotes.status', request()->query()) }}">
    <div class="sectionhead">
      <h2>Historial de cotizaciones</h2>
      <span class="dim" data-icu-live-total>{{ $quotes->total() }} {{ $quotes->total() === 1 ? 'cotización' : 'cotizaciones' }}</span>
    </div>
    <div class="tablewrap">
      <table>
        <thead>
          <tr><th>Folio</th><th>Paciente</th><th>Registro</th><th>Estado</th><th>Importe</th><th>Acción</th></tr>
        </thead>
        <tbody data-icu-live-rows>
          @include('pediatric-icu.quotes-rows')
        </tbody>
      </table>
    </div>
    <div data-icu-live-pager>@include('pediatric-icu.pager', ['pages' => $quotes])</div>
  </section>
  @isset($quoteModal)
    {{-- Mismo formulario de MezclasPro, en un modal sobre el listado. --}}
    <dialog class="icu-dialog icu-large npt-quote-dialog" id="npt-quote-dialog" data-icu-auto data-quotes-url="{{ route('pediatric-icu.quotes', ['unit' => $unit->id]) }}"
            aria-labelledby="npt-quote-title">
      <div class="dialog-head">
        <div><h2 id="npt-quote-title">Nueva cotización</h2><p>Receta o solicitud de mezcla · {{ $unit->name }}</p></div>
        <button class="icon-button" type="button" data-icu-close aria-label="Cerrar">×</button>
      </div>
      <div class="dialog-body">
        @include('pediatric-icu.partials.quote-form', $quoteModal)
      </div>
    </dialog>
    <script>
      // Al cerrar el modal el listado queda en su propia dirección, sin recargar.
      document.getElementById('npt-quote-dialog')?.addEventListener('close', event => {
        history.replaceState(null, '', event.target.dataset.quotesUrl);
      });
    </script>
  @endisset
@endif
@endsection
