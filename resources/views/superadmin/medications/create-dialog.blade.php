<dialog id="new-medication-dialog" class="medication-identifiers-dialog medication-create-dialog" aria-labelledby="new-medication-title" data-has-errors="{{ $errors->newMedication->any() ? 'true' : 'false' }}">
    <header><div><h2 id="new-medication-title">Agregar producto</h2><p>Nuevo producto del catálogo universal</p></div><button type="button" data-close-new-medication aria-label="Cerrar">×</button></header>
    <form method="POST" action="{{ route('superadmin.medications.store') }}" enctype="multipart/form-data" data-new-medication-form>
        @csrf
        <input type="hidden" name="catalog_context" value="{{ $pharmacyCatalog ? 'pharmacy' : 'medications' }}">
        @if($errors->newMedication->any())<div role="alert" class="medication-field-wide">@foreach($errors->newMedication->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <div class="medication-auto-sku medication-field-wide"><strong>SKU automático</strong><span>Se asignará el siguiente número consecutivo al guardar. Formato: 100000001.</span></div>
        <fieldset class="medication-product-type medication-field-wide">
            <legend>Tipo de producto</legend>
            <div class="medication-type-switch">
                <label><input type="radio" name="product_type" value="medicine" @checked(old('product_type', 'medicine') !== 'supply')><span>Medicamento</span></label>
                <label><input type="radio" name="product_type" value="supply" @checked(old('product_type') === 'supply')><span>Insumo</span></label>
            </div>
        </fieldset>
        <label><span data-product-name-label>Nombre del medicamento *</span><input name="name" value="{{ old('name') }}" maxlength="255" required></label>
        <label>Nombre genérico<input name="generic_name" value="{{ old('generic_name') }}" maxlength="255"></label>
        <div class="medication-barcode-field">
            <label for="new-medication-cnis">Clave CNIS</label>
            <div class="medication-barcode-input-row">
                <input id="new-medication-cnis" name="cnis" value="{{ old('cnis') }}" placeholder="010.000.0000.00" pattern="[0-9]{3}\.[0-9]{3}\.[0-9]{4}\.[0-9]{2}" maxlength="15">
                <button type="button" class="medication-scan-button" data-open-cnis-search aria-haspopup="dialog">Buscar</button>
            </div>
        </div>
        <label>Presentación *<input name="presentation" value="{{ old('presentation') }}" placeholder="Ej. Tabletas, envase con 10" maxlength="255" required></label>
        <label class="medication-field-wide">Descripción *<textarea name="description" maxlength="6000" rows="3" required>{{ old('description') }}</textarea></label>
        <label><span data-product-group-label>Grupo terapéutico</span><input name="therapeutic_group" value="{{ old('therapeutic_group') }}" maxlength="255"></label>
        <label>Denominación distintiva<input name="distinctive_name" value="{{ old('distinctive_name') }}" maxlength="255"></label>
        <fieldset class="medication-code-fields medication-field-wide">
            <legend>Código QR y código de barras</legend>
            @include('superadmin.medications.barcode-field', ['barcodeFieldId' => 'new-medication-barcode', 'barcodeValue' => old('barcode')])
            <label>Origen del código<select name="barcode_type"><option value="commercial" @selected(old('barcode_type', 'commercial') === 'commercial')>Comercial del fabricante</option><option value="internal" @selected(old('barcode_type') === 'internal')>Interno de Klini · demo</option></select></label>
            <label class="medication-field-wide">Código QR (contenido o enlace)<input name="qr_code" value="{{ old('qr_code') }}" maxlength="2048" placeholder="Pega el texto o enlace que contiene el QR"><small>Opcional. Se guarda como referencia del producto.</small></label>
            @include('superadmin.medications.code-image-fields', ['editing' => false])
        </fieldset>
        <label>Catálogo institucional de<input name="catalog" value="{{ old('catalog') }}" maxlength="255" placeholder="Captura manual"></label>
        <label>Estatus<select name="status">@foreach(\App\Models\MedicationCatalogItem::STATUS_LABELS as $key => $label)<option value="{{ $key }}" @selected(old('status', 'active') === $key)>{{ $label }}</option>@endforeach</select></label>
        @foreach(['mobile_units' => 'Unidades móviles', 'basic_units' => 'Núcleos básicos', 'cessa' => 'CESSA'] as $key => $label)
        <label>{{ $label }}<select name="{{ $key }}"><option value="No especificado" @selected(old($key, 'No especificado') === 'No especificado')>No especificado</option><option value="Si" @selected(old($key) === 'Si')>Sí</option><option value="No" @selected(old($key) === 'No')>No</option></select></label>
        @endforeach
        <footer class="medication-field-wide"><button type="button" data-close-new-medication>Cancelar</button><button type="submit">Guardar producto</button></footer>
    </form>
</dialog>
@include('superadmin.medications.cnis-search-dialog')
