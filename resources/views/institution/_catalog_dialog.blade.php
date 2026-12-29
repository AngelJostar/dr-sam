@php
  $isUnit = $catalogDialog === 'unit';
  $dialogId = "institution-{$catalogDialog}-dialog";
  $createTitle = $isUnit ? 'Nueva unidad' : 'Nuevo medicamento';
  $storeUrl = route($isUnit ? 'institution.units.store' : 'institution.medications.store');
@endphp

<dialog id="{{ $dialogId }}" class="institution-form-dialog institution-catalog-dialog"
        aria-labelledby="{{ $dialogId }}-title"
        @if ($openUnitDialog) data-open-on-load @endif
        @if ($retryCatalogDialog) data-retry @endif>
  <header>
    <div>
      <h2 id="{{ $dialogId }}-title" data-create-title="{{ $createTitle }}">{{ $editingMedication ? 'Editar medicamento' : $createTitle }}</h2>
      <p>{{ $institution->name }}</p>
    </div>
    <button type="button" aria-label="Cerrar" data-catalog-close>&times;</button>
  </header>
  <form method="post" action="{{ $editingMedication ? route('institution.medications.update', $editingMedication) : $storeUrl }}"
        @if ($isUnit) id="institution-unit-form" class="institution-unit-registration-form" data-unit-create-form
        @else data-store-action="{{ $storeUrl }}" data-medication-form @endif>
    @csrf
    <input type="hidden" name="institution" value="{{ $institution->id }}">
    <input type="hidden" name="form_context" value="{{ $catalogDialog }}">
    <div class="institution-dialog-body">
      @if ($retryCatalogDialog)
        <div class="institution-dialog-errors" role="alert" tabindex="-1" autofocus>
          <strong>Revisa los datos antes de guardar.</strong>
          @foreach ($errors->all() as $message)
            <p>{{ $message }}</p>
          @endforeach
        </div>
      @endif
      @if ($isUnit)
        @include('institution._unit_fields')
      @else
        @include('institution._medication_fields')
      @endif
    </div>
    <footer>
      @if ($isUnit)<small class="unit-required-note">* Campos obligatorios</small>@endif
      <button type="button" data-catalog-close>Cancelar</button>
      <button type="submit" class="is-primary">Guardar cambios</button>
    </footer>
  </form>
</dialog>

@if ($isUnit && $canAssignUnitServices)
  @include('institution._unit_service_picker')
@endif

@push('scripts')
  <script defer src="{{ asset('js/institution-catalog-dialog.js') }}?v={{ filemtime(public_path('js/institution-catalog-dialog.js')) }}"></script>
@endpush
