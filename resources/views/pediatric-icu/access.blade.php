@extends('layouts.app', ['title' => 'Accesos · UCI Pediátrica'])
@section('body_class', 'superadmin-native-body superadmin-catalog-body')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/oncology-access.css') }}?v={{ filemtime(public_path('css/oncology-access.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/pediatric-table-filters.css') }}?v={{ filemtime(public_path('css/pediatric-table-filters.css')) }}">
@endpush
@push('scripts')
  <script defer src="{{ asset('js/pediatric-table-filters.js') }}?v={{ filemtime(public_path('js/pediatric-table-filters.js')) }}"></script>
@endpush
@section('content')
@include('pediatric-icu.column-filter')
<div class="superadmin-native-screen">
  @include('superadmin._topbar')
  @include('superadmin._sidebar', ['active' => 'pediatric_icu'])
  <section class="superadmin-native-workspace oncology-access">
    <header class="superadmin-native-section-heading">
      <div><h1>UCI Pediátrica · Accesos por hospital</h1>
        <p>El superadministrador puede operar en todos los hospitales. Administración general tiene acceso de consulta.</p>
      </div>
      @if($canOpen)
        <a href="{{ route('pediatric-icu.dashboard') }}">Abrir UCI Pediátrica →</a>
      @else
        <a href="{{ route('superadmin.catalog', ['section' => 'modules', 'selected_module' => 'pediatric_icu']) }}#module-config">Configurar módulo →</a>
      @endif
    </header>
    <section class="oncology-access-card">
      <h2>Asignar acceso</h2>
      <p>Consulta permite revisar solicitudes. Operación permite también registrarlas y gestionarlas en el hospital seleccionado.</p>
      <form method="get" class="oncology-access-form">
        <label>Buscar cuenta<input name="q" value="{{ request('q') }}" maxlength="150" placeholder="Nombre, usuario o correo"></label>
        <label>Buscar hospital<input name="hospital" value="{{ request('hospital') }}" maxlength="150" placeholder="Nombre, código o CLUES"></label>
        <button type="submit">Buscar</button>
        <a href="{{ route('superadmin.pediatric-icu.access') }}">Limpiar</a>
      </form>
      <form method="post" action="{{ route('superadmin.pediatric-icu.access.store') }}" class="oncology-access-form">
        @csrf
        <label>Cuenta Klini
          <select name="user_id" required>
            <option value="">{{ $candidates->isEmpty() ? 'Sin cuentas disponibles' : 'Seleccionar cuenta' }}</option>
            @foreach($candidates as $candidate)
              <option value="{{ $candidate->id }}" @selected(old('user_id') == $candidate->id)>{{ $candidate->name }} · {{ $candidate->username }}</option>
            @endforeach
          </select>
        </label>
        <label>Hospital
          <select name="medical_unit_id" required>
            <option value="">{{ $hospitals->isEmpty() ? 'Sin hospitales disponibles' : 'Seleccionar hospital' }}</option>
            @foreach($hospitals as $hospital)
              <option value="{{ $hospital->id }}" @selected(old('medical_unit_id') == $hospital->id)>{{ $hospital->name }} · {{ $hospital->clues ?: $hospital->code ?: '#'.$hospital->id }}</option>
            @endforeach
          </select>
        </label>
        <label>Perfil
          <select name="profile">
            @foreach($profiles as $key => $label)
              <option value="{{ $key }}" @selected(old('profile', 'read') === $key)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <input type="hidden" name="active" value="1">
        <button type="submit" @disabled($candidates->isEmpty() || $hospitals->isEmpty())>Autorizar acceso</button>
      </form>
      <small>Cada selector muestra hasta 50 resultados activos. Usa los buscadores para localizar otras cuentas u hospitales.</small>
    </section>
    <section class="oncology-access-card">
      <h2>Permisos por hospital</h2>
      <div class="superadmin-native-catalog-scroll">
        <table class="superadmin-native-catalog-table" data-icu-access-table data-drsam-table-filter-skip>
          <thead><tr><th>Usuario</th><th>Hospital</th><th>Perfil y acceso</th></tr></thead>
          <tbody>
          @forelse($accesses as $access)
            <tr>
              <td><strong>{{ $access->user->name }}</strong><br>{{ $access->user->username }}
                @if($access->user->status !== 'active') · Cuenta inactiva @endif
              </td>
              <td>{{ $access->medicalUnit->name }}<br>{{ $access->medicalUnit->clues ?: $access->medicalUnit->code ?: '#'.$access->medical_unit_id }}
                @if($access->medicalUnit->status !== 'active') · Hospital inactivo @endif
              </td>
              <td>
                <form method="post" action="{{ route('superadmin.pediatric-icu.access.store') }}" class="oncology-access-form">
                  @csrf
                  <input type="hidden" name="user_id" value="{{ $access->user_id }}">
                  <input type="hidden" name="medical_unit_id" value="{{ $access->medical_unit_id }}">
                  <label>Perfil
                    <select name="profile">
                      @foreach($profiles as $key => $label)
                        <option value="{{ $key }}" @selected($access->profile === $key)>{{ $label }}</option>
                      @endforeach
                    </select>
                  </label>
                  <label>Acceso
                    <select name="active">
                      <option value="1" @selected($access->active)>Activo</option>
                      <option value="0" @selected(! $access->active)>Revocado</option>
                    </select>
                  </label>
                  <button type="submit">Guardar</button>
                </form>
              </td>
            </tr>
          @empty
            <tr><td colspan="3">No se encontraron permisos con estos criterios.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      {{ $accesses->links() }}
    </section>
  </section>
</div>
@endsection
