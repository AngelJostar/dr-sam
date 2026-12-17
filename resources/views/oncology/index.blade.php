<!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#102c43">
<title>Centro oncológico · Klini</title>
<link rel="icon" href="{{ asset('brand/klini/favicon.svg') }}">
<link rel="stylesheet" href="{{ asset('css/oncology-center.css') }}?v={{ filemtime(public_path('css/oncology-center.css')) }}">


</head>
<body>
<header class="top"><div class="top-in"><div class="identity"><img src="{{ asset('images/oncology-klini.png') }}" alt="Klini" width="74" height="33" style="object-fit:contain"><span class="product">Centro oncológico</span></div><span class="space"></span><nav class="switch" aria-label="Área de trabajo"><button data-view="central" aria-pressed="true">Operación central</button><button data-view="local" aria-pressed="false">Mi sucursal</button></nav><div class="oncology-session"><a href="{{ route('dashboard') }}">← Módulos Klini</a>@if($user->role === 'superadmin')<a href="{{ route('superadmin.oncology.access') }}">Administrar accesos</a>@endif<span>{{ $user->name }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Cerrar sesión</button></form></div></div></header>
<main id="app"></main><footer><div class="foot-in">Centro oncológico · Datos de demostración · Hora del centro de México</div></footer>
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
</body></html>
