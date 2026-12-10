@push('scripts')
<script src="{{ asset('js/medication-cnis-search.js') }}?v={{ filemtime(public_path('js/medication-cnis-search.js')) }}" defer></script>
@endpush
<dialog id="medication-cnis-search" class="medication-identifiers-dialog medication-cnis-search" aria-labelledby="cnis-search-title" data-search-url="{{ route('superadmin.medications.cnis-search') }}">
    <header><div><h2 id="cnis-search-title">Buscar clave CNIS</h2><p data-cnis-query></p></div><button type="button" data-close-cnis-search aria-label="Cerrar búsqueda CNIS">×</button></header>
    <div class="medication-cnis-content">
        <p>La búsqueda parte del nombre genérico y muestra posibles coincidencias, otras presentaciones y productos relacionados de fuentes oficiales. Compara sus semejanzas y diferencias antes de seleccionar la clave CNIS.</p>
        <p data-cnis-status role="status" aria-live="polite"></p>
        <div data-cnis-results aria-busy="false"></div>
    </div>
    <footer><button type="button" data-retry-cnis-search hidden>Buscar de nuevo</button><button type="button" data-close-cnis-search>Cerrar</button></footer>
</dialog>
