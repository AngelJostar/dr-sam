@php
  $sectionKey = $institutionCatalogUi['key'];
  $isUnits = $sectionKey === 'units';
  $filterCounts = $institutionCatalogUi['counts'];
  $total = $institutionCatalogUi['count'];
  $unitIcons = [
    'all' => 'M2 22h20M4 22V9h5m7 13V3H9v19m7-15h4v15M12 7h1m-1 4h1m-1 4h1M7 13v1m0 3v1',
    'active' => 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM8 12l3 3 6-6',
    'maintenance' => 'M21 5.5a6 6 0 0 1-7.7 7.8L6 20.6a2.2 2.2 0 0 1-3.1-3.1l7.3-7.3A6 6 0 0 1 18 2.5L14 6.4l3 3Z',
    'inactive' => 'M8 5v14M16 5v14',
  ];
@endphp

<div class="institution-catalog-header"
     data-institution-catalog-shell="{{ $sectionKey }}"
     data-institution-catalog-singular="{{ $institutionCatalogUi['singular'] }}"
     data-institution-catalog-plural="{{ $institutionCatalogUi['plural'] }}">
  @include('institution._heading', [
    'heading' => $institutionCatalogUi['title'],
    'description' => $institutionCatalogUi['description'] ?? null,
  ])

  <div @class(['institution-unit-cards' => $isUnits, 'institution-pills' => ! $isUnits])
       role="group" aria-label="Filtrar por estatus">
    @foreach ($institutionCatalogUi['filters'] as $value => $label)
      <button type="button" data-institution-toolbar-filter="{{ $value }}"
              aria-pressed="{{ $value === 'all' ? 'true' : 'false' }}">
        <span>{{ $label }}</span>
        @if ($isUnits)
          <b>{{ $value === 'all' ? $total : $filterCounts[$value] }}</b>
          <span class="institution-card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="{{ $unitIcons[$value] }}"/></svg>
          </span>
        @elseif (isset($filterCounts[$value]))
          <b>{{ $filterCounts[$value] }}</b>
        @endif
      </button>
    @endforeach
  </div>

  @if ($isUnits)
    <div class="institution-pills institution-unit-types" role="group" aria-label="Filtrar por nivel de atención">
      @foreach ($institutionCatalogUi['groups'] as $value => $label)
        <button type="button" data-institution-carousel-filter="{{ $value }}"
                aria-pressed="{{ $value === 'all' ? 'true' : 'false' }}">{{ $label }}</button>
      @endforeach
    </div>
  @endif

  <div class="institution-list-heading">
    @if ($isUnits)
      <h2>Unidades registradas</h2>
    @endif
    <span @class(['sr-only' => $isUnits]) data-institution-visible-summary aria-live="polite" aria-atomic="true">
      {{ $total }} {{ $total === 1 ? $institutionCatalogUi['singular'] : $institutionCatalogUi['plural'] }}
    </span>
    @if ($sectionKey === 'subunits')
      <label class="institution-unit-selector">
        <span class="sr-only">Unidad</span>
        <select data-subunit-unit-filter>
          <option value="all">Todas las unidades</option>
          @foreach ($subunitUnitOptions as $unit)
            <option value="{{ $subunitUnitKey($unit) }}">
              {{ $unit->name }}{{ $unit->clues ? ' - '.$unit->clues : '' }}
            </option>
          @endforeach
        </select>
      </label>
    @endif
    <label class="institution-catalog-search">
      <span class="sr-only">{{ $institutionCatalogUi['search'] }}</span>
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7"/><path d="m20 20-4.5-4.5"/></svg>
      <input type="search" data-institution-catalog-search placeholder="{{ $institutionCatalogUi['search'] }}">
    </label>
  </div>
</div>

@push('scripts')
  <script>
    (() => {
      const root = document.querySelector('[data-institution-catalog-shell]');
      const section = root.dataset.institutionCatalogShell;
      const rows = [...document.querySelectorAll(`[data-institution-catalog-row="${section}"]`)];
      const search = root.querySelector('[data-institution-catalog-search]');
      const summary = root.querySelector('[data-institution-visible-summary]');
      const empty = document.querySelector('[data-unit-empty]');
      const normalize = value => value.trim().toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
      const applyFilters = () => {
        const term = normalize(search.value);
        const status = root.querySelector('[data-institution-toolbar-filter][aria-pressed="true"]').dataset.institutionToolbarFilter;
        const group = root.querySelector('[data-institution-carousel-filter][aria-pressed="true"]')?.dataset.institutionCarouselFilter ?? 'all';
        let visible = 0;
        rows.forEach(row => {
          const data = row.dataset;
          row.hidden = data.institutionLocalMatch === 'false'
            || (status !== 'all' && status !== data.institutionCatalogStatus)
            || (group !== 'all' && ! (data.institutionCatalogGroups ?? '').split(' ').includes(group))
            || (term !== '' && ! normalize(data.institutionCatalogSearch || row.textContent).includes(term));
          if (!row.hidden && !row.classList.contains('drsam-table-filter-hidden')) visible++;
        });
        const label = visible === 1 ? root.dataset.institutionCatalogSingular : root.dataset.institutionCatalogPlural;
        summary.textContent = `${visible} ${label}`;
        if (empty) empty.hidden = visible > 0;
        document.dispatchEvent(new CustomEvent('institution:catalog-applied', { detail: { section, visible } }));
      };

      root.querySelectorAll('[role="group"]').forEach(group => {
        const buttons = group.querySelectorAll('button');
        buttons.forEach(button => button.addEventListener('click', () => {
          buttons.forEach(other => other.setAttribute('aria-pressed', String(other === button)));
          applyFilters();
        }));
      });
      search.addEventListener('input', applyFilters);
      document.addEventListener('institution:catalog-local-filter', applyFilters);
      document.addEventListener('drsam:filtered', event => {
        if (rows.length && event.target.contains(rows[0])) applyFilters();
      });
      applyFilters();
    })();
  </script>
@endpush
