@extends('oncology.layout')
@section('content')
<div id="app"></div>
@endsection

@push('scripts')
<dialog id="booking" aria-labelledby="book-title"><div class="dialog-head"><div><h2 id="book-title">Agendar infusión</h2><p>Reserva una fecha, un horario y un sillón.</p></div><button class="icon-button" id="close-book" aria-label="Cerrar formulario"></button></div><form id="book-form" class="dialog-body"></form></dialog>


<dialog id="infusion-dialog" aria-labelledby="infusion-title" aria-describedby="infusion-context">
  <div class="dialog-head"><div>
    <button type="button" id="infusion-back" hidden>‹ Volver al expediente</button>
    <h2 id="infusion-title" tabindex="-1"></h2><p id="infusion-context"></p>
  </div><button type="button" class="icon-button" id="infusion-close" aria-label="Cerrar detalle"></button></div>
  <div id="infusion-content"></div>
</dialog>
<dialog id="oncology-message" aria-labelledby="oncology-message-title" aria-describedby="oncology-message-text">
  <div class="dialog-head">
    <h2 id="oncology-message-title">Aviso</h2>
    <button type="button" class="icon-button" data-close-oncology-message aria-label="Cerrar aviso" autofocus>×</button>
  </div>
  <div class="dialog-body">
    <p id="oncology-message-text" aria-live="polite"></p>
    <div class="actions"><button type="button" class="primary" data-close-oncology-message>Cerrar</button></div>
  </div>
</dialog>
<script id="oncology-context" type="application/json">{!! json_encode($bootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/oncology-storage.js') }}?v={{ filemtime(public_path('js/oncology-storage.js')) }}" defer></script>
<script src="{{ asset('js/oncology-center.js') }}?v={{ filemtime(public_path('js/oncology-center.js')) }}" defer></script>
@endpush
