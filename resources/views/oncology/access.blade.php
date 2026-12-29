@extends('oncology.layout')
@section('title', 'Usuarios y accesos · Centro oncológico')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/oncology-access.css') }}?v={{ filemtime(public_path('css/oncology-access.css')) }}">
@endpush
@section('content')
@php
    $accessUrl = route('superadmin.oncology.access');
    $hasFilters = request()->anyFilled(['filter', 'profile', 'active']);
@endphp
<div class="hero">
    <div>
        <p class="kicker">Operación central</p>
        <h1>Usuarios y accesos<i>.</i></h1>
    </div>
</div>
@if (session('status'))
    <p class="access-feedback" role="status">{{ session('status') }}</p>
@endif
@if ($errors->any())
    <div class="access-feedback" role="alert">
        @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
    </div>
@endif
<section class="surface" aria-labelledby="access-heading">
    <details class="access-assignment" @if ((request()->has('q') && !session('status')) || old('assign')) open @endif>
        <summary class="register-head">
            <div>
                <h2 id="access-heading">Usuarios autorizados</h2>
                <p>Perfiles y permisos de acceso a Del Valle, Roma y Satélite.</p>
            </div>
            <span class="primary">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Asignar acceso
            </span>
        </summary>
        <div class="access-assignment-body">
            <form method="GET" action="{{ $accessUrl }}" class="access-account-search">
                @foreach (['filter', 'profile', 'active'] as $key)
                    @if (request()->filled($key))
                        <input type="hidden" name="{{ $key }}" value="{{ request($key) }}">
                    @endif
                @endforeach
                <input type="hidden" name="page" value="{{ $accesses->currentPage() }}">
                <label>Buscar cuenta
                    <input type="search" name="q" value="{{ request('q') }}" maxlength="150" placeholder="Nombre, usuario o correo">
                </label>
                <button class="soft" type="submit">Buscar</button>
            </form>
            <form method="POST" action="{{ route('superadmin.oncology.access.store') }}" class="access-grant">
                @csrf
                <input type="hidden" name="assign" value="1">
                <input type="hidden" name="active" value="1">
                <label>Usuario de Klini
                    <select name="user_id" required>
                        <option value="">{{ $candidates->isEmpty() ? 'Sin cuentas disponibles' : 'Seleccionar cuenta' }}</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate->id }}" @selected(old('assign') && old('user_id') == $candidate->id)>{{ $candidate->name }} · {{ $candidate->username }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Perfil
                    <select name="profile">
                        @foreach ($profiles as $key => $label)
                            <option value="{{ $key }}" @selected(old('assign') && old('profile') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="primary" @disabled($candidates->isEmpty())>Autorizar acceso</button>
            </form>
            <p>
                @if ($candidates->isEmpty())
                    No se encontraron cuentas activas. Prueba con otro nombre, usuario o correo.
                @else
                    Se muestran hasta 50 cuentas activas. Busca para localizar otra cuenta.
                @endif
            </p>
            <p><strong>Consulta</strong> permite ver la información. <strong>Operación</strong> permite además guardar citas, horarios, bloqueos, productos y precios. Solo el superadministrador gestiona los accesos.</p>
        </div>
    </details>
    <form method="GET" action="{{ $accessUrl }}" class="register-tools access-filters" role="search">
        <label class="search">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 16l5 5 M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0"/></svg>
            <input type="search" name="filter" value="{{ request('filter') }}" maxlength="150" aria-label="Buscar usuario autorizado" placeholder="Buscar nombre o usuario">
        </label>
        <label class="select">
            <select name="profile" aria-label="Filtrar por perfil">
                <option value="">Todos los perfiles</option>
                @foreach ($profiles as $key => $label)
                    <option value="{{ $key }}" @selected(request('profile') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="select">
            <select name="active" aria-label="Filtrar por acceso">
                <option value="">Todos los accesos</option>
                <option value="1" @selected(request('active') === '1')>Activos</option>
                <option value="0" @selected(request('active') === '0')>Revocados</option>
            </select>
        </label>
        <button type="submit" class="soft">Filtrar</button>
        @if ($hasFilters)<a href="{{ $accessUrl }}">Limpiar</a>@endif
        <span class="register-count">{{ $accesses->total() }} {{ $accesses->total() === 1 ? 'usuario' : 'usuarios' }}</span>
    </form>
    <div class="tablewrap register-scroll access-scroll">
        <table class="infusion-grid access-grid" aria-labelledby="access-heading">
            <thead>
                <tr>
                    <th scope="col">Usuario</th>
                    <th scope="col">Cuenta Klini</th>
                    <th scope="col">Perfil</th>
                    <th scope="col">Acceso al módulo</th>
                    <th scope="col">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($accesses as $access)
                    @php
                        $formId = 'access-'.$access->id;
                        $accountActive = $access->user->status === 'active';
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $access->user->name }}</strong>
                            <span class="register-time">{{ $access->user->username }}</span>
                        </td>
                        <td>
                            <span class="status {{ $accountActive ? '' : 'access-inactive' }}">{{ $accountActive ? 'Activa' : 'Inactiva' }}</span>
                            @unless ($accountActive)<span class="register-time">No puede ingresar</span>@endunless
                        </td>
                        <td data-label="Perfil">
                            <select name="profile" form="{{ $formId }}" aria-label="Perfil de {{ $access->user->username }}">
                                @foreach ($profiles as $key => $label)
                                    <option value="{{ $key }}" @selected($access->profile === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td data-label="Acceso al módulo">
                            <select name="active" form="{{ $formId }}" aria-label="Acceso de {{ $access->user->username }}">
                                <option value="1" @selected($access->active)>Activo</option>
                                <option value="0" @selected(!$access->active)>Revocado</option>
                            </select>
                        </td>
                        <td>
                            <form id="{{ $formId }}" method="POST" action="{{ route('superadmin.oncology.access.store') }}">
                                @csrf
                                <input type="hidden" name="user_id" value="{{ $access->user_id }}">
                                <button class="register-action" type="submit" aria-label="Guardar cambios de {{ $access->user->username }}">Guardar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">{{ $hasFilters ? 'No hay usuarios que coincidan con los filtros.' : 'Aún no se han asignado accesos. El superadministrador ya puede ingresar.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($accesses->hasPages())
        <nav class="register-foot access-pages" aria-label="Páginas de usuarios">
            @if ($accesses->previousPageUrl())<a href="{{ $accesses->previousPageUrl() }}" rel="prev">Anterior</a>@endif
            <span>Página {{ $accesses->currentPage() }} de {{ $accesses->lastPage() }}</span>
            @if ($accesses->nextPageUrl())<a href="{{ $accesses->nextPageUrl() }}" rel="next">Siguiente</a>@endif
        </nav>
    @endif
</section>
@endsection
