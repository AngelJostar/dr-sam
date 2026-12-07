@extends('doctor.office.layout')
@section('office_content')
@php
  $titles = ['home'=>'Mi consultorio','team'=>'Equipo y permisos','approvals'=>'Por autorizar','agenda'=>'Agenda','patients'=>'Pacientes','encounters'=>'Consultas y expedientes','prescriptions'=>'Recetas','services'=>'Servicios integrales','accounting'=>'Contabilidad','settings'=>'Configuración','availability'=>'Disponibilidad y bloqueos'];
  $pending = $drafts->where('status','submitted');
  $labels = ['draft'=>'Borrador','submitted'=>'Pendiente de autorización','approved'=>'Aprobado','returned'=>'Devuelto','sent'=>'Enviado','active'=>'Activo','pending'=>'Pendiente','suspended'=>'Suspendido','revoked'=>'Revocado','scheduled'=>'Programada','confirmed'=>'Confirmada','cancelled'=>'Cancelada','completed'=>'Completada','in_progress'=>'En consulta'];
@endphp
<div class="office-heading"><div><h1>{{ $titles[$section] ?? 'Mi consultorio' }}</h1><p>{{ $section === 'home' ? 'Tu agenda, tus pacientes y tu equipo, en un solo lugar.' : 'Administra la información del consultorio seleccionado.' }}</p></div>
  <div class="office-actions">
    @if(in_array($section,['home','agenda']) && $office->can('agenda.create'))<button type="button" class="office-button" data-office-open="appointment-dialog">＋ Nueva cita</button>@endif
    @if(in_array($section,['home','services']) && $office->can('services.prepare'))<button type="button" class="office-button primary" data-office-open="draft-services">＋ Solicitar servicio</button>@endif
    @if($section==='team' && $office->owner)<button type="button" class="office-button primary" data-office-open="team-new">＋ Invitar colaborador</button>@endif
    @if($section==='patients' && $office->can('patients.create'))<button type="button" class="office-button primary" data-office-open="patient-new">＋ Nuevo paciente</button>@endif
    @if(in_array($section,['encounters','prescriptions']) && $office->can(($section==='encounters'?'clinical':'prescriptions').'.prepare'))<button type="button" class="office-button primary" data-office-open="draft-{{ $section==='encounters'?'clinical':'prescriptions' }}">＋ Preparar borrador</button>@endif
    @php($exportModule = $section === 'encounters' ? 'clinical' : $section)
    @if($office->can($exportModule.'.export') && in_array($exportModule,['agenda','patients','clinical','prescriptions','services','accounting']))<a class="office-button" href="{{ route('doctor.office.export', ['module'=>$exportModule]) }}">Exportar CSV</a>@endif
  </div>
</div>
@if($section === 'home')
  <div class="office-metrics">
    @foreach([['calendar',$office->can('agenda.view') ? $appointments->count() : '—','Citas de hoy'],['permisos',$pending->count(),'Por autorizar'],['layers',$requests->whereNotIn('status',['completed','delivered','cancelled','rejected'])->count(),'Solicitudes en curso'],['pacientes',$office->owner ? $team->where('status','active')->filter(fn($m)=> !$m->expires_at || $m->expires_at->isFuture())->count() : '—','Colaboradores activos']] as [$icon,$value,$label])
    <div><x-klini-icon :name="$icon"/><span><strong>{{ $value }}</strong><small>{{ $label }}</small></span></div>@endforeach
  </div>
  <div class="office-columns"><section class="office-card"><div class="office-card-heading"><h2>Agenda de hoy</h2><a href="{{ route('doctor.dashboard',['section'=>'agenda']) }}">Ver agenda →</a></div>
    @if($office->can('agenda.view'))@include('doctor.office.appointments')@else<p class="office-empty">Tu perfil no tiene acceso a la agenda.</p>@endif
  </section><section class="office-card mint"><div class="office-card-heading"><h2>Pendientes de tu autorización</h2></div>
    @forelse($pending->take(4) as $draft)<div class="office-pending"><x-klini-icon name="admin-document"/><div><strong>{{ $draft->title }}</strong><small>Preparó {{ $draft->author?->name }}</small></div><button type="button" class="office-button" data-office-open="review-{{ $draft->id }}">Revisar</button></div>@empty<p class="office-empty">No hay documentos pendientes.</p>@endforelse
  </section></div>
