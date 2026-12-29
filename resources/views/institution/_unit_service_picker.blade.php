@php
  $availableServices = $servicesCatalog->where('status', 'active');
  $selectedServices = $retryCatalogDialog ? (array) old('service_ids', []) : [];
@endphp
<dialog id="institution-unit-services-dialog" class="institution-form-dialog institution-service-dialog"
        aria-labelledby="unit-service-picker-title">
  <header>
    <div>
      <h2 id="unit-service-picker-title">Servicios integrales habilitados</h2>
      <p>{{ $institution->name }}</p>
    </div>
    <button type="button" aria-label="Cerrar" data-close-picker>&times;</button>
  </header>
  <form method="dialog">
    <div class="institution-dialog-body">
      <div class="service-unit-selection">
        <strong data-picker-count aria-live="polite"></strong>
        <button type="button" class="unit-form-action" data-select-services @disabled($availableServices->isEmpty())>Seleccionar todo</button>
      </div>
      <div class="service-unit-options">
        @forelse ($availableServices as $service)
          <label>
            <input type="checkbox" form="institution-unit-form" name="service_ids[]" value="{{ $service->id }}"
                   @checked(in_array($service->id, $selectedServices))>
            <span>{{ $service->name }}</span>
          </label>
        @empty
          <p>Esta institución aún no tiene servicios activos.</p>
        @endforelse
      </div>
    </div>
    <footer>
      <button type="submit" value="cancel">Cancelar</button>
      <button type="submit" value="apply" class="is-primary">Aplicar selección</button>
    </footer>
  </form>
</dialog>
