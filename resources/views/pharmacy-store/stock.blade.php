@push('scripts')
<script src="{{ asset('js/pharmacy-stock.js') }}?v={{ filemtime(public_path('js/pharmacy-stock.js')) }}" defer></script>
@endpush
<section class="superadmin-native-catalog-card pharmacy-stock">
    <header class="superadmin-native-section-heading">
        <div><h2>Existencias</h2><p>Consulta el inventario de las farmacias y almacenes registrados.</p></div>
        <a href="{{ request()->fullUrl() }}">Actualizar</a>
    </header>
    <form method="GET" action="{{ route('superadmin.digital-pharmacy') }}" class="pharmacy-stock-filters" data-stock-filters>
        <input type="hidden" name="section" value="inventory">
        <label>Farmacia/Almacén
            <select name="provider_id" data-stock-provider>
                <option value="">Selecciona una farmacia o almacén</option>
                @foreach($stockProviders as $provider)
                <option value="{{ $provider->id }}" @selected($stockProvider?->id === $provider->id)>{{ $provider->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Sucursal
            <select name="branch_id" data-stock-branch @disabled(!$stockProvider)>
                <option value="">Todas las sucursales</option>
                @foreach($stockBranches as $branch)
                <option value="{{ $branch['id'] }}" @selected((string)($stockFilters['branch_id'] ?? '') === (string)$branch['id'])>{{ $branch['name'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="pharmacy-stock-search">Buscar producto<input type="search" name="stock_search" value="{{ $stockFilters['stock_search'] ?? '' }}" placeholder="SKU, código de barras, CNIS o producto" maxlength="160"></label>
        <button type="submit">Consultar</button>
        <a href="{{ route('superadmin.digital-pharmacy', ['section' => 'inventory']) }}">Limpiar</a>
    </form>
    @if($stockProvider)
    <div class="pharmacy-stock-summary" aria-label="Resumen de existencias">
        <div><strong>{{ number_format($stockTotals->total_stock) }}</strong><span>Unidades registradas</span></div>
        <div><strong>{{ number_format($stockTotals->published_stock) }}</strong><span>Unidades publicadas</span></div>
        <div><strong>{{ number_format($stockTotals->products) }}</strong><span>Productos con inventario</span></div>
        <div><strong>{{ number_format($stockTotals->branches) }}</strong><span>Sucursales con registros</span></div>
    </div>
    <p class="pharmacy-stock-scope"><strong>{{ $stockProvider->name }}</strong> · {{ filled($stockFilters['branch_id'] ?? null) ? $stockLocation : 'Todas las sucursales' }}. Los totales corresponden a la farmacia y búsqueda seleccionadas.</p>
    @endif
    <div class="superadmin-native-catalog-scroll">
        <table class="superadmin-native-catalog-table" data-drsam-table-filter-empty>
            <thead><tr><th>SKU</th><th>Producto y presentación</th><th>Sucursal</th><th>Farmacia/Almacén</th><th>Existencias totales</th><th>Farmacia digital</th><th>Última actualización</th></tr></thead>
            <tbody>
            @forelse($stockRows as $row)
                <tr>
                    <td><code>{{ $row->catalogItem?->sku ?? $row->sku ?? 'Sin SKU' }}</code></td>
                    <td><strong>{{ $row->catalogItem?->name ?? $row->name }}</strong><small>{{ $row->catalogItem?->presentation ?? $row->presentation }}</small></td>
                    <td>{{ $stockLocation }}</td>
                    <td>{{ $stockProvider->name }}</td>
                    <td class="pharmacy-stock-number">{{ number_format($row->stock) }}</td>
                    <td class="pharmacy-stock-number">{{ in_array($row->id, $stockPublishedIds, true) ? 'Visible' : 'No visible' }}</td>
                    <td>{{ $row->updated_at?->format('d/m/Y H:i') ?? 'Sin fecha' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="pharmacy-stock-empty-state">{{ !$stockProvider ? 'Selecciona una farmacia o almacén para consultar sus existencias.' : 'No hay productos registrados para los filtros seleccionados.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <footer class="pharmacy-stock-footer">
        <span>{{ $stockRows->total() }} registros · 250 por página · Página {{ $stockRows->currentPage() }} de {{ $stockRows->lastPage() }}</span>
        <nav aria-label="Paginación de existencias">
            @if($stockRows->previousPageUrl())<a href="{{ $stockRows->previousPageUrl() }}">Anterior</a>@endif
            @if($stockRows->nextPageUrl())<a href="{{ $stockRows->nextPageUrl() }}">Siguiente</a>@endif
        </nav>
    </footer>
    <p class="pharmacy-stock-scope">Se muestran las existencias que cada farmacia registra en su catálogo. Actualmente cada cuenta tiene una ubicación; si no tiene dirección registrada, aparece como «Sin sucursal asignada».</p>
</section>
