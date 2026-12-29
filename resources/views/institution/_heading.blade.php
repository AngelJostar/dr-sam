<header class="institution-heading">
  <div>
    @if (in_array($activeSection, ['edit-unit', 'create-service', 'pharmacies'], true))
      <p class="institution-kicker">Operación institucional</p>
    @endif
    <h1>{{ $heading }}<span aria-hidden="true">.</span></h1>
    @if (!empty($description))
      <p class="institution-description">{{ $description }}</p>
    @endif
  </div>

  @switch($headingAction ?? $institutionCatalogUi['action'] ?? null)
    @case('create-unit')
      <button type="button" class="institution-catalog-primary-action" aria-haspopup="dialog" aria-controls="institution-unit-dialog">
        <span aria-hidden="true">+</span> Nueva unidad
      </button>
      @break
    @case('create-service')
      <button type="button" class="institution-catalog-primary-action" data-service-create-open aria-haspopup="dialog">
        <span aria-hidden="true">+</span> Nuevo servicio
      </button>
      @break
    @case('create-medication')
      <button type="button" class="institution-catalog-primary-action" aria-haspopup="dialog" aria-controls="institution-medication-dialog">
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
