<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#102c43">
    <title>@yield('title', 'Centro oncológico · Klini')</title>
    <link rel="icon" href="{{ asset('brand/klini/favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/oncology-center.css') }}?v={{ filemtime(public_path('css/oncology-center.css')) }}">
    @stack('styles')
</head>
<body>
@php
    $managingAccess = request()->routeIs('superadmin.oncology.access');
    $dashboard = route('oncology.dashboard');
@endphp
<header class="top">
    <div class="top-in">
        <div class="identity">
            <img src="{{ asset('images/oncology-klini.png') }}" alt="Klini" width="74" height="33" style="object-fit:contain">
            <span class="product">Centro oncológico</span>
        </div>
        <span class="space"></span>
        <nav class="switch" aria-label="Área de trabajo">
            <a href="{{ $dashboard }}" data-view="central" aria-current="true">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20v-7h6v7 M14 20V8h6v12 M7 9V5h9"/></svg>
                Operación central
            </a>
            <a href="{{ $dashboard }}#sucursal" data-view="local" aria-current="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 21V4h11v17 M16 10h4v11 M3 21h18 M8 8h1 M12 8h1 M8 12h1 M12 12h1 M8 16h1 M12 16h1"/></svg>
                Mi sucursal
            </a>
        </nav>
        <div class="oncology-session">
            <a href="{{ route('dashboard') }}">← Módulos Klini</a>
            @if($user->role === 'superadmin')
                <a href="{{ route('superadmin.oncology.access') }}">Administrar accesos</a>
            @endif
            <span>{{ $user->name }}</span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Cerrar sesión</button></form>
        </div>
    </div>
</header>
<main>
    <nav class="central-menu" aria-label="Herramientas de operación central">
        @foreach ([
            'agenda' => ['Agenda', 'M4 7h16v13H4z M4 10h16 M8 4v5 M16 4v5'],
            'pacientes' => ['Pacientes', 'M15 8a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2'],
            'aseguradoras' => ['Aseguradoras', 'M12 3l8 3v5c0 5-3 8-8 10-5-2-8-5-8-10V6z M8.5 11.5l2.4 2.4 4.6-4.8'],
            'administracion' => ['Administración', 'M4 7h7m4 0h5 M4 17h3m4 0h9 M15 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M11 17a2 2 0 1 1-4 0 2 2 0 1 1 4 0'],
            'comisiones' => ['Comisiones', 'M6 18L18 6 M9 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M19 17a2 2 0 1 1-4 0 2 2 0 1 1 4 0'],
            'catalogo' => ['Catálogo y listas de precios', 'M4 5h12.5l3.5 3.5V20H4z M8 5v15 M12 9h3 M12 13h4'],
        ] as $key => [$label, $path])
            <a href="{{ $dashboard }}{{ $key === 'agenda' ? '' : '#'.$key }}" data-central-tab="{{ $key }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $label }}
            </a>
        @endforeach
        @if ($user->role === 'superadmin')
            <a href="{{ route('superadmin.oncology.access') }}" @if ($managingAccess) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 20v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M14 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0 M17 4a4 4 0 0 1 0 7 M20 20v-2a4 4 0 0 0-2-3.5"/></svg>
                Usuarios y accesos
            </a>
        @endif
    </nav>
    @yield('content')
</main>
<footer><div class="foot-in">Centro oncológico · Datos de demostración · Hora del centro de México</div></footer>
@stack('scripts')
</body>
</html>
