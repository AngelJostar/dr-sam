(() => {
  const collator = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });
  const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();

  document.querySelectorAll('[data-import-requests]').forEach(board => {
    const form = board.querySelector('[data-import-filters]');
    const tabs = [...board.querySelectorAll('[data-import-tab]')];
    const panel = board.querySelector('[role="tabpanel"]');
    const error = board.querySelector('[data-import-error]');
    const table = board.querySelector('[data-import-table]');
    const buttons = [...table.querySelectorAll('[data-import-sort]')];
    const tbody = table.tBodies[0];
    const rows = [...tbody.rows].map(el => {
      const values = {};
      buttons.forEach(button => {
        const cell = el.cells[button.closest('th').cellIndex];
        values[button.dataset.importSort] = cell.dataset.value ?? cell.dataset.drsamTableFilterValue ?? cell.textContent.trim();
      });
      return {
        el, values, group: el.dataset.group, date: el.dataset.date,
        priority: el.dataset.priority,
        search: normalize(values.folio + ' ' + values.patient),
      };
    });

    let active = 'all';
    function filter() {
      const { search, priority, responsible, from, to } = form.elements;
      const query = normalize(search.value);
      const inverted = from.value && to.value && from.value > to.value;
      error.hidden = !inverted;
      to.setAttribute('aria-invalid', inverted ? 'true' : 'false');
      const counts = { all: 0 };
      let visible = 0;
      for (const row of rows) {
        const match = !inverted && !row.el.classList.contains('drsam-table-filter-hidden')
          && row.search.includes(query)
          && (!priority.value || row.priority === priority.value)
          && (!responsible.value || row.values.responsible === responsible.value)
          && (!from.value || row.date >= from.value)
          && (!to.value || (row.date && row.date <= to.value));
        if (match) {
          counts.all++;
          counts[row.group] = (counts[row.group] || 0) + 1;
        }
        row.el.hidden = !match || (active !== 'all' && row.group !== active);
        if (!row.el.hidden) visible++;
      }
      tabs.forEach(tab => {
        tab.querySelector('[data-import-count]').textContent = counts[tab.dataset.importTab] || 0;
      });
      board.querySelector('[data-import-total]').textContent = visible;
      board.querySelector('[data-import-empty]').hidden = visible > 0 || !!inverted;
    }

    function activate(tab) {
      active = tab.dataset.importTab;
      panel.setAttribute('aria-labelledby', tab.id);
      tabs.forEach(item => {
        item.setAttribute('aria-selected', item === tab ? 'true' : 'false');
        item.tabIndex = item === tab ? 0 : -1;
      });
      filter();
    }

    tabs.forEach((tab, index) => {
      tab.addEventListener('click', () => activate(tab));
      tab.addEventListener('keydown', event => {
        const next = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: tabs.length - 1 }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        const target = tabs[(next + tabs.length) % tabs.length];
        target.focus();
        activate(target);
      });
    });

    function sort(button, descending) {
      const key = button.dataset.importSort;
      buttons.forEach(item => item.closest('th').removeAttribute('aria-sort'));
      button.closest('th').setAttribute('aria-sort', descending ? 'descending' : 'ascending');
      rows.sort((a, b) => {
        const left = a.values[key];
        const right = b.values[key];
        if (!left || !right) return Number(!left) - Number(!right);
        return (descending ? -1 : 1) * collator.compare(left, right);
      });
      tbody.replaceChildren(...rows.map(row => row.el));
    }
    buttons.forEach(button => button.addEventListener('click', () => {
      sort(button, button.closest('th').getAttribute('aria-sort') === 'ascending');
    }));
    form.addEventListener('submit', event => event.preventDefault());
    form.addEventListener('input', filter);
    table.addEventListener('drsam:filtered', filter);
    form.addEventListener('reset', () => requestAnimationFrame(() => {
      table.dispatchEvent(new Event('drsam:reset-filters'));
      sort(table.querySelector('[data-import-sort="date"]'), true);
      activate(tabs[0]);
    }));
    filter();

    const detail = board.querySelector('[data-import-detail]');
    const body = detail.querySelector('[data-import-body]');
    tbody.addEventListener('click', event => {
      const row = event.target.closest('[data-import-row]');
      if (!row || detail.open || (!event.target.closest('button') && !window.getSelection().isCollapsed)) return;
      row.querySelector('[data-import-open]').focus({ preventScroll: true });
      body.replaceChildren(row.querySelector('template').content.cloneNode(true));
      detail.showModal();
      detail.scrollTop = 0;
    });
    detail.querySelector('.imports-close').addEventListener('click', () => detail.close());
    detail.addEventListener('click', event => {
      if (event.target === detail && event.clientX < detail.getBoundingClientRect().left) detail.close();
    });
    detail.addEventListener('close', () => body.replaceChildren());
  });
})();
