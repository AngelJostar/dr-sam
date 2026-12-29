@php
  $unitValue = static function ($key, $default = '') use ($retryCatalogDialog) {
    $value = $retryCatalogDialog ? old($key, $default) : $default;
    return is_scalar($value) ? $value : $default;
  };
  $billing = $institution->billingDetails();
  $days = ['mon'=>'Lun', 'tue'=>'Mar', 'wed'=>'Mié', 'thu'=>'Jue', 'fri'=>'Vie', 'sat'=>'Sáb', 'sun'=>'Dom'];
  $operatingDays = $retryCatalogDialog ? (array) old('operating_days', []) : array_keys($days);
  $unitEntityOptions = [
    'Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas', 'Chihuahua',
    'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México', 'Guanajuato', 'Guerrero',
    'Hidalgo', 'Jalisco', 'Michoacán', 'Morelos', 'Nayarit', 'Nuevo León', 'Oaxaca', 'Puebla',
    'Querétaro', 'Quintana Roo', 'San Luis Potosí', 'Sinaloa', 'Sonora', 'Tabasco', 'Tamaulipas',
    'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas',
  ];
  $unitMunicipalityOptions = $institution->medicalUnits
    ->map(fn ($unit) => $unit->municipality ?? $unit->city)
    ->filter()
    ->unique()
    ->sort()
    ->values();
@endphp

<section class="institution-unit-form-section" aria-labelledby="unit-general-title">
  <header class="institution-unit-form-section-header">
    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 21h18M5 21V5h14v16M9 10h6M12 7v6M10 21v-5h4v5"/></svg></span>
    <h3 id="unit-general-title">Datos generales</h3>
  </header>
  <div class="institution-unit-form-grid">
    <label>Nombre oficial del hospital *
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M6 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M9 7h2M13 7h2M9 11h2M13 11h2M10 21v-5h4v5"/></svg>
        <input name="name" value="{{ $unitValue('name') }}" placeholder="Nombre de la unidad" autocomplete="organization" required>
      </span>
    </label>
    <label>Nombre corto
      <input name="short_name" value="{{ $unitValue('short_name') }}" maxlength="120">
    </label>
    <label>Clave interna
      <input name="code" value="{{ $unitValue('code') }}" maxlength="120">
    </label>
    <label>Tipo de unidad *
      <input name="type" value="{{ $unitValue('type') }}" maxlength="120" list="unit-type-options" placeholder="Selecciona o escribe un tipo" required>
    </label>
    <label>Nivel de atención *
      <span class="institution-unit-field-control has-indicator">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
        <input name="care_level" list="unit-care-level-options" value="{{ $unitValue('care_level') }}" placeholder="Selecciona el nivel de atención" required>
        <svg class="institution-unit-field-indicator" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
      </span>
    </label>
    <label>Tipología *
      <span class="institution-unit-field-control has-indicator">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h6M9 14h6M10 21v-3h4v3"/></svg>
        <input name="typology" list="unit-typology-options" value="{{ $unitValue('typology') }}" placeholder="Selecciona la tipología" required>
        <svg class="institution-unit-field-indicator" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
      </span>
    </label>
    <label>CLUES *
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5v14M7 5v14M11 5v14M15 5v14M21 5v14M18 5v14"/></svg>
        <input name="clues" value="{{ $unitValue('clues') }}" placeholder="Ingresa la CLUES" autocomplete="off" required>
      </span>
    </label>
    <label>Estatus
      <select name="status">
        <option value="active">Activo</option>
        <option value="inactive" @selected($unitValue('status') === 'inactive')>Inactivo</option>
      </select>
    </label>
    <label class="is-wide">Texto libre
      <textarea name="notes" rows="2" maxlength="2000" placeholder="Información adicional del hospital">{{ $unitValue('notes') }}</textarea>
    </label>
  </div>
</section>

