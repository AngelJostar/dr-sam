@extends('pediatric-icu.layout')
@use('App\Services\PediatricIcu\OrderBoard')
@use('App\Support\OncologyMixtureBoard')
@section('content')
@php
    $format = $order->payload['clinical_format'] ?? [];
    $base = ['order' => $order->id, 'unit' => $unit->id];
    $labels = ['approved' => 'Aprobada', 'pending' => 'Pendiente', 'rejected' => 'Rechazada', 'resolved' => 'Resuelta', 'open' => 'Pendiente'];
    $fields = [
        'registration' => 'Registro', 'birth_date' => 'Fecha de nacimiento', 'sex' => 'Sexo', 'weight' => 'Peso (kg)',
        'clinical_service' => 'Servicio', 'bed' => 'Cama o cuna', 'floor' => 'Piso', 'diagnosis' => 'Diagnóstico',
        'route' => 'Vía', 'infusion_set' => 'Equipo de infusión', 'infusion_hours' => 'Tiempo (h)', 'infusion_rate' => 'Velocidad (mL/h)',
        'total_volume' => 'Volumen total (mL)', 'overfill' => 'Sobrellenado (mL)', 'doctor_name' => 'Médico', 'professional_license' => 'Cédula',
        'notes' => 'Observaciones',
    ];
    $hold = $order->payload['adjustment_hold'] ?? false;
@endphp
<div class="hero">
    <div><p class="kicker">NPT pediátrica · {{ $order->external_id }}</p>
        <h1>Detalle de solicitud<i>.</i></h1>
        <p class="sub">{{ $unit->name }} · {{ $order->patient?->full_name }} · {{ $hold ? 'En ajuste' : OncologyMixtureBoard::statusLabel($order) }}</p>
    </div>
    <div class="cluster no-print">
        <a href="{{ route('pediatric-icu.dashboard', ['unit' => $unit->id] + request()->only(OrderBoard::FILTER_KEYS)) }}" class="ghost">Volver a solicitudes</a>
        <button class="primary" data-icu-print>Imprimir / PDF</button>
    </div>
