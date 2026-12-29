@extends('pediatric-icu.board')

@if($unit)
    @php
        $base = ['unit' => $unit->id];
        $title = 'Centro de agentes';
        $subtitle = 'Revisión local de nutrición parenteral · '.$unit->name.'. Las decisiones clínicas corresponden al equipo tratante.';
        $stats = [
            ['label' => 'Reglas activas', 'icon' => 'permisos', 'value' => count($catalog[$agent]['enabled'])],
            ['label' => 'Solicitudes revisadas', 'icon' => 'admin-document', 'value' => $selected?->orders_count ?? 0],
            ['label' => 'Con hallazgos', 'icon' => 'alertas', 'value' => $selected?->findings_count ?? 0],
        ];
        $tabLabel = 'Agentes del hospital';
        $tabs = $catalog->map(fn ($item) => $item['name']);
        $activeTab = $agent;
        $tabParam = 'agent';
        $panelTitle = 'Hallazgos';
        $rows = $findings;
        $columns = ['Folio', 'Hallazgos al ejecutar la revisión', 'Solicitud'];
        $emptyIcon = 'mensajes';
        $emptyMessage = $selected
            ? ($selected->orders_count ? 'Sin hallazgos para las reglas aplicadas.' : 'No hubo solicitudes en el periodo seleccionado.')
            : 'Aún no hay revisiones de este agente para el hospital seleccionado.';
    @endphp

    @section('board-actions')
        @if($canConfigure)
            <button class="primary" type="button" data-icu-open="agent-rules">Configurar reglas</button>
        @endif
    @endsection

    @section('board-filters')
        @if($canWrite)
            <form class="icu-filters icu-review-filters" method="post" action="{{ route('pediatric-icu.agents.run') }}">
                @csrf
                <input type="hidden" name="unit" value="{{ $unit->id }}">
                <input type="hidden" name="agent" value="{{ $agent }}">
                <label class="icu-field">Registro desde
                    <input type="date" name="from" required value="{{ old('from', $selected?->period_start?->toDateString() ?? today()->subDays(6)->toDateString()) }}">
                </label>
                <label class="icu-field">Hasta
                    <input type="date" name="to" required value="{{ old('to', $selected?->period_end?->toDateString() ?? today()->toDateString()) }}">
                </label>
                <button class="soft" type="submit">Ejecutar revisión</button>
            </form>
        @endif
    @endsection

    @section('board-rows')
        @foreach($findings as $finding)
            @php($order = $orders->get($finding['order_id']))
            @if($order)
                <tr>
                    <td class="name">{{ $order->external_id ?: 'Sin folio' }}</td>
                    <td>@foreach($finding['issues'] as $code)<div>{{ $options[$agent][$code] }}</div>@endforeach</td>
                    <td data-drsam-table-filter-value="{{ $order->external_id ?: '#'.$order->id }}">
                        <a class="icu-order-view" href="{{ route('pediatric-icu.show', $base + ['order' => $order->id]) }}">Ver detalle</a>
                    </td>
                </tr>
            @else
                <tr><td colspan="3">La solicitud ya no está disponible en este hospital.</td></tr>
            @endif
        @endforeach
    @endsection

    @section('board-footer')
        @if($selected)
            <p class="subtle">Revisión del {{ $selected->created_at->format('d/m/Y H:i') }} · Del {{ $selected->period_start->format('d/m/Y') }} al {{ $selected->period_end->format('d/m/Y') }}</p>
        @endif
        <div class="icu-board-notes">
            <details>
                <summary>Reglas activas para la próxima revisión</summary>
                <ul>@foreach($catalog[$agent]['enabled'] as $code)<li>{{ $options[$agent][$code] }}</li>@endforeach</ul>
            </details>
            @if($selected)
                <details>
                    <summary>Reglas aplicadas en esta revisión</summary>
                    <ul>@foreach($selected->checks as $code)<li>{{ $options[$agent][$code] }}</li>@endforeach</ul>
                </details>
            @endif
        </div>
        <p class="subtle">Revisión local por reglas. Las decisiones clínicas corresponden al equipo tratante.</p>
    @endsection

    @section('after-board')
        @if($runs->isNotEmpty())
          <section class="box icu-pad">
            <div class="cluster"><h2>Últimas revisiones</h2></div>
            <div class="tablewrap icu-orders-wrap">
              <table class="icu-orders" aria-label="Últimas revisiones">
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
                          <a class="icu-order-view" href="{{ route('pediatric-icu.agents', $base + ['agent' => $agent, 'run' => $run->id]) }}">Ver</a>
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
    @endsection
@endif
