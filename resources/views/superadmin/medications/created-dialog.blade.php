@if(session('medication_created'))
<dialog id="medication-created-dialog" class="medication-identifiers-dialog" aria-labelledby="medication-created-title" aria-describedby="medication-created-message">
    <header>
        <h2 id="medication-created-title">Producto guardado</h2>
        <button type="button" data-close-medication-created aria-label="Cerrar confirmación" autofocus>×</button>
    </header>
    <p id="medication-created-message" class="medication-confirmation-content">{{ session('medication_created') }}</p>
</dialog>
@endif
