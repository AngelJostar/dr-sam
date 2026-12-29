@foreach ($services as $service)
  @php
    $contracts = $service->contractedServices;
    $activeContracts = $contracts->where('status', 'active');
    $activeIds = $activeContracts->pluck('medical_unit_id')->all();
    $start = $contracts->pluck('starts_at')->filter()->min();
    $end = $contracts->pluck('ends_at')->filter()->max();
    $sla = data_get($service->metadata, 'sla');
    $unitSla = data_get($activeContracts->first()?->metadata, 'sla') ?? $sla;
    $titles = ['units' => 'Habilitar servicio a unidades', 'edit' => 'Editar servicio', 'contract' => 'Información del contrato'];
  @endphp
  @foreach ($titles as $mode => $title)
    @php
      $id = "institution-service-{$mode}-{$service->id}";
      $retry = $retryServiceDialog && old('service_id') == $service->id && old('service_dialog') === $mode;
      $value = fn ($key, $default = null) => $retry ? old($key, $default) : $default;
      $selectedIds = $retry ? (array) old('unit_ids', []) : $activeIds;
    @endphp
    <dialog id="{{ $id }}" class="institution-form-dialog institution-service-dialog" aria-labelledby="{{ $id }}-title" @if ($retry) data-retry @endif>
      <header>
        <div>
          <h2 id="{{ $id }}-title">{{ $title }}</h2>
          <p>{{ $service->name }}</p>
        </div>
        <button type="button" aria-label="Cerrar" data-service-close>&times;</button>
      </header>
      <form method="post" action="{{ route($mode === 'units' ? 'institution.services.units.sync' : 'institution.services.update', $service) }}"
            @if ($mode !== 'units') enctype="multipart/form-data" @endif>
        @csrf
        @if ($mode !== 'units') @method('PATCH') @endif
        <input type="hidden" name="institution" value="{{ $institution->id }}">
        <input type="hidden" name="service_id" value="{{ $service->id }}">
        <input type="hidden" name="service_dialog" value="{{ $mode }}">
        <div class="institution-dialog-body">
          @if ($retry)
            <div class="institution-dialog-errors" role="alert" tabindex="-1" autofocus>
              <strong>Revisa los datos antes de guardar.</strong>
              @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
          @endif

          @if ($mode === 'edit')
            <p class="service-dialog-info">{{ $service->category ?? 'Sin categoría' }} · {{ $service->specialty ?? 'Servicio general' }}</p>
            <div class="service-dialog-grid">
              <label>Estatus del servicio
                <select name="status" required>
                  <option value="active" @selected($value('status', $service->status) === 'active')>Activo</option>
                  <option value="inactive" @selected($value('status', $service->status) !== 'active')>Inactivo</option>
                </select>
              </label>
              <label>SLA base<input name="sla" maxlength="120" value="{{ $value('sla', $sla) }}" placeholder="Ej. 24 h"></label>
            </div>
            <label>Resumen del servicio<textarea name="summary" rows="2" maxlength="5000">{{ $value('summary', data_get($service->metadata, 'summary')) }}</textarea></label>
            <label>Condiciones<textarea name="conditions" rows="3" maxlength="5000">{{ $value('conditions', data_get($service->metadata, 'conditions')) }}</textarea></label>
          @elseif ($mode === 'contract')
            <label>Proveedor<input name="contract_provider" maxlength="180" value="{{ $value('contract_provider', data_get($service->metadata, 'contract_provider')) }}" placeholder="Nombre del proveedor"></label>
            <label>Vigencia del contrato
              <input name="contract_validity" maxlength="180" placeholder="Ej. 01/01/2026 al 31/12/2026"
                     value="{{ $value('contract_validity', data_get($service->metadata, 'contract_validity', $start && $end ? $start->format('d/m/Y').' al '.$end->format('d/m/Y') : '')) }}">
            </label>
          @endif

          @if ($mode !== 'units')
            <label>Contrato del servicio
              <small>{{ data_get($service->metadata, 'contract_filename') ?: 'Sin contrato PDF cargado' }}</small>
              <input name="contract_pdf" type="file" accept="application/pdf,.pdf" aria-label="Adjuntar contrato PDF">
              <small>PDF de hasta 10 MB. Deja el campo vacío para conservar el archivo actual.</small>
            </label>
          @endif

          @if ($mode === 'units')
            <div class="service-unit-picker">
              <label>Buscar unidad
                <input type="search" data-unit-search placeholder="Nombre, CLUES o ubicación" autocomplete="off">
              </label>
              <div class="service-unit-selection">
                <label><input type="checkbox" data-visible-units> Seleccionar visibles</label>
                <span aria-live="polite">Seleccionadas <strong data-unit-count>{{ count($selectedIds) }}</strong> de {{ $institution->medicalUnits->count() }}</span>
              </div>
              <div class="service-unit-options" data-unit-list>
                @foreach ($institution->medicalUnits as $unit)
                  @php
                    $location = collect([$unit->city ?: $unit->municipality, $unit->state ?: $unit->entity])->filter()->unique()->implode(', ');
                  @endphp
                  <label>
                    <input type="checkbox" name="unit_ids[]" value="{{ $unit->id }}" @checked(in_array($unit->id, $selectedIds))>
                    <span>{{ $unit->name }}<small>{{ $unit->clues ?: $unit->code ?: 'Sin CLUES' }} · {{ $location ?: 'Sin ubicación' }}</small></span>
                  </label>
                @endforeach
                <p data-no-matches hidden>{{ $institution->medicalUnits->isEmpty() ? 'Esta institución todavía no tiene unidades registradas.' : 'No hay unidades que coincidan con la búsqueda.' }}</p>
              </div>
            </div>
            <label class="service-terms-toggle">
              <input type="checkbox" name="apply_terms" value="1" data-apply-terms @checked($value('apply_terms'))>
              Aplicar condiciones a las unidades seleccionadas
            </label>
            <fieldset data-unit-terms @if (! $value('apply_terms')) hidden disabled @endif>
              <div class="service-dialog-grid">
                <label>Inicio<input name="starts_at" type="date" value="{{ $value('starts_at', $start?->format('Y-m-d')) }}"></label>
                <label>Fin<input name="ends_at" type="date" value="{{ $value('ends_at', $end?->format('Y-m-d')) }}"></label>
                <label>SLA<input name="sla" maxlength="120" value="{{ $value('sla', $unitSla) }}" placeholder="Ej. 24 h"></label>
                <label>Estatus
                  <select name="status">
                    <option value="active">Activo</option>
                    <option value="inactive" @selected($value('status') === 'inactive')>Inactivo</option>
                  </select>
                </label>
              </div>
              <label>Condiciones particulares<textarea name="conditions" rows="3" maxlength="5000">{{ $value('conditions', data_get($activeContracts->first()?->metadata, 'conditions')) }}</textarea></label>
            </fieldset>
          @endif
        </div>
        <footer>
          <button type="button" data-service-close>Cancelar</button>
          <button type="submit" class="is-primary">Guardar cambios</button>
        </footer>
      </form>
    </dialog>
  @endforeach
@endforeach
