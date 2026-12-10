@extends('layouts.app', ['title' => 'Centro de agentes'])
@section('body_class', 'superadmin-native-body superadmin-catalog-body')
@section('content')
<div class="superadmin-native-screen">
    @include('superadmin._topbar')
    @include('superadmin._sidebar', ['active' => 'agent-center'])
    <section class="superadmin-native-workspace" tabindex="0" aria-label="Centro de agentes">
        @include('superadmin._filter-carousel', ['carouselOptions' => ['all' => 'Herramientas'], 'carouselSelected' => 'all', 'carouselParameter' => 'view', 'carouselLabel' => 'Centro de agentes'])
        <section class="superadmin-native-catalog-card">
            <header class="superadmin-native-section-heading"><div><h2>Centro de agentes</h2><p>Herramientas de asistencia para la administración de Klini.</p></div></header>
            <div class="superadmin-native-catalog-scroll">
                <table class="superadmin-native-catalog-table">
                    <thead><tr><th>Asistente</th><th>Función</th><th>Configuración</th><th>Acceso</th></tr></thead>
                    <tbody><tr>
                        <td><strong>Búsqueda de claves CNIS</strong></td>
                        <td>Busca claves semejantes en fuentes oficiales. Selecciona una sugerencia desde «Agregar producto».</td>
                        <td>{{ $cnisConfigured ? 'Clave de API configurada' : 'Pendiente de configurar' }}</td>
                        <td><a href="{{ route('superadmin.catalog', 'medications') }}">Ir al catálogo</a></td>
                    </tr></tbody>
                </table>
            </div>
        </section>
    </section>
</div>
@endsection
