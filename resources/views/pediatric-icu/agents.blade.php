@extends('pediatric-icu.layout')

@section('content')
@if($unit)
  @php
    $base = ['unit' => $unit->id, 'agent' => $agent];
    $descriptions = [
      'validations' => 'Autorizaciones de enfermería y farmacia de solicitudes del flujo anterior.',
      'quality' => 'Folios, componentes registrados y ajustes abiertos.',
      'purchases' => 'Fechas de entrega de las solicitudes abiertas.',
    ];
  @endphp
  <header class="hero">
    <div>
      <p class="kicker">Seguimiento operativo</p>
      <h1>Centro de agentes<i>.</i></h1>
      <p class="sub">{{ $unit->name }} · Revisión local por reglas. Las decisiones clínicas corresponden al equipo tratante.</p>
    </div>
    @if($canConfigure)
      <button class="ghost" type="button" data-icu-open="agent-rules">Configurar reglas</button>
    @endif
  </header>

  <nav class="cards" aria-label="Agentes del hospital">
    @foreach($catalog as $key => $item)
      <article class="sitecard">
        <div class="cardhead"><h3>{{ $item['name'] }}</h3></div>
        <p class="dim">{{ $descriptions[$key] }}</p>
        <div class="cardfoot">
          <span class="dim">{{ count($item['enabled']) }} de {{ count($options[$key]) }} reglas</span>
          <a class="{{ $agent === $key ? 'soft' : 'textbtn' }}" @if($agent === $key) aria-current="page" @endif
             href="{{ route('pediatric-icu.agents', ['unit' => $unit->id, 'agent' => $key]) }}">
            {{ $agent === $key ? 'Seleccionado' : 'Ver agente →' }}
          </a>
        </div>
      </article>
    @endforeach
  </nav>

  <section class="surface">
    <div class="sectionhead">
      <div>
        <h2>{{ $catalog[$agent]['name'] }}</h2>
        <p>Solicitudes por fecha de registro</p>
      </div>
      @if($canWrite)
        <form class="icu-filters" method="post" action="{{ route('pediatric-icu.agents.run') }}">
          @csrf
          <input type="hidden" name="unit" value="{{ $unit->id }}">
          <input type="hidden" name="agent" value="{{ $agent }}">
          <label class="icu-field">Desde
            <input type="date" name="from" required value="{{ old('from', $selected?->period_start?->toDateString() ?? today()->subDays(6)->toDateString()) }}">
          </label>
          <label class="icu-field">Hasta
            <input type="date" name="to" required value="{{ old('to', $selected?->period_end?->toDateString() ?? today()->toDateString()) }}">
          </label>
          <button class="primary" type="submit">Ejecutar revisión</button>
        </form>
      @endif
    </div>
    <div class="panel-foot">
      <details>
        <summary>Reglas activas para la próxima revisión</summary>
        <ul>
          @foreach($catalog[$agent]['enabled'] as $code)
            <li>{{ $options[$agent][$code] }}</li>
          @endforeach
        </ul>
      </details>
    </div>
  </section>

  <section class="surface">
    <div class="sectionhead">
      <div>
        <h2>Hallazgos</h2>
        @if($selected)
          <p>Revisión del {{ $selected->created_at->format('d/m/Y H:i') }} · Del {{ $selected->period_start->format('d/m/Y') }} al {{ $selected->period_end->format('d/m/Y') }}</p>
        @else
          <p>Aún no hay revisiones de este agente para el hospital seleccionado.</p>
        @endif
      </div>
      @if($selected)
        <span class="status s1">{{ $selected->findings_count }} de {{ $selected->orders_count }} solicitudes con hallazgos</span>
      @endif
    </div>
    @if($selected)
      <div class="tablewrap">
        <table>
          <thead><tr><th>Folio</th><th>Hallazgos al ejecutar la revisión</th><th>Solicitud</th></tr></thead>
          <tbody>
            @forelse($findings as $finding)
              @php($order = $orders->get($finding['order_id']))
              @if($order)
                <tr>
                  <td class="name">{{ $order->external_id ?: 'Sin folio' }}</td>
                  <td>@foreach($finding['issues'] as $code)<div>{{ $options[$agent][$code] }}</div>@endforeach</td>
                  <td data-drsam-table-filter-value="{{ $order->external_id ?: '#'.$order->id }}"><a class="textbtn" href="{{ route('pediatric-icu.show', ['unit' => $unit->id, 'order' => $order->id]) }}">Ver detalle →</a></td>
                </tr>
              @else
                <tr><td colspan="3">La solicitud ya no está disponible en este hospital.</td></tr>
              @endif
            @empty
              <tr><td colspan="3">{{ $selected->orders_count ? 'Sin hallazgos para las reglas aplicadas.' : 'No hubo solicitudes en el periodo seleccionado.' }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="panel-foot">
        <details>
          <summary>Reglas aplicadas en esta revisión</summary>
          <ul>@foreach($selected->checks as $code)<li>{{ $options[$agent][$code] }}</li>@endforeach</ul>
        </details>
      </div>
      @include('pediatric-icu.pager', ['pages' => $findings])
    @endif
  </section>

  @if($runs->isNotEmpty())
    <section class="surface">
      <div class="sectionhead"><h2>Últimas revisiones</h2></div>
      <div class="tablewrap">
        <table>
          <thead><tr><th>Fecha y hora</th><th>Responsable</th><th>Periodo</th><th>Revisadas</th><th>Con hallazgos</th><th>Resultado</th></tr></thead>
          <tbody>
            @foreach($runs as $run)
              <tr>
                <td>{{ $run->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $run->user?->name ?? 'Cuenta no disponible' }}</td>
                <td>{{ $run->period_start->format('d/m/Y') }} – {{ $run->period_end->format('d/m/Y') }}</td>
                <td>{{ $run->orders_count }}</td><td>{{ $run->findings_count }}</td>
                <td>
                  @if($run->is($selected))
                    <span class="status s1">En pantalla</span>
                  @else
                    <a class="textbtn" href="{{ route('pediatric-icu.agents', $base + ['run' => $run->id]) }}">Ver →</a>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif

  @if($canConfigure)
    <dialog id="agent-rules" class="icu-dialog" aria-labelledby="agent-rules-title">
      <header class="dialog-head">
        <div><h2 id="agent-rules-title">Configurar reglas</h2><p>{{ $unit->name }} · {{ $catalog[$agent]['name'] }}</p></div>
        <button class="icon-button" type="button" data-icu-close aria-label="Cerrar">×</button>
      </header>
      <form method="post" class="dialog-body" action="{{ route('pediatric-icu.agents.configure') }}">
        @csrf
        <input type="hidden" name="unit" value="{{ $unit->id }}">
        <input type="hidden" name="agent" value="{{ $agent }}">
        <input type="hidden" name="version" value="{{ $catalog[$agent]['version'] }}">
        <p>Selecciona las reglas que se aplicarán a las nuevas revisiones de este hospital.</p>
        @foreach($options[$agent] as $code => $label)
          <label class="toolbar">
            <input type="checkbox" name="checks[]" value="{{ $code }}" @checked(in_array($code, $catalog[$agent]['enabled'], true))>
            {{ $label }}
          </label>
        @endforeach
        <div class="actions">
          <button type="button" class="ghost" data-icu-close>Cancelar</button>
          <button class="primary" type="submit">Guardar reglas</button>
        </div>
      </form>
    </dialog>
  @endif
@endif
@endsection