</div>
<div class="icu-detail">
    <div>
        <section class="box">
            <div class="icu-pad">
                <h2>Nutrición parenteral</h2>
                <dl class="icu-facts">
                    <div><dt>Solicitada</dt><dd>{{ $order->requested_at?->format('d/m/Y H:i') }}</dd></div>
                    <div><dt>Entrega programada</dt><dd>{{ $order->required_at?->format('d/m/Y H:i') }}</dd></div>
                    @foreach($fields as $field => $name)
                        @if(filled($format[$field] ?? null))<div><dt>{{ $name }}</dt><dd>{{ $format[$field] }}</dd></div>@endif
                    @endforeach
                    @if($quoteId = data_get($order->payload, 'quotation.id'))
                        <div><dt>Cotización</dt><dd><a href="{{ route('pediatric-icu.quotes.show', ['quote' => $quoteId, 'unit' => $unit->id]) }}">{{ data_get($order->payload, 'quotation.folio') }}</a></dd></div>
                    @endif
                </dl>
            </div>
            <div class="tablewrap"><table>
                <thead><tr><th>Componente</th><th>Cantidad</th><th>Unidad</th></tr></thead>
                <tbody>@foreach($format['products'] ?? [] as $product)
                    <tr><td>{{ $product['name'] }}</td><td>{{ $product['quantity'] }}</td><td>{{ $product['unit'] === 'ml' ? 'mL' : $product['unit'] }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </section>
        <section class="box icu-pad">
            <h2>Autorizaciones e historial</h2>
            <dl class="icu-facts">
                @foreach(['nursing' => 'Enfermería', 'pharmacy' => 'Farmacia'] as $area => $title)
                    <div><dt>{{ $title }}</dt><dd>{{ $labels[data_get($order->payload, 'authorizations.'.$area)] ?? 'Pendiente' }}</dd></div>
                @endforeach
                <div><dt>Central de mezclas</dt><dd>{{ $order->mixtureIntegration?->cbta_request_id ?? ($order->mixtureIntegration ? 'Pendiente de envío' : 'Registro local') }}</dd></div>
            </dl>
            @foreach($order->statusEvents as $event)
                <div class="icu-entry">
                    <small>{{ $event->occurred_at?->format('d/m/Y H:i') }} · {{ $event->actor }}</small>
                    <p>{{ ['adjusted'=>'Ajuste confirmado por la central', 'requested'=>'Solicitud registrada', 'authorization_approved'=>'Autorización registrada', 'authorization_rejected'=>'Autorización rechazada', 'cancelled'=>'Cancelada', 'delivered'=>'Entregada', 'preparing'=>'En preparación', 'in_route'=>'En ruta'][$event->status] ?? $event->status }} {{ $event->notes }}</p>
                </div>
            @endforeach
            @if($canWrite && OrderBoard::cancellable($order))
                <button class="ghost icu-danger" data-icu-open="cancel-order">Cancelar solicitud</button>
                <dialog class="icu-dialog" id="cancel-order" aria-label="Cancelar solicitud">
                    <div class="dialog-head"><h2>Cancelar solicitud</h2><button class="icon-button" data-icu-close aria-label="Cerrar">×</button></div>
                    <form class="dialog-body" action="{{ route('pediatric-icu.cancel', $base) }}" method="post">@csrf
                        <label class="icu-field">Motivo de la cancelación<textarea name="reason" required maxlength="500"></textarea></label>
                        <div class="actions"><button type="button" class="ghost" data-icu-close>Volver</button><button class="primary">Confirmar cancelación</button></div>
                    </form>
                </dialog>
            @endif
        </section>
    </div>
    <div class="no-print">
        @foreach(['message' => 'Mensajes', 'adjustment' => 'Ajustes'] as $type => $heading)
            <section class="box icu-pad" id="{{ strtolower($heading) }}">
                <h2>{{ $heading }}</h2>
                @forelse($order->interactions->where('type', $type)->sortBy('id') as $entry)
                    <div class="icu-entry">
                        <small>{{ $entry->author?->name }} · {{ $entry->created_at->format('d/m/Y H:i') }}</small>
                        <p>{{ $entry->body }}</p>
                        @if($type === 'adjustment')
                            @php($version = $order->payload['adjustments'][$entry->id] ?? null)
                            @if($version && $version['changed'])
                                <div class="tablewrap">
                                    <table>
                                        <thead><tr><th>Componente</th><th>Anterior</th><th>Propuesta</th></tr></thead>
                                        <tbody>
                                            @foreach($version['before']['products'] as $i => $line)
                                                <tr><td>{{ $line['name'] }} ({{ $line['unit'] }})</td>
                                                    <td>{{ $line['quantity'] }}</td><td>{{ $version['after']['products'][$i]['quantity'] }}</td></tr>
                                            @endforeach
                                            <tr><td>Volumen total (mL)</td><td>{{ $version['before']['total_volume'] }}</td><td>{{ $version['after']['total_volume'] }}</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                                @if(!empty($version['applied_at']))
                                    <p>Ajuste aplicado. Se conserva la versión anterior.</p>
                                @elseif($entry->status === 'approved' && $hold && $entry->id === ($order->payload['current_adjustment'] ?? null) && OrderBoard::cancellable($order))
                                    <p>Aceptado por el hospital. Pendiente de confirmación de la central.</p>
                                    @if(auth()->user()->role === 'superadmin' && $entry->resolved_by !== auth()->id() && $canWrite)
                                        <form method="post" action="{{ route('pediatric-icu.apply', $base + ['interaction' => $entry->id]) }}">@csrf
                                            <button class="primary">Confirmar y aplicar esta versión</button>
                                        </form>
                                    @endif
                                @endif
                            @endif
                            <span class="icu-chip">{{ $labels[$entry->status] ?? $entry->status }}</span>
                            @if($entry->resolved_at)
                                <p>{{ $entry->resolution }}</p>
                                <small>{{ $entry->resolver?->name }} · {{ $entry->resolved_at->format('d/m/Y H:i') }}</small>
                            @elseif($version && $canWrite && $entry->user_id !== auth()->id() && !in_array($order->status, OncologyMixtureBoard::CLOSED))
                                <form method="post" action="{{ route('pediatric-icu.resolve', $base + ['interaction' => $entry->id]) }}">@csrf
                                    <p>Compara la propuesta con la indicación médica. La central deberá confirmar los cambios de cantidad antes de aplicarlos.</p>
                                    <label class="icu-field">Justificación<textarea required maxlength="1500" name="resolution"></textarea></label>
                                    <div class="actions"><button class="ghost" name="decision" value="rejected">Rechazar</button><button class="primary" name="decision" value="approved">Aceptar</button></div>
                                </form>
                            @endif
                        @endif
                    </div>
                @empty
                    <p class="subtle">{{ $type === 'message' ? 'Aún no hay mensajes.' : 'Sin propuestas de ajuste.' }}</p>
                @endforelse
                @if($canWrite && ($type === 'message' || (auth()->user()->role === 'superadmin' && OrderBoard::cancellable($order) && !$order->interactions->contains('status', 'open'))))
                    <form method="post" action="{{ route('pediatric-icu.message', $base) }}">@csrf
                        <input type="hidden" name="type" value="{{ $type }}">
                        <label class="icu-field">{{ $type === 'message' ? 'Mensaje al equipo de Klini' : 'Propuesta para revisión del hospital' }}
                            <textarea name="body" required maxlength="3000" rows="3"></textarea>
                        </label>
                        @if($type === 'adjustment' && empty($order->payload['quotation']))
                            <details>
                                <summary>Proponer cantidades revisadas</summary>
                                <p>Transcribe los cambios indicados. La versión original se mantiene hasta que el hospital acepte y la central confirme.</p>
                                @foreach($format['products'] ?? [] as $line)
                                    <label class="icu-field">{{ $line['name'] }} ({{ $line['unit'] }})
                                        <input type="number" required min="0.0001" step="0.0001" name="quantities[{{ $loop->index }}]" value="{{ $line['quantity'] }}">
                                    </label>
                                @endforeach
                                <label class="icu-field">Volumen total (mL)
                                    <input type="number" required min="0.0001" step="0.0001" name="total_volume" value="{{ $format['total_volume'] ?? '' }}">
                                </label>
                            </details>
                        @endif
                        <div class="actions"><button class="soft">{{ $type === 'message' ? 'Enviar mensaje' : 'Proponer ajuste' }}</button></div>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</div>
@endsection
