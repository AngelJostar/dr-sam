@extends('pediatric-icu.layout')
@use('App\Services\PediatricIcu\PediatricToolsReport', 'Report')
@section('content')
@if($unit)
@php
    $base = ['unit' => $unit->id];
    $canSubmit = $tab === 'reports' && $central && $canWrite && $rows->getCollection()->contains(fn ($order) => Report::eligible($order));
    $period = ['reports' => 'captura', 'adjustments' => 'registro del ajuste', 'statements' => 'envío', 'invoices' => 'emisión', 'payments' => 'pago'][$tab];
@endphp
<section class="hero">
    <div>
        <p class="kicker">Administración hospitalaria</p>
        <h1>Herramientas<i>.</i></h1>
        <p class="sub">{{ $unit->name }} · Nutrición parenteral pediátrica</p>
    </div>
    <a class="primary" href="{{ route('pediatric-icu.tools', $base + compact('tab') + $filters + ['export' => 1]) }}">Descargar CSV</a>
</section>
<nav class="toolbar" aria-label="Herramientas del hospital">
    @foreach(Report::TABS as $key => $name)
        <a class="{{ $tab === $key ? 'soft' : 'mini' }}" href="{{ route('pediatric-icu.tools', $base + ['tab' => $key]) }}"
           @if($tab === $key) aria-current="page" @endif>{{ $name }}</a>
    @endforeach
</nav>
<section class="surface">
    <div class="sectionhead">
        <div>
            <h2>{{ Report::TABS[$tab] }} <small>{{ $rows->total() }}</small></h2>
            <p class="small">Por fecha de {{ $period }}</p>
        </div>
        <form class="icu-filters" method="get" action="{{ route('pediatric-icu.tools') }}">
            <input type="hidden" name="unit" value="{{ $unit->id }}">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="icu-field">Desde<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label class="icu-field">Hasta<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            @if($states)
                <label class="icu-field">Estado
                    <select name="state">
                        <option value="">Todos los estados</option>
                        @foreach($states as $key => $name)
                            <option value="{{ $key }}" @selected(($filters['state'] ?? '') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <button class="soft">Filtrar</button>
            <a class="textbtn" href="{{ route('pediatric-icu.tools', $base + compact('tab')) }}">Limpiar</a>
        </form>
    </div>
    @if($tab === 'reports' && $central)
        <div class="panel-foot">
            <span>Se pueden conciliar las entregas con cotización autorizada. Los importes se muestran en pesos mexicanos.</span>
            @if($canSubmit)
                <button type="button" class="mini" data-icu-open="statement-submit">Nueva conciliación</button>
            @endif
        </div>
    @endif
    <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    @if($canSubmit)<th>Incluir</th>@endif
                    @foreach(Report::COLUMNS[$tab] as $column)<th scope="col">{{ $column }}</th>@endforeach
                    <th scope="col">Detalle</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    @php($cells = Report::cells($tab, $row))
                    <tr>
                        @if($canSubmit)
                            <td>
                                @if(Report::eligible($row))
                                    <input type="checkbox" name="orders[{{ $row->id }}]" value="{{ Report::quoteAmount($row) }}" form="new-statement"
                                           aria-label="Conciliar {{ $row->external_id }}" data-order-label="{{ $row->external_id }}">
                                @endif
                            </td>
                        @endif
                        @foreach($cells as $cell)
                            <td @if($tab === 'adjustments') style="min-width:8rem;max-width:20rem;white-space:normal;overflow-wrap:anywhere" @endif>
                                {{ $cell ?? '—' }}
                            </td>
                        @endforeach
                        <td data-drsam-table-filter-value="{{ $tab === 'payments' ? $row->reference : $cells[0] }}">
                            @if(in_array($tab, ['reports', 'adjustments']))
                                <a class="textbtn" href="{{ route('pediatric-icu.show', $base + ['order' => $row->provider_request_id ?? $row->id]) }}">Ver solicitud →</a>
                            @else
                                <button type="button" class="mini" data-icu-open="detail-{{ $row->id }}">Ver</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty" colspan="{{ count(Report::COLUMNS[$tab]) + ($canSubmit ? 2 : 1) }}">No hay registros para esta selección.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('pediatric-icu.pager', ['pages' => $rows])
</section>

@if($canSubmit)
    <dialog class="icu-dialog" id="statement-submit" aria-labelledby="statement-heading">
        <div class="dialog-head">
            <h2 id="statement-heading">Nueva conciliación</h2>
            <button type="button" class="icon-button" data-icu-close aria-label="Cerrar">×</button>
        </div>
        <form method="post" id="new-statement" class="dialog-body" action="{{ route('pediatric-icu.tools.submit', $base) }}">
            @csrf
            <strong>{{ $unit->name }}</strong>
            <ul id="selected-orders"></ul>
            <p id="statement-summary" aria-live="polite"></p>
            <label class="icu-field">Observaciones<input name="note" maxlength="500"></label>
            <div class="actions">
                <button type="button" class="ghost" data-icu-close>Volver al reporte</button>
                <button type="submit" class="primary" disabled>Enviar a revisión</button>
            </div>
        </form>
    </dialog>
    <script>
        document.querySelector('[data-icu-open="statement-submit"]').addEventListener('click', () => {
            const display = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
            const selected = [...document.querySelectorAll('[form="new-statement"]:checked:enabled')];
            document.getElementById('selected-orders').replaceChildren(...selected.map(input => {
                const item = document.createElement('li');
                item.textContent = input.dataset.orderLabel + ' · ' + display.format(Number(input.value) / 100);
                return item;
            }));
            const cents = selected.reduce((sum, input) => sum + Number(input.value), 0);
            document.getElementById('statement-summary').textContent = selected.length
                ? 'Total de la conciliación · ' + display.format(cents / 100) + ' MXN'
                : 'Selecciona en el reporte las solicitudes que deseas incluir.';
            document.querySelector('#new-statement [type="submit"]').disabled = !selected.length;
        });
    </script>
@endif
@if(in_array($tab, ['statements', 'invoices', 'payments']))
    @foreach($rows as $row)
        @include('pediatric-icu.tools-detail')
    @endforeach
@endif
@endif
@endsection
