@extends('pediatric-icu.layout')
@use('App\Services\PediatricIcu\OrderBoard')
@use('App\Support\OncologyMixtureBoard')
@section('content')
@php
    $params = ['unit' => $unit->id, 'service' => $service] + request()->only(OrderBoard::FILTER_KEYS);
@endphp
<header class="hero">
    <div>
        <p class="kicker">Operación hospitalaria</p>
        <h1>{{ OrderBoard::SERVICES[$service] }}<i>.</i></h1>
        <p class="sub">{{ $unit->name }}</p>
    </div>
    <a class="ghost" href="{{ route('pediatric-icu.dashboard', $params) }}">Volver a solicitudes</a>
</header>
<section class="box icu-pad">
    <h2>Detalle de solicitud</h2>
    <dl class="icu-facts">
        <div><dt>Folio</dt><dd>{{ $order->external_id ?: '#'.$order->id }}</dd></div>
        <div><dt>Paciente</dt><dd>{{ $order->patient?->full_name ?? '—' }}</dd></div>
        <div><dt>Registro</dt><dd>{{ $order->patient?->platform_number ?? '—' }}</dd></div>
        <div><dt>Solicitud</dt><dd>{{ $order->requested_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
        <div><dt>Fecha programada</dt><dd>{{ $order->required_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
        <div><dt>Estado</dt><dd><span class="icu-chip">{{ OncologyMixtureBoard::statusLabel($order) }}</span></dd></div>
        <div class="icu-wide"><dt>Motivo de la solicitud</dt><dd>{{ $order->payload['reason'] ?? '—' }}</dd></div>
    </dl>
    <p class="subtle">Registro interno del hospital.</p>
</section>
@endsection
