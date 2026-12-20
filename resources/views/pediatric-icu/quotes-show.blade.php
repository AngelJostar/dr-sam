@extends('pediatric-icu.layout')

@section('content')
  @php
    $params = ['unit' => $unit->id, 'quote' => $quote];
    $pending = $canWrite && $quote->status === 'pending';
    $commercial = $quote->payload['commercial_npt'] ?? null;
    // Una cotización ya generada en MezclasPro solo la autoriza Prodifem desde su listado; aquí se ve el estado.
    $authorizedInCbta = filled($commercial['quotation_folio'] ?? null);
    $fields = [
      'Servicio' => $clinical['clinical_service'] ?? null,
      'Registro' => $clinical['registration'] ?? null,
      'Piso' => $clinical['floor'] ?? null,
      'Cama' => $clinical['bed'] ?? null,
      'Peso (kg)' => $clinical['weight'] ?? null,
      'Volumen total (mL)' => $clinical['total_volume'] ?? null,
      'Vía' => ($clinical['route'] ?? null) === 'Periferica' ? 'Periférica' : ($clinical['route'] ?? null),
      'Tiempo de infusión (h)' => $clinical['infusion_hours'] ?? null,
      'Velocidad (mL/h)' => $clinical['infusion_rate'] ?? null,
      'Equipo de infusión' => ($clinical['infusion_set'] ?? null) === 'Si' ? 'Sí' : ($clinical['infusion_set'] ?? null),
      'Sobrellenado (mL)' => $clinical['overfill'] ?? null,
      'Entrega solicitada' => isset($clinical['delivery_at']) ? \Illuminate\Support\Carbon::parse($clinical['delivery_at'])->format('d/m/Y H:i') : null,
      'Médico' => $clinical['doctor_name'] ?? null,
      'Cédula profesional' => $clinical['professional_license'] ?? null,
      'Diagnóstico' => $clinical['diagnosis'] ?? null,
      'Observaciones' => $clinical['notes'] ?? null,
    ];
  @endphp
  @push('styles')
  <style>
    .quote-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(210px,100%), 1fr)); gap: 16px; padding: 0 21px 21px; margin: 0; }
    .quote-details dt { font-size: 12px; color: var(--muted); }
    .quote-details dd { margin: 5px 0 0; overflow-wrap: anywhere; font-weight: 600; }
    .quote-details .wide { grid-column: 1 / -1; }
    .quote-head { overflow-wrap: anywhere; }
    .quote-products td:first-child { white-space: normal; overflow-wrap: anywhere; }
    @media print {
      body > header, body > footer, nav, dialog, .quote-controls { display: none !important; }
      main { padding: 0; }
      .quote-head h1 { font-size: 24pt; }
      .surface, .tablewrap { overflow: visible; box-shadow: none; }
      .quote-products td { padding-block: 6px; }
      tr, .quote-details > div { break-inside: avoid; }
    }
  </style>
  @endpush
  <div class="toolbar quote-controls">
    <a class="textbtn" href="{{ route('pediatric-icu.quotes', ['unit' => $unit->id]) }}">← Cotizaciones</a>
  </div>
  <header class="hero quote-head">
    <div>
      <p class="kicker">{{ $unit->name }} · UCI pediátrica</p>
      <h1>Cotización<i>.</i></h1>
      <p class="sub">{{ $quote->folio }} · {{ $quote->created_at->format('d/m/Y H:i') }}</p>
    </div>
    <div class="cluster quote-controls">
      <button class="soft" type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
      @if ($canWrite && $quote->status === 'approved' && $quote->hasConvertibleCapture())
        <a class="primary" href="{{ route('pediatric-icu.create', $params) }}">Crear solicitud</a>
      @elseif ($commercial && $quote->status === 'approved')
        <p>Para convertir una cotización directamente, debe tener una sola mezcla con presentaciones identificadas y cantidades en mL.</p>
      @elseif ($quote->status === 'converted' && $quote->provider_request_id)
        <a class="primary" href="{{ route('pediatric-icu.show', ['unit' => $unit->id, 'order' => $quote->provider_request_id]) }}">Ver solicitud</a>
      @endif
    </div>
  </header>
  <section class="surface">
    <div class="sectionhead">
      <h2>Nutrición parenteral</h2>
      <span class="status">{{ $state }}</span>
    </div>
    <dl class="quote-details">
      <div><dt>Paciente</dt><dd>{{ $quote->patient?->full_name ?? 'Sin registro' }}</dd></div>
      <div><dt>Capturó</dt><dd>{{ $quote->author?->name ?? 'Sin registro' }}</dd></div>
      <div><dt>Importe total</dt><dd>{{ $quote->amountLabel() }}</dd></div>
      @if(isset($commercial['pricing_snapshot']['total']))
        <div><dt>Estimación al cotizar</dt><dd>${{ number_format($commercial['pricing_snapshot']['total'], 2) }} MXN</dd></div>
      @endif
      @if($quote->cbta_submission_id)
        <div><dt>MezclasPro</dt><dd>{{ $quote->cbta_quote_folio ? ($commercial['quotation_folio'] ?? null ? $commercial['quotation_folio'].' · ' : '').$quote->cbta_quote_folio.($quote->total_cents === null ? ' · En espera de importe' : ($commercial['quotation_folio'] ?? null ? ' · Cotización generada' : ' · Importe recibido')) : 'Envío sin confirmar' }}</dd></div>
      @endif
      @if ($quote->decided_at)
        <div>
          <dt>{{ $quote->status === 'rejected' ? 'Rechazó' : 'Autorizó' }}</dt>
          <dd>{{ $quote->reviewer?->name ?? ($quote->cbta_submission_id ? 'Prodifem, desde MezclasPro' : 'Sin registro') }} · {{ $quote->decided_at->format('d/m/Y H:i') }}</dd>
        </div>
      @endif
      @if ($quote->decision_note)
        <div class="wide"><dt>Motivo de la decisión</dt><dd>{{ $quote->decision_note }}</dd></div>
      @endif
    </dl>
    @if ($pending || $quote->attachment_path)
      <div class="panel-foot cluster quote-controls">
        <div class="cluster">
          @if ($quote->attachment_path)
            <a class="textbtn" href="{{ route('pediatric-icu.quotes.download', $params) }}">Descargar adjunto</a>
          @else
            <button type="button" class="mini" data-icu-open="quote-file">Adjuntar documento</button>
          @endif
          @if ($pending && $unit->nptLinkId() && $quote->total_cents === null)
            <form method="post" action="{{ route('pediatric-icu.quotes.cbta', $params) }}">
              @csrf
              <button class="soft" type="submit">{{ $quote->cbta_quote_folio ? 'Consultar importe de MezclasPro' : 'Enviar a MezclasPro' }}</button>
            </form>
          @endif
          @if ($pending && $central && ! $unit->nptLinkId() && ! $quote->cbta_submission_id)
            <button type="button" class="soft" data-icu-open="quote-amount">{{ $quote->total_cents === null ? 'Registrar importe' : 'Editar importe' }}</button>
          @endif
        </div>
        @if ($pending && $authorizedInCbta)
          <div class="cluster"><span>Pendiente de autorización en MezclasPro.</span></div>
        @elseif ($pending)
          <div class="cluster">
            <button type="button" class="ghost" data-icu-open="quote-reject">Rechazar</button>
            @if ($quote->total_cents !== null)
              <button type="button" class="primary" data-icu-open="quote-approve">Autorizar cotización</button>
            @elseif ($quote->cbta_submission_id)
              <span>Pendiente de importe en MezclasPro.</span>
            @elseif (! $central && ! $unit->nptLinkId())
              <span>Pendiente de importe por el superadministrador.</span>
            @endif
          </div>
        @endif
      </div>
    @endif
  </section>
  <section class="surface">
    <div class="sectionhead"><h2>Datos de la mezcla</h2></div>
    <dl class="quote-details">
      @foreach ($fields as $label => $value)
        @if (filled($value))
          <div @class(['wide' => in_array($label, ['Diagnóstico', 'Observaciones'], true)])>
            <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
          </div>
        @endif
      @endforeach
    </dl>
    @if($commercial && filled($commercial['observations'] ?? null))
      <dl class="quote-details"><div><dt>Observaciones</dt><dd>{{ $commercial['observations'] }}</dd></div></dl>
    @endif
    @foreach($commercial['mixtures'] ?? [($clinical['products'] ?? [])] as $products)
    <div class="tablewrap">
      <table class="quote-products">
        @if($commercial)<caption>Mezcla {{ $loop->iteration }}</caption>@endif
        <thead><tr><th>Componente</th><th>Cantidad</th><th>Unidad</th></tr></thead>
        <tbody>
          @foreach ($products as $product)
            <tr><td>{{ $product['name'] }}@if(filled($product['presentation'] ?? null)) · {{ $product['presentation'] }}@endif</td><td>{{ $product['quantity'] }}</td><td>{{ $product['unit'] === 'ml' ? 'mL' : $product['unit'] }}</td></tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @endforeach
  </section>

  @if ($pending)
    @if (! $quote->attachment_path)
      <dialog id="quote-file" class="icu-dialog" aria-labelledby="file-title">
        <div class="dialog-head">
          <h2 id="file-title">Adjuntar documento</h2>
          <button type="button" class="icon-button" data-icu-close aria-label="Cerrar">×</button>
        </div>
        <form method="post" action="{{ route('pediatric-icu.quotes.attach', $params) }}" enctype="multipart/form-data" class="dialog-body">
          @csrf
          <label class="icu-field">Un archivo PDF, JPG o PNG de hasta 5 MB
            <input name="attachment" type="file" accept="application/pdf,image/jpeg,image/png" required>
          </label>
          <div class="actions"><button class="primary" type="submit">Adjuntar documento</button></div>
        </form>
      </dialog>
    @endif
    @if ($central)
      <dialog id="quote-amount" class="icu-dialog" aria-labelledby="amount-title">
        <div class="dialog-head">
          <h2 id="amount-title">Importe de la cotización</h2>
          <button type="button" class="icon-button" data-icu-close aria-label="Cerrar">×</button>
        </div>
        <form method="post" action="{{ route('pediatric-icu.quotes.price', $params) }}" class="dialog-body">
          @csrf
          @method('PATCH')
          <label class="icu-field">Importe total en pesos (MXN)
            <input type="number" name="amount" min="0.01" step="0.01" max="999999999.99" required
                   value="{{ $quote->total_cents === null ? '' : number_format($quote->total_cents / 100, 2, '.', '') }}">
          </label>
          <div class="actions"><button class="primary" type="submit">Guardar importe</button></div>
        </form>
      </dialog>
    @endif
    @foreach (['reject' => 'Rechazar', 'approve' => 'Autorizar'] as $action => $label)
      @continue($authorizedInCbta)
      @continue($action === 'approve' && $quote->total_cents === null)
      <dialog id="quote-{{ $action }}" class="icu-dialog" aria-labelledby="{{ $action }}-title">
        <div class="dialog-head">
          <h2 id="{{ $action }}-title">{{ $label }} cotización</h2>
          <button type="button" class="icon-button" data-icu-close aria-label="Cerrar">×</button>
        </div>
        <form method="post" action="{{ route('pediatric-icu.quotes.decide', $params) }}" class="dialog-body">
          @csrf
          @method('PATCH')
          <input type="hidden" name="decision" value="{{ $action === 'approve' ? 'approved' : 'rejected' }}">
          <p>{{ $quote->patient?->full_name }} · {{ $quote->amountLabel() }}</p>
          @if ($action === 'approve')
            <input type="hidden" name="expected_cents" value="{{ $quote->total_cents }}">
            <p>Una vez autorizada, podrás crear la solicitud con los componentes y el importe aprobados.</p>
          @else
            <label class="icu-field">Motivo del rechazo<textarea name="note" rows="3" maxlength="500" required></textarea></label>
          @endif
          <div class="actions">
            <button class="ghost" type="button" data-icu-close>Cancelar</button>
            <button class="primary" type="submit">{{ $label }} cotización</button>
          </div>
        </form>
      </dialog>
    @endforeach
  @endif
@endsection
