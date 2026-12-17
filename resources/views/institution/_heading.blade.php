<header class="institution-heading">
  <div>
    <p class="institution-kicker">Operación institucional</p>
    <h1>{{ $heading }}<span aria-hidden="true">.</span></h1>
    @if (!empty($description))
      <p class="institution-description">{{ $description }}</p>
    @endif
  </div>

  @switch($headingAction ?? $institutionCatalogUi['action'] ?? null)
    @case('create-unit')
      <a class="institution-catalog-primary-action" href="{{ route('institution.dashboard', ['institution' => $institution->id, 'section' => 'create-unit']) }}">
        <span aria-hidden="true">+</span> Nueva unidad
      </a>
      @break
    @case('create-service')
      <button type="button" class="institution-catalog-primary-action" data-service-create-open aria-haspopup="dialog">
        <span aria-hidden="true">+</span> Nuevo servicio
      </button>
      @break
    @case('create-medication')
      <button type="button" class="institution-catalog-primary-action" data-show-medication-form>
        <span aria-hidden="true">+</span> Nuevo medicamento
      </button>
      @break
    @case('create-specialty')
      <button type="button" class="institution-catalog-primary-action" data-show-specialty-form>
        <span aria-hidden="true">+</span> Nueva especialidad
      </button>
      @break
  @endswitch
</header>
