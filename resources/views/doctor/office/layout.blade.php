@extends('layouts.app', ['title' => 'Mi consultorio'])
@section('body_class', 'doctor-office-body')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/doctor-office.css') }}?v={{ filemtime(public_path('css/doctor-office.css')) }}">
@endpush
@section('content')
@php
  $section = $section ?? request('section', 'home');
  $nav = [
    ['home','Resumen','module',null], ['agenda','Agenda','calendar','agenda.view'], ['patients','Pacientes','pacientes','patients.view'],
    ['encounters','Consultas y expedientes','document','clinical.view'], ['prescriptions','Recetas','admin-document','prescriptions.view'],
    ['services','Servicios integrales','layers','services.view'], ['video','Videoconsulta','video','owner'],
    ['clinics','Mis consultorios','hospital','owner'], ['team','Equipo y permisos','permisos','owner'],
    ['accounting','Contabilidad','reportes','accounting.view'], ['settings','Configuración','settings','owner']
  ];
@endphp
<aside class="office-sidebar">
  <a class="office-brand" href="{{ route('doctor.dashboard') }}"><x-klini-brand/><span>Portal del médico</span></a>
  <nav aria-label="Consultorio">
    <small>CONSULTORIO</small>
    @foreach($nav as [$key,$label,$icon,$permission])
      @if($key === 'clinics')<small class="office-nav-divider">ADMINISTRACIÓN</small>@endif
      @if(!$permission || ($permission === 'owner' ? $office->owner : $office->can($permission)))
      <a href="{{ route('doctor.dashboard', ['section' => $key]) }}" class="{{ $section === $key ? 'is-active' : '' }}" @if($section === $key) aria-current="page" @endif><x-klini-icon :name="$icon"/><span>{{ $label }}</span></a>
      @endif
    @endforeach
  </nav>
  <footer><x-klini-icon name="admin-doctor"/><div><strong>{{ $office->owner ? 'Vista del médico' : config('doctor-office.profiles.'.$office->member->profile.'.label') }}</strong><small>{{ $office->owner ? 'Mi consultorio' : 'Acceso autorizado' }}</small></div></footer>
</aside>
<div class="office-workspace">
  <header class="office-topbar">
    <form method="get" action="{{ route('doctor.dashboard') }}" class="office-context-form">
      <input type="hidden" name="section" value="{{ $section }}"><input type="hidden" name="doctor_id" value="{{ $doctor->id }}">
      <x-klini-icon name="hospital"/>
      <select name="clinic_id" aria-label="Consultorio seleccionado" onchange="this.form.submit()">
        @if($office->owner)<option value="0">Todos mis consultorios</option>@endif
        @foreach($clinics as $clinic)<option value="{{ $clinic->id }}" @selected($office->clinic?->id === $clinic->id)>{{ $clinic->name }}</option>@endforeach
      </select>
    </form>
    <div class="office-session"><span class="office-shared"><x-klini-icon name="aplicacion movil"/> Datos compartidos con Klini móvil</span><span class="office-avatar">{{ mb_substr($doctor->full_name, 0, 1) }}</span><strong>{{ $doctor->full_name }}</strong>
      <details><summary aria-label="Opciones de cuenta">⌄</summary><div><p>{{ auth()->user()->name }}</p>@if(!$office->owner)<a href="{{ route('doctor.dashboard', ['choose_context'=>1]) }}">Cambiar de consultorio</a>@endif<form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Cerrar sesión</button></form></div></details>
    </div>
  </header>
  <div class="office-carousel" aria-label="Accesos rápidos">
    <button type="button" data-office-carousel="-1" aria-label="Accesos anteriores">‹</button>
    <div class="office-carousel-track">
      @foreach([['home','Mi día','module',null],['agenda','Agenda','calendar','agenda.view'],['services','Solicitudes','layers','services.view'],['approvals','Por autorizar','permisos',null],['team','Mi equipo','pacientes','owner']] as [$key,$label,$icon,$permission])
      @if(!$permission || ($permission === 'owner' ? $office->owner : $office->can($permission)))
      <a class="{{ $section === $key ? 'is-active' : '' }}" href="{{ route('doctor.dashboard', ['section'=>$key]) }}"><x-klini-icon :name="$icon"/><span>{{ $label }}</span></a>
      @endif
      @endforeach
    </div>
    <button type="button" data-office-carousel="1" aria-label="Accesos siguientes">›</button>
  </div>
  <main class="office-main">
    @if(session('status'))<div class="office-notice" role="status">{{ session('status') }}<button type="button" data-office-dismiss aria-label="Cerrar aviso">×</button></div>@endif
    @if($errors->any())<div class="office-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @yield('office_content')
  </main>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/doctor-office.js') }}?v={{ filemtime(public_path('js/doctor-office.js')) }}" defer></script>@endpush
