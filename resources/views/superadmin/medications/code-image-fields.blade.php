@foreach(['qr' => 'código QR', 'barcode' => 'código de barras'] as $kind => $label)
    <label>Imagen del {{ $label }}
        <input type="file" name="{{ $kind }}_image" accept="image/png,image/jpeg,image/webp" data-code-image-input="{{ $kind }}">
        <small>Opcional. PNG, JPG o WebP, hasta 5 MB y 4096 × 4096 px.{{ $editing ? ' Deja vacío para conservar la imagen guardada.' : '' }}</small>
        <img data-code-image-preview="{{ $kind }}" class="medication-code-preview" alt="Vista previa del {{ $label }}" hidden>
    </label>
@endforeach
<p class="medication-editor-hint medication-field-wide">Las imágenes se guardan tal como las adjuntes; su contenido no se captura automáticamente.{{ $errors->any() ? ' Si habías seleccionado archivos, vuelve a adjuntarlos.' : '' }}</p>
