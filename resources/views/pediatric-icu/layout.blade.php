@use('App\Services\PediatricIcu\OrderBoard')
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title>UCI Pediátrica · Klini</title>
    <link rel="icon" href="{{ asset('brand/klini/favicon.svg') }}">
    @foreach(['oncology-center', 'pediatric-icu', 'pediatric-table-filters'] as $style)
        <link rel="stylesheet" href="{{ asset("css/$style.css") }}?v={{ filemtime(public_path("css/$style.css")) }}">
    @endforeach
    @stack('styles')
    <script defer src="{{ asset('js/pediatric-icu.js') }}?v={{ filemtime(public_path('js/pediatric-icu.js')) }}"></script>
    <script defer src="{{ asset('js/pediatric-table-filters.js') }}?v={{ filemtime(public_path('js/pediatric-table-filters.js')) }}"></script>
</head>
<body class="icu">
@php
    $navigation = [
        'dashboard' => ['Operación', 'pediatric_icu'], 'quotes' => ['Cotizaciones', 'admin-subscription'],
        'patients' => ['Pacientes', 'paciente'], 'tools' => ['Herramientas', 'reportes'],
        'agents' => ['Centro de agentes', 'mensajes'],
    ];
    $base = ['unit' => $unit?->id];
    $service ??= $section === 'dashboard' ? 'npt' : 'nitric';
    $navigationQuery = $base + ['service' => $service];
@endphp
<header class="top">
    <div class="top-in">
        <div class="identity">
            <img src="{{ asset('images/oncology-klini.png') }}" alt="Klini" width="74" height="33">
            <span class="product">UCI Pediátrica</span>
        </div>
        @if($unit)
            <form class="icu-hospital" action="{{ route('pediatric-icu.'.$section) }}">
                @if($section === 'dashboard')
                    <input type="hidden" name="service" value="{{ $service }}">
                    @if(is_string(request('state')) && isset(OrderBoard::FILTERS[request('state')]))
                        <input type="hidden" name="state" value="{{ request('state') }}">
                    @endif
                @endif
                <x-klini-icon name="unidad"/>
                <select name="unit" aria-label="Cambiar hospital" data-icu-hospital>
                    @foreach($units as $option)
                        <option value="{{ $option->id }}" @selected($unit->is($option))>{{ $option->name }}</option>
                    @endforeach
                </select>
                <noscript><button>Cambiar</button></noscript>
            </form>
        @endif
        <div class="oncology-session">
            <a href="{{ route('dashboard') }}">← Módulos Klini</a>
            @if(auth()->user()->role === 'superadmin')
                <a href="{{ route('superadmin.pediatric-icu.access') }}">Administrar accesos</a>
            @endif
            <span>{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('logout') }}">@csrf<button>Cerrar sesión</button></form>
        </div>
    </div>
</header>
<main>
    @if($unit)
        <div class="icu-navigation">
            <nav class="central-menu" aria-label="UCI Pediátrica">
                @foreach($navigation as $route => [$label, $icon])
                    <a href="{{ route('pediatric-icu.'.$route, $route === 'dashboard' ? $navigationQuery : $base) }}" @if($route === $section) aria-current="page" @endif>
                        <x-klini-icon :name="$icon"/> {{ $label }}
                    </a>
                @endforeach
                @unless($canWrite)<span class="icu-chip">Solo consulta</span>@endunless
            </nav>
            <nav class="icu-submenu" aria-label="Servicios de UCI Pediátrica">
                @foreach(OrderBoard::SERVICES as $key => $label)
                    <a href="{{ route('pediatric-icu.dashboard', $base + ['service' => $key] + ($section === 'dashboard' ? request()->only('patient') : [])) }}"
                       title="Abrir {{ $label }} en Operación"
                       @if($section === 'dashboard' && $service === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        @yield('content')
    @else
        <section class="hero"><div><p class="kicker">Operación hospitalaria</p>
            <h1>UCI Pediátrica<i>.</i></h1><p class="sub">No hay hospitales activos para consultar.</p>
        </div></section>
    @endif
</main>
@if($errors->any() || session('success') || session('status'))
    <dialog class="icu-dialog" data-icu-auto aria-labelledby="notice-title">
        <div class="dialog-head">
            <h2 id="notice-title">{{ $errors->any() ? 'Revisa los datos' : 'Confirmación' }}</h2>
            <button class="icon-button" type="button" aria-label="Cerrar" data-icu-close autofocus>×</button>
        </div>
        <div class="dialog-body">
            @foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach
            @unless($errors->any()){{ session('success') ?? session('status') }}@endunless
            <div class="actions"><button type="button" data-icu-close class="primary">Entendido</button></div>
        </div>
    </dialog>
@endif
@include('pediatric-icu.column-filter')
<footer><div class="foot-in">UCI Pediátrica · Klini @if($unit) · {{ $unit->name }} @endif</div></footer>
@stack('scripts')
</body>
</html>
