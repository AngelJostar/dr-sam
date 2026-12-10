@extends('layouts.app', ['title' => 'Accesos · Centro oncológico'])
@section('body_class', 'superadmin-native-body superadmin-catalog-body')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/oncology-access.css') }}?v={{ filemtime(public_path('css/oncology-access.css')) }}">
@endpush
@section('content')
<div class="superadmin-native-screen">
    @include('superadmin._topbar')
    @include('superadmin._sidebar', ['active' => 'oncology'])
    <section class="superadmin-native-workspace oncology-access">
        <header class="superadmin-native-section-heading">
            <div><h1>Centro oncológico · Usuarios y accesos</h1><p>Autoriza cuentas existentes de Klini para trabajar en las sucursales de la demo.</p></div>
            <a href="{{ route('oncology.dashboard') }}">Abrir Centro oncológico →</a>
        </header>
        @if($errors->any())<div class="oncology-access-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <section class="oncology-access-card">
            <h2>Asignar acceso</h2>
            <p>Consulta permite ver la información. Operación permite guardar citas, horarios, bloqueos, productos y precios. Ambos perfiles abarcan Del Valle, Roma y Satélite. Solo el superadministrador administra accesos.</p>
            <form method="GET" class="oncology-access-form">
                <label>Buscar cuenta<input name="q" value="{{ request('q') }}" maxlength="150" placeholder="Nombre, usuario o correo"></label>
                <button type="submit">Buscar</button>
            </form>
            <form method="POST" action="{{ route('superadmin.oncology.access.store') }}" class="oncology-access-form">
                @csrf
                <label>Usuario de Klini<select name="user_id" required><option value="">Seleccionar cuenta</option>@foreach($candidates as $candidate)<option value="{{ $candidate->id }}" @selected(old('user_id') == $candidate->id)>{{ $candidate->name }} · {{ $candidate->username }}</option>@endforeach</select></label>
                <label>Perfil<select name="profile">@foreach($profiles as $key => $label)<option value="{{ $key }}" @selected(old('profile', 'read') === $key)>{{ $label }}</option>@endforeach</select></label>
                <input type="hidden" name="active" value="1">
                <button type="submit">Autorizar acceso</button>
            </form>
            <small>Se muestran hasta 50 cuentas activas. Busca para localizar otra cuenta. La contraseña y los demás accesos del usuario se conservan.</small>
        </section>
        <section class="oncology-access-card">
            <h2>Usuarios autorizados</h2>
            <div class="superadmin-native-catalog-scroll"><table class="superadmin-native-catalog-table"><thead><tr><th>Usuario</th><th>Cuenta Klini</th><th>Perfil y acceso al módulo</th></tr></thead><tbody>
            @forelse($accesses as $access)
                <tr><td><strong>{{ $access->user->name }}</strong><br>{{ $access->user->username }}</td><td>{{ $access->user->status === 'active' ? 'Activa' : 'Inactiva: no puede ingresar' }}</td><td>
                    <form method="POST" action="{{ route('superadmin.oncology.access.store') }}" class="oncology-access-form">
                        @csrf<input type="hidden" name="user_id" value="{{ $access->user_id }}">
                        <label>Perfil<select name="profile">@foreach($profiles as $key => $label)<option value="{{ $key }}" @selected($access->profile === $key)>{{ $label }}</option>@endforeach</select></label>
                        <label>Acceso<select name="active"><option value="1" @selected($access->active)>Activo</option><option value="0" @selected(!$access->active)>Revocado</option></select></label>
                        <button type="submit">Guardar</button>
                    </form>
                </td></tr>
            @empty<tr><td colspan="3">Aún no se han asignado accesos. El superadministrador ya puede ingresar.</td></tr>@endforelse
            </tbody></table></div>
            {{ $accesses->links() }}
        </section>
    </section>
</div>
@endsection