<section class="institution-unit-form-section" aria-labelledby="unit-tax-title">
  <header class="institution-unit-form-section-header">
    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM9 8h6M9 13h6"/></svg></span>
    <h3 id="unit-tax-title">Datos fiscales del hospital</h3>
  </header>
  <label class="unit-option unit-use-tax">
    <input type="checkbox" name="use_institution_tax_data" value="1" @checked($unitValue('use_institution_tax_data')) @disabled(empty($billing))>
    Usar los datos fiscales de la institución
  </label>
  <div class="institution-unit-form-grid">
    @foreach ([
      'legal_name' => ['Razón social', 'text', 180], 'rfc' => ['RFC', 'text', 13],
      'tax_regime' => ['Régimen fiscal', 'text', 120], 'cfdi_use' => ['Uso CFDI', 'text', 120],
      'billing_email' => ['Correo de facturación', 'email', 180], 'billing_phone' => ['Teléfono de facturación', 'tel', 50],
    ] as $key => [$label, $inputType, $length])
      <label>{{ $label }}
        <input type="{{ $inputType }}" name="{{ $key }}" maxlength="{{ $length }}" value="{{ $unitValue($key) }}"
               @isset($billing[$key]) data-institution-value="{{ $billing[$key] }}" @endisset>
      </label>
    @endforeach
  </div>
</section>

<section class="institution-unit-form-section" aria-labelledby="unit-location-title">
  <header class="institution-unit-form-section-header">
    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 0-6 0 3 3 0 1 0 6 0"/></svg></span>
    <h3 id="unit-location-title">Ubicación</h3>
  </header>
  <div class="institution-unit-form-grid">
    <label>Entidad *
      <span class="institution-unit-field-control has-indicator">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3Z"/><path d="M9 3v15M15 6v15"/></svg>
        <input name="entity" list="unit-entity-options" value="{{ $unitValue('entity') }}" placeholder="Selecciona una entidad" autocomplete="address-level1" required>
        <svg class="institution-unit-field-indicator" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
      </span>
    </label>
    <label>Municipio *
      <span class="institution-unit-field-control has-indicator">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2"/></svg>
        <input name="municipality" list="unit-municipality-options" value="{{ $unitValue('municipality') }}" placeholder="Selecciona un municipio" autocomplete="address-level2" required>
        <svg class="institution-unit-field-indicator" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
      </span>
    </label>
    <label>Enlace de Google Maps
      <input name="maps_url" value="{{ $unitValue('maps_url') }}" maxlength="2048" type="url" placeholder="https://maps.google.com/…">
    </label>
    <label class="is-wide">Dirección completa *
      <span class="institution-unit-field-control is-textarea">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 9-8 9 8"/><path d="M5 10v11h14V10M9 21v-6h6v6"/></svg>
        <textarea name="address" rows="2" maxlength="500" placeholder="Ingresa el domicilio completo de la unidad" autocomplete="street-address" data-unit-address required>{{ $unitValue('address') }}</textarea>
        <small><span data-unit-address-count>0</span>/500</small>
      </span>
    </label>
    <label>Latitud
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2"/></svg>
        <input name="latitude" type="number" step="any" min="-90" max="90" value="{{ $unitValue('latitude') }}" placeholder="Ej. 19.432608">
      </span>
    </label>
    <label>Longitud
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2"/></svg>
        <input name="longitude" type="number" step="any" min="-180" max="180" value="{{ $unitValue('longitude') }}" placeholder="Ej. -99.133209">
      </span>
    </label>
    <label>Camas *
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 20v-8M22 20v-5a3 3 0 0 0-3-3H2v5h20M6 12V7h5a3 3 0 0 1 3 3v2"/></svg>
        <input name="beds" type="number" min="0" max="100000" value="{{ $unitValue('beds', 0) }}" required>
      </span>
    </label>
    <label>Partida
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
        <input name="partida" value="{{ $unitValue('partida') }}" placeholder="Ingresa la partida">
      </span>
    </label>
    <label>Subpartida
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
        <input name="subpartida" value="{{ $unitValue('subpartida') }}" placeholder="Ingresa la subpartida">
      </span>
    </label>
  </div>
</section>

