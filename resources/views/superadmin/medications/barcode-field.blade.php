<div class="medication-barcode-field" data-barcode-field>
    <label for="{{ $barcodeFieldId }}">Código de barras numérico</label>
    <div class="medication-barcode-input-row">
        <input id="{{ $barcodeFieldId }}" name="barcode" value="{{ $barcodeValue ?? '' }}" inputmode="numeric" pattern="[0-9]{8,32}" minlength="8" maxlength="32" autocomplete="off" aria-describedby="{{ $barcodeFieldId }}-hint">
        <button type="button" class="medication-scan-button" data-open-barcode-scanner aria-haspopup="dialog" aria-controls="medication-barcode-scanner" aria-label="Escanear código de barras">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5M7 7v10m3-10v10m4-10v10m3-10v10"/></svg>
            Escanear
        </button>
    </div>
    <small id="{{ $barcodeFieldId }}-hint">Opcional. Entre 8 y 32 dígitos; conserva los ceros iniciales.</small>
    @include('superadmin.medications.barcode-preview')
</div>