@endif
@if(in_array($section,['home','team']) && $office->owner)
  <section class="office-card"><div class="office-card-heading"><h2>Mi equipo</h2><button type="button" class="office-button" data-office-open="team-new">＋ Invitar colaborador</button></div>
    <div class="office-table-wrap"><table><thead><tr><th>Colaborador</th><th>Perfil</th><th>Acceso autorizado</th><th>Estado</th><th data-filter="false">Administrar</th></tr></thead><tbody>
    @forelse($team as $member)<tr><td><strong>{{ $member->name }}</strong><small>{{ $member->email }}</small></td><td>{{ config('doctor-office.profiles.'.$member->profile.'.label') }}</td><td>{{ count($member->clinic_ids) }} consultorios · {{ count($member->permissions) }} permisos</td><td><span class="office-badge">{{ $member->expires_at?->isPast() ? 'Vencido' : ($labels[$member->status] ?? $member->status) }}</span></td><td><button type="button" class="office-link" data-office-open="team-{{ $member->id }}">Permisos →</button></td></tr>@empty<tr><td colspan="5" class="office-empty">Invita a tu primer colaborador y define su acceso.</td></tr>@endforelse
    </tbody></table></div><p class="office-card-foot">Tú decides qué puede ver y hacer cada colaborador. La autorización clínica permanece a cargo del médico.</p>
  </section>
  @include('doctor.office.team-form',['member'=>null])
  @foreach($team as $member)@include('doctor.office.team-form')@endforeach
