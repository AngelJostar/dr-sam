@use('App\Models\PediatricStatement')
@use('App\Models\PediatricPaymentReport')
@use('App\Services\PediatricIcu\PediatricToolsReport', 'Report')
@php
    $payment = $tab === 'payments';
    $params = $base + ($payment ? ['statement' => $row->statement_id, 'payment' => $row->id] : ['statement' => $row->id]);
@endphp
<dialog class="icu-dialog" id="detail-{{ $row->id }}" aria-labelledby="detail-title-{{ $row->id }}">
    <div class="dialog-head">
        <div>
            <h2 id="detail-title-{{ $row->id }}">{{ $payment ? 'Pago · '.$row->reference : 'Conciliación C-'.$row->id }}</h2>
            <p>{{ $unit->name }}</p>
        </div>
        <button type="button" class="icon-button" data-icu-close aria-label="Cerrar">×</button>
    </div>
    <div class="dialog-body">
        @if($payment)
            <p><strong>Factura {{ $row->statement->invoice_number }}</strong> · {{ Report::money($row->amount_cents) }} MXN · {{ $row->payment_date->format('d/m/Y') }}</p>
            <p>{{ PediatricPaymentReport::LABELS[$row->status] }} {{ $row->review_note }}</p>
            @if($row->receipt_path)
                <a class="textbtn" href="{{ route('pediatric-icu.tools.document', $params) }}">Descargar comprobante PDF</a>
            @endif
            @if($central && $canWrite && $row->status === 'pending')
                <form method="post" action="{{ route('pediatric-icu.tools.validate', $params) }}">
                    @csrf
                    <p>Comprueba el movimiento antes de validarlo. La validación descuenta el importe del saldo de la factura.</p>
                    <label class="icu-field">Nota o motivo de rechazo<input name="review_note" maxlength="500"></label>
                    <div class="actions">
                        <button class="ghost" name="status" value="rejected">Rechazar</button>
                        <button class="primary" name="status" value="approved">Validar reporte</button>
                    </div>
                </form>
            @endif
        @else
            <div class="sectionhead">
                <strong>{{ Report::money($row->total_cents) }} MXN</strong>
                <span class="status">{{ PediatricStatement::LABELS[$row->status] }}</span>
            </div>
            <div class="tablewrap">
                <table>
                    <thead><tr><th>Solicitud</th><th>Cotización</th><th>Importe MXN</th></tr></thead>
                    <tbody>
                    @foreach($row->orders as $order)
                        <tr>
                            <td><a class="textbtn" href="{{ route('pediatric-icu.show', $base + ['order' => $order->id]) }}">{{ $order->external_id ?: '#'.$order->id }}</a></td>
                            <td>{{ $order->pivot->quote_folio }}</td>
                            <td>{{ Report::money($order->pivot->amount_cents) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <h3>Historial</h3>
            @foreach($row->history as $event)
                <p>{{ $event['at'] }} · {{ PediatricStatement::LABELS[$event['status']] }} · {{ Report::money($event['total_cents']) }} MXN · Usuario #{{ $event['user_id'] }}
                    @if($event['note'])<br>{{ $event['note'] }}@endif
                    @foreach($event['removed'] as $item)<br>Retirada {{ $item['folio'] }} · {{ Report::money($item['cents']) }} MXN @endforeach
                </p>
            @endforeach
            @if($canWrite && ($row->status === 'review' || ($central && $row->status === 'changes')))
                <form method="post" action="{{ route('pediatric-icu.tools.review', $params) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ count($row->history) }}">
                    @if($row->status === 'changes')
                        <fieldset>
                            <legend>Retirar solicitudes de esta conciliación</legend>
                            <p>Las solicitudes que marques volverán al reporte. Si las retiras todas, se cerrará la conciliación sin facturar.</p>
                            @foreach($row->orders as $order)
                                <label class="check">
                                    <input type="checkbox" name="exclude[]" value="{{ $order->id }}">
                                    {{ $order->external_id }} · {{ Report::money($order->pivot->amount_cents) }} MXN
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    <label class="icu-field">{{ $row->status === 'changes' ? 'Respuesta a las observaciones' : 'Observaciones o cambios solicitados' }}
                        <input name="note" maxlength="500" @required($row->status === 'changes')>
                    </label>
                    <div class="actions">
                        @if($row->status === 'changes')
                            <button class="primary" name="action" value="review">Confirmar respuesta</button>
                        @else
                            <button class="ghost" name="action" value="changes">Solicitar cambios</button>
                            <button class="primary" name="action" value="accepted">Aceptar conciliación</button>
                        @endif
                    </div>
                </form>
            @elseif($central && $canWrite && $row->status === 'accepted')
                <h3>Registrar factura emitida</h3>
                <form method="post" action="{{ route('pediatric-icu.tools.invoice', $params) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="icu-form-grid">
                        <label class="icu-field">Folio de factura<input name="invoice_number" maxlength="80" required></label>
                        <label class="icu-field">Fecha de emisión<input type="date" name="invoice_date" max="{{ today()->toDateString() }}" required></label>
                        <label class="icu-field">Fecha de vencimiento<input type="date" name="due_date" required></label>
                        <label class="icu-field">Factura PDF, hasta 5 MB<input type="file" name="document" accept="application/pdf"></label>
                    </div>
                    <div class="actions"><button class="primary">Registrar factura</button></div>
                </form>
            @elseif($row->status === 'invoiced')
                <h3>Factura {{ $row->invoice_number }}</h3>
                <p>{{ $row->paymentStatus() }} · Saldo {{ Report::money($row->balance()) }} MXN · Vence el {{ $row->due_date->format('d/m/Y') }}</p>
                @if($row->invoice_path)
                    <a class="textbtn" href="{{ route('pediatric-icu.tools.document', $params) }}">Descargar factura PDF</a>
                @endif
                @foreach($row->payments as $entry)
                    <p>{{ $entry->payment_date->format('d/m/Y') }} · {{ $entry->reference }} · {{ Report::money($entry->amount_cents) }} MXN · {{ PediatricPaymentReport::LABELS[$entry->status] }}</p>
                @endforeach
                @if($canWrite && $row->balance(true) > 0)
                    <h3>Reportar pago</h3>
                    <p>Registra un pago ya efectuado para validación. El reporte no mueve dinero.</p>
                    <form method="post" action="{{ route('pediatric-icu.tools.report', $params) }}" enctype="multipart/form-data">
                        @csrf
                        <div class="icu-form-grid">
                            <label class="icu-field">Referencia<input name="reference" maxlength="100" required></label>
                            <label class="icu-field">Fecha del pago<input type="date" name="payment_date" max="{{ today()->toDateString() }}" required></label>
                            <label class="icu-field">Importe MXN<input type="number" name="amount" min="0.01" step="0.01" max="{{ Report::money($row->balance(true)) }}" required></label>
                            <label class="icu-field">Comprobante PDF, hasta 5 MB<input type="file" name="document" accept="application/pdf"></label>
                        </div>
                        <div class="actions"><button class="primary">Reportar pago</button></div>
                    </form>
                @endif
            @endif
        @endif
    </div>
</dialog>