<section class="institution-unit-form-section" aria-labelledby="unit-contact-title">
  <header class="institution-unit-form-section-header">
    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20 21a8 8 0 0 0-16 0M16 7a4 4 0 1 0-8 0 4 4 0 0 0 8 0"/></svg></span>
    <h3 id="unit-contact-title">Contacto y operación</h3>
  </header>
  <div class="institution-unit-form-grid">
    <label>Responsable del hospital
      <input name="contact" value="{{ $unitValue('contact') }}" maxlength="160">
    </label>
    <label>Cargo
      <input name="contact_position" value="{{ $unitValue('contact_position') }}" maxlength="120">
    </label>
    <label>Teléfono
      <input name="phone" value="{{ $unitValue('phone') }}" maxlength="50" type="tel">
    </label>
    <label>Correo electrónico
      <input name="email" value="{{ $unitValue('email') }}" maxlength="180" type="email">
    </label>
    <label>Horario de recepción
      <input name="reception_hours" value="{{ $unitValue('reception_hours', '24/7') }}" maxlength="120" placeholder="Ej. 08:00 a 18:00">
    </label>
    <fieldset class="unit-days">
      <legend>Días de operación</legend>
      @foreach ($days as $key => $day)
        <label class="unit-option"><input type="checkbox" name="operating_days[]" value="{{ $key }}" @checked(in_array($key, $operatingDays, true))>{{ $day }}</label>
      @endforeach
    </fieldset>
  </div>
</section>

@if ($canAssignUnitServices)
<section class="institution-unit-form-section" aria-labelledby="unit-services-title">
  <header class="institution-unit-form-section-header">
    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg></span>
    <h3 id="unit-services-title">Servicios integrales habilitados</h3>
  </header>
  <div class="unit-service-selection">
    <div>
      <strong data-services-count aria-live="polite">Sin servicios seleccionados</strong>
      <div data-services-summary></div>
    </div>
    <button type="button" class="unit-form-action" aria-haspopup="dialog" aria-controls="institution-unit-services-dialog" data-choose-services>Seleccionar servicios</button>
  </div>
</section>
@endif

<section class="institution-unit-form-section" aria-labelledby="unit-access-title">
  <header class="institution-unit-form-section-header">
    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 10h16v11H4zM8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></span>
    <h3 id="unit-access-title">Acceso al sistema</h3>
    <button type="button" class="unit-form-action" data-propose-access>Proponer acceso</button>
  </header>
  <div class="institution-unit-form-grid">
    <label>Usuario de unidad *
      <span class="institution-unit-field-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/></svg>
        <input name="unit_username" value="{{ $unitValue('unit_username') }}" maxlength="80" placeholder="Ej. unidad.hospital" autocomplete="username" required>
      </span>
    </label>
    <label>Contraseña de unidad *
      <span class="institution-unit-field-control has-action">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect width="16" height="12" x="4" y="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        <input id="institution-unit-password" name="unit_password" type="password" minlength="6" maxlength="255" placeholder="Mínimo 6 caracteres" autocomplete="new-password" required>
        <button type="button" data-unit-password-toggle aria-label="Mostrar contraseña" aria-controls="institution-unit-password" aria-pressed="false" title="Mostrar contraseña">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      </span>
    </label>
  </div>
</section>

<datalist id="unit-type-options"><option value="Hospital"><option value="Hospital General"><option value="Hospital de Especialidades"><option value="Hospital Comunitario"></datalist>
<datalist id="unit-entity-options">@foreach ($unitEntityOptions as $entity)<option value="{{ $entity }}">@endforeach</datalist>
<datalist id="unit-municipality-options">@foreach ($unitMunicipalityOptions as $municipality)<option value="{{ $municipality }}">@endforeach</datalist>
<datalist id="unit-care-level-options"><option value="Primer Nivel"><option value="Segundo Nivel"><option value="Tercer Nivel"><option value="Alta Especialidad"></datalist>
<datalist id="unit-typology-options"><option value="Centro de Salud"><option value="Clínica"><option value="Hospital Comunitario"><option value="Hospital General"><option value="Hospital de Especialidades"><option value="Unidad de Medicina Familiar"></datalist>
