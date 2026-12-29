@extends('pediatric-icu.board')
@use('App\Services\PediatricIcu\PediatricToolsReport', 'Report')

@if($unit)
    @php
        $base = ['unit' => $unit->id];
        $canSubmit = $tab === 'reports' && $central && $canWrite && $rows->getCollection()->contains(fn ($order) => Report::eligible($order));
        $period = ['reports' => 'captura', 'adjustments' => 'registro del ajuste', 'statements' => 'envío', 'invoices' => 'emisión', 'payments' => 'pago'][$tab];
        $title = 'Herramientas';
        $subtitle = 'Nutrición parenteral · '.$unit->name;
        $tabLabel = 'Herramientas del hospital';
        $tabs = Report::TABS;
        $activeTab = $tab;
        $tabParam = 'tab';
        $stats = [
            ['label' => 'Solicitudes', 'icon' => 'reportes', 'value' => $counts['reports'], 'url' => route('pediatric-icu.tools', $base + ['tab' => 'reports'])],
            ['label' => 'Conciliaciones', 'icon' => 'check', 'value' => $counts['statements'], 'url' => route('pediatric-icu.tools', $base + ['tab' => 'statements'])],
            ['label' => 'Facturas', 'icon' => 'admin-document', 'value' => $counts['invoices'], 'url' => route('pediatric-icu.tools', $base + ['tab' => 'invoices'])],
        ];
        $panelTitle = $tabs[$tab];
        $columns = [...($canSubmit ? ['Incluir'] : []), ...Report::COLUMNS[$tab], 'Detalle'];
        $emptyIcon = 'reportes';
        $emptyMessage = 'No hay registros para esta selección.';
    @endphp

    @section('board-actions')
        <a class="primary" href="{{ route('pediatric-icu.tools', $base + compact('tab') + $filters + ['export' => 1]) }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>Descargar CSV
        </a>
    @endsection

    @section('board-filters')
        <form class="icu-filters icu-report-filters" method="get" action="{{ route('pediatric-icu.tools') }}">
            <input type="hidden" name="unit" value="{{ $unit->id }}">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="icu-field">Fecha de {{ $period }} desde<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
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
            <a class="ghost" href="{{ route('pediatric-icu.tools', $base + compact('tab')) }}">Limpiar</a>
        </form>
    @endsection

    @section('board-export')
        @if($canSubmit)
            <button type="button" class="ghost" data-icu-open="statement-submit">Nueva conciliación</button>
        @endif
    @endsection

    @section('board-rows')
        @foreach($rows as $row)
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
                        <a class="icu-order-view" href="{{ route('pediatric-icu.show', $base + ['order' => $row->provider_request_id ?? $row->id]) }}">Ver solicitud</a>
                    @else
                        <button type="button" class="icu-order-view" data-icu-open="detail-{{ $row->id }}">Ver</button>
                    @endif
                </td>
            </tr>
        @endforeach
    @endsection

    @section('board-footer')
        @if($tab === 'reports' && $central)
            <p class="subtle">Se pueden conciliar las entregas con cotización autorizada. Los importes se muestran en pesos mexicanos.</p>
        @endif
    @endsection

    @section('after-board')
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
    @endsection
@endif
