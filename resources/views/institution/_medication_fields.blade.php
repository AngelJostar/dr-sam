@php
  $value = fn ($key, $default = '') => $retryCatalogDialog ? old($key, $default) : $default;
@endphp
<input type="hidden" name="_method" value="PATCH" @disabled(! $editingMedication)>
<input type="hidden" name="form_mode" value="{{ $editingMedication ? 'edit' : 'create' }}">
<input type="hidden" name="medication_id" value="{{ $editingMedication?->id }}">

<div class="institution-medication-fields">
  <label>Clave (CNIS)
    <input name="cnis" value="{{ $value('cnis') }}" placeholder="Ej. 010.000.0104.00" maxlength="120" required>
  </label>
  <label>Grupo
    <input name="therapeutic_group" value="{{ $value('therapeutic_group') }}" placeholder="Ej. Analgesia" maxlength="255" required>
  </label>
  <label class="is-wide">Nombre del medicamento o insumo
    <input name="name" value="{{ $value('name') }}" maxlength="255" required>
  </label>
  <label class="is-wide">Descripción
    <textarea name="description" rows="3" maxlength="3000" required>{{ $value('description') }}</textarea>
  </label>
  @foreach (['mobile_units' => 'Unidades móviles', 'basic_units' => 'Núcleos básicos', 'cessa' => 'CESSA'] as $field => $label)
    <label>{{ $label }}
      <select name="{{ $field }}" required>
        <option value="undefined" @selected($value($field, 'undefined') === 'undefined')>Sin definir</option>
        <option value="yes" @selected($value($field) === 'yes')>Sí</option>
        <option value="no" @selected($value($field) === 'no')>No</option>
      </select>
    </label>
  @endforeach
  <label>Estatus
    <select name="status" required>
      <option value="active" @selected($value('status', 'active') === 'active')>Activo</option>
      <option value="inactive" @selected($value('status') === 'inactive')>Inactivo</option>
    </select>
  </label>
</div>
