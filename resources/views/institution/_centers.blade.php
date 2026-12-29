@php
  $helpTopics = [
    'Hospitales' => 'Para registrar un hospital, una clínica o una farmacia, elige «Nueva unidad». Usa las tarjetas de estatus y el buscador para localizar una unidad por nombre, CLUES o ubicación.',
    'Centros de Atención y Servicios' => 'Selecciona una unidad y busca por nombre, clave o tipo. Usa la barra inferior para consultar los espacios, el equipamiento y los servicios de cada subunidad.',
    'Servicios integrales' => 'Selecciona un servicio y pulsa «Habilitar servicio a unidades». Marca las unidades y confirma con «Guardar cambios». Revisa la vigencia en «Información del contrato».',
    'Medicamentos' => 'Busca en el catálogo de la institución y usa los filtros para revisar los medicamentos registrados. Con «Nuevo medicamento» puedes dar de alta otra presentación.',
    'Médicos y especialidades' => 'En Médicos puedes consultar el personal de las unidades adscritas. En Especialidades puedes revisar las que ofrece la institución.',
    'Centro de agentes' => 'Elige uno de los diez agentes y pulsa «Correr agente». Revisa los resultados debajo de su descripción. En «Plantillas» puedes consultar o editar las instrucciones guardadas.',
  ];
@endphp

<dialog id="institution-help" class="institution-center" aria-labelledby="institution-help-title">
  <header>
    <h2 id="institution-help-title">Centro de ayuda</h2>
    <button type="button" aria-label="Cerrar centro de ayuda" data-center-close autofocus>&times;</button>
  </header>
  <div class="institution-help-topics">
    @foreach ($helpTopics as $topic => $instructions)
      <details name="institution-help-topic">
        <summary>{{ $topic }}</summary>
        <p>{{ $instructions }}</p>
      </details>
    @endforeach
  </div>
</dialog>

<dialog id="institution-agents" class="institution-center" aria-labelledby="institution-agents-title"
        data-url="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => 'agents', 'popup' => 1], false) }}"
        @if ($openAgentCenter) data-open-on-load @endif>
  <header>
    <div class="ia-heading">
      <h2 id="institution-agents-title">Centro de agentes</h2>
      <span>{{ $institution->name }}</span>
    </div>
    <button type="button" aria-label="Cerrar centro de agentes" data-center-close autofocus>&times;</button>
  </header>
  <div class="ia-scroll">
    @include('institution._agent_dashboard')
    <section class="ia-templates" data-templates hidden>
      <div class="ia-controls">
        <button type="button" class="ia-button ia-back" data-home>← Volver al inicio</button>
        <h3 tabindex="-1">Plantillas de instrucciones</h3>
      </div>
      <p>Las plantillas se guardan por separado. Editarlas no cambia los informes de los diez agentes del tablero.</p>
      <p role="status" data-center-status hidden></p>
      <div class="institution-native-workspace" data-center-content>
        @if ($openAgentCenter)
          @include('institution.agents')
        @endif
      </div>
    </section>
  </div>
</dialog>

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/institution-agents.css') }}?v={{ filemtime(public_path('css/institution-agents.css')) }}">
@endpush

@unless ($openAgentCenter)
  @push('styles')
    <link rel="stylesheet" href="{{ asset('css/unit-agents.css') }}?v={{ filemtime(public_path('css/unit-agents.css')) }}">
  @endpush
  @push('scripts')
    <script src="{{ asset('js/unit-agents.js') }}?v={{ filemtime(public_path('js/unit-agents.js')) }}" defer></script>
  @endpush
@endunless
@push('scripts')
  <script src="{{ asset('js/institution-centers.js') }}?v={{ filemtime(public_path('js/institution-centers.js')) }}" defer></script>
@endpush
