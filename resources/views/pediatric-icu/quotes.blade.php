@extends('pediatric-icu.layout')

@section('content')
@if ($unit)
  <header class="hero">
    <div>
      <p class="kicker">Nutrición parenteral</p>
      <h1>Cotizaciones<i>.</i></h1>
      <p class="sub">{{ $unit->name }}</p>
    </div>
    @if ($canWrite)
      <a class="primary" href="{{ route('pediatric-icu.create', ['unit' => $unit->id, 'mode' => 'quote']) }}"><span class="icu-plus">+</span> Nueva cotización</a>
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
  <section class="surface">
    <div class="sectionhead">
      <h2>Historial de cotizaciones</h2>
      <span class="dim">{{ $quotes->total() }} {{ $quotes->total() === 1 ? 'cotización' : 'cotizaciones' }}</span>
    </div>
    <div class="tablewrap">
      <table>
        <thead>
          <tr><th>Folio</th><th>Paciente</th><th>Registro</th><th>Estado</th><th>Importe</th><th>Acción</th></tr>
        </thead>
        <tbody>
          @forelse ($quotes as $quote)
            <tr>
              <td>{{ $quote->folio }}</td>
              <td class="name">{{ $quote->patient?->full_name ?? 'Sin registro' }}</td>
              <td>{{ $quote->created_at->format('d/m/Y H:i') }}</td>
              <td><span @class(['status', 's1' => $quote->status === 'pending', 's2' => $quote->status === 'rejected'])>{{ $states[$quote->status] }}</span></td>
              <td class="range">{{ $quote->amountLabel() }}</td>
              <td data-drsam-table-filter-value="{{ $quote->folio }}">
                <a class="textbtn" href="{{ route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $quote]) }}"
                   aria-label="Ver cotización {{ $quote->folio }}">Ver detalle →</a>
              </td>
            </tr>
          @empty
            <tr><td class="empty" colspan="6">{{ array_filter($filters) ? 'No hay cotizaciones con estos filtros.' : 'Todavía no hay cotizaciones en este hospital.' }}</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('pediatric-icu.pager', ['pages' => $quotes])
  </section>
@endif
@endsection