@endif
@if(session('office_invitation'))<section class="office-card office-invitation-link"><h2>Enlace de invitación</h2><p>Vence en 7 días. El colaborador creará su propia contraseña o utilizará la de su cuenta existente.</p><input readonly aria-label="Enlace de invitación" value="{{ session('office_invitation') }}"><small>Comparte este enlace únicamente con la persona invitada.</small></section>@endif
@if($section==='agenda')<section class="office-card"><div class="office-card-heading"><h2>Citas</h2><input type="search" placeholder="Buscar en la tabla" data-office-search></div>@include('doctor.office.appointments')</section>@endif
@if($section==='patients')
<section class="office-card"><div class="office-card-heading"><h2>Datos administrativos</h2><input type="search" placeholder="Buscar paciente" data-office-search></div><div class="office-table-wrap"><table><thead><tr><th>Paciente</th><th>Registro</th><th>Teléfono</th><th>Correo</th><th>Acciones</th></tr></thead><tbody>
@forelse($patients as $patient)<tr><td>{{ $patient->full_name }}</td><td>{{ $patient->platform_number }}</td><td>{{ $patient->phone }}</td><td>{{ $patient->email }}</td><td>@if($office->can('patients.edit'))<button class="office-link" data-office-open="patient-{{ $patient->id }}">Editar</button>@endif</td></tr>@empty<tr><td colspan="5" class="office-empty">No hay pacientes registrados en este consultorio.</td></tr>@endforelse
</tbody></table></div></section>
@foreach($patients as $patient)@if($office->can('patients.edit'))@include('doctor.office.patient-form')@endif
@endforeach
@endif
@if($section==='encounters')
<section class="office-card"><div class="office-card-heading"><h2>Notas autorizadas</h2><input type="search" placeholder="Buscar" data-office-search></div><div class="office-table-wrap"><table><thead><tr><th>Paciente</th><th>Fecha</th><th>Nota</th><th>Resumen</th></tr></thead><tbody>@forelse($records as $record)<tr><td>{{ $record->patient?->full_name }}</td><td>{{ $record->recorded_at?->format('d/m/Y H:i') }}</td><td>{{ $record->title }}</td><td>{{ $record->summary }}</td></tr>@empty<tr><td colspan="4" class="office-empty">No hay notas publicadas.</td></tr>@endforelse</tbody></table></div></section>
@endif
@if($section==='prescriptions')
<section class="office-card"><div class="office-card-heading"><h2>Recetas publicadas</h2><input type="search" placeholder="Buscar" data-office-search></div><div class="office-table-wrap"><table><thead><tr><th>Folio</th><th>Paciente</th><th>Fecha</th><th>Medicamentos</th><th>Estado</th></tr></thead><tbody>@forelse($prescriptions as $rx)<tr><td>{{ $rx->code }}</td><td>{{ $rx->patient?->full_name }}</td><td>{{ $rx->issued_at?->format('d/m/Y') }}</td><td>{{ $rx->items->pluck('medication_name')->join(', ') }}</td><td>{{ $labels[$rx->status] ?? $rx->status }}</td></tr>@empty<tr><td colspan="5" class="office-empty">No hay recetas publicadas.</td></tr>@endforelse</tbody></table></div></section>
@endif
@if($section==='services')
<section class="office-card"><div class="office-card-heading"><h2>Solicitudes enviadas</h2><input type="search" placeholder="Buscar" data-office-search></div><div class="office-table-wrap"><table><thead><tr><th>Folio</th><th>Paciente</th><th>Servicio</th><th>Estado operativo</th><th>Fecha</th></tr></thead><tbody>@forelse($requests as $item)<tr><td>{{ $item->external_id }}</td><td>{{ $item->patient?->full_name }}</td><td>{{ data_get($item->payload,'service') }}</td><td>{{ $labels[$item->status] ?? $item->status }}</td><td>{{ $item->requested_at?->format('d/m/Y H:i') }}</td></tr>@empty<tr><td colspan="5" class="office-empty">No hay solicitudes enviadas.</td></tr>@endforelse</tbody></table></div></section>
@endif
@if(in_array($section,['approvals','services','prescriptions','encounters']))
<section class="office-card"><div class="office-card-heading"><h2>Borradores y autorizaciones</h2><input type="search" placeholder="Buscar documento, paciente o estado" data-office-search></div><div class="office-table-wrap"><table><thead><tr><th>Documento</th><th>Paciente</th><th>Preparó</th><th>Estado</th><th>Revisar</th></tr></thead><tbody>
@forelse($drafts as $draft)<tr><td>{{ $draft->title }}</td><td>{{ $draft->patient?->full_name }}</td><td>{{ $draft->author?->name }}</td><td><span class="office-badge">{{ $labels[$draft->status] }}</span></td><td><button type="button" class="office-link" data-office-open="review-{{ $draft->id }}">Abrir →</button></td></tr>@empty<tr><td colspan="5" class="office-empty">No hay documentos en esta bandeja.</td></tr>@endforelse
</tbody></table></div></section>
@endif
@if($section==='accounting')
<section class="office-card"><div class="office-card-heading"><h2>Pagos de consultas registrados</h2><input type="search" placeholder="Buscar pago" data-office-search></div><div class="office-table-wrap"><table><thead><tr><th>Referencia</th><th>Cita</th><th>Importe MXN</th><th>Estado</th><th>Fecha de pago</th></tr></thead><tbody>@forelse($payments as $payment)<tr><td>{{ $payment->id }}</td><td>{{ $payment->appointment_id }}</td><td>${{ number_format($payment->amount_cents/100,2) }}</td><td>{{ $payment->status }}</td><td>{{ $payment->paid_at?->format('d/m/Y H:i') ?? 'Sin confirmar' }}</td></tr>@empty<tr><td colspan="5" class="office-empty">No hay pagos registrados para este contexto.</td></tr>@endforelse</tbody></table></div><p class="office-card-foot">Movimientos de la integración de monedero existente. Esta vista no emite facturas fiscales.</p></section>
@endif
@if($section==='settings')<section class="office-card office-settings"><h2>Cuenta y herramientas</h2><p>{{ $doctor->full_name }} · {{ $doctor->specialty }}</p><a class="office-button" href="{{ route('doctor.dashboard',['section'=>'clinics']) }}">Administrar consultorios</a><a class="office-button" href="{{ route('doctor.dashboard',['section'=>'availability']) }}">Disponibilidad y horarios</a><a class="office-button" href="{{ route('doctor.dashboard',['section'=>'team']) }}">Equipo y permisos</a><h3>Datos compartidos</h3><p>Las citas, recetas publicadas, notas autorizadas y solicitudes utilizan los mismos registros que la API de Klini móvil. Los borradores del equipo permanecen privados.</p></section>@endif
@if($office->can('patients.create'))@include('doctor.office.patient-form',['patient'=>null])@endif
@if($office->can('agenda.create'))@include('doctor.office.appointment-form')@endif
@foreach(['clinical','prescriptions','services'] as $kind)@if($office->can($kind.'.prepare'))@include('doctor.office.draft-form',['draft'=>null])@endif
@endforeach
@foreach($drafts as $draft)@include('doctor.office.review')@if($draft->status!=='sent' && $office->can($draft->kind.'.prepare'))@include('doctor.office.draft-form',['kind'=>$draft->kind])@endif
@endforeach
@endsection
