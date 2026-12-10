<dialog id="medication-barcode-scanner" class="medication-identifiers-dialog medication-barcode-scanner" aria-labelledby="medication-barcode-scanner-title" aria-describedby="medication-barcode-scanner-help" data-barcode-preview-url="{{ route('superadmin.medications.barcode-preview') }}">
    <header>
        <div><h2 id="medication-barcode-scanner-title">Escanear</h2><p>Código de barras del producto</p></div>
        <button type="button" data-close-barcode-scanner aria-label="Cerrar escáner">×</button>
    </header>
    <div class="medication-scanner-content">
        <p id="medication-barcode-scanner-help">Conecta el lector en modo teclado (HID), apunta al código de barras y presiona el gatillo.</p>
        <label for="medication-scanner-input">Código escaneado</label>
        <input id="medication-scanner-input" type="text" inputmode="numeric" autocomplete="off" spellcheck="false" autofocus aria-describedby="medication-scanner-status">
        <p id="medication-scanner-status" class="medication-scanner-status" role="status" aria-live="polite">Esperando lectura…</p>
        @include('superadmin.medications.barcode-preview')
        <small>Al terminar la lectura, el lector puede enviar Enter. También puedes pulsar «Usar código» para confirmar. El producto se guarda desde su formulario.</small>
    </div>
    <footer><button type="button" data-close-barcode-scanner>Cancelar</button><button type="button" data-use-scanned-barcode disabled>Usar código</button></footer>
</dialog>
