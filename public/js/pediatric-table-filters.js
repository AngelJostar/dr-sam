(() => {
    'use strict';

    const menu = document.querySelector('.icu-column-menu');
    const tree = menu.querySelector('.icu-filter-tree');
    const search = menu.querySelector('input[type=search]');
    const all = menu.querySelector('[data-select-all]');
    const apply = menu.querySelector('[data-apply]');
    const clear = menu.querySelector('[data-clear]');
    const message = menu.querySelector('[role=status]');
    const months = new Intl.DateTimeFormat('es-MX', {month: 'long'});
    const sort = new Intl.Collator('es', {numeric: true, sensitivity: 'base'});
    const datePattern = /^(\d{2})\/(\d{2})\/(\d{4})(?: \d{2}:\d{2})?$/;
    const normalize = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    let active;

    function compareValues(a, b) {
        if (!a || !b) return Number(!a) - Number(!b);
        const first = datePattern.exec(a);
        const second = datePattern.exec(b);
        if (!first || !second) return sort.compare(a, b);
        return second[3] - first[3] || first[2] - second[2] || sort.compare(a, b);
    }

    function cellValue(cell) {
        if (cell.hasAttribute('data-drsam-table-filter-value')) return cell.dataset.drsamTableFilterValue;
        const selects = [...cell.querySelectorAll('select')];
        if (selects.length) return selects.map(select => select.selectedOptions[0]?.text).join(' · ');
        const checkbox = cell.querySelector('input[type=checkbox]');
        if (checkbox) return checkbox.checked ? 'Seleccionada' : 'Sin seleccionar';
        return [...cell.childNodes].map(node => node.textContent).join(' ').replace(/\s+/g, ' ').trim().replace(/^—$/, '');
    }

    function option(text) {
        const label = document.createElement('label');
        const box = document.createElement('input');
        box.type = 'checkbox';
        label.append(box, text);
        return {label, box};
    }

    function group(parent, title) {
        const details = document.createElement('details');
        const summary = document.createElement('summary');
        const {label, box} = option(title);
        details.open = !!search.value;
        summary.append(label);
        details.append(summary);
        parent.append(details);
        box.addEventListener('change', () => select(details, box.checked));
        return details;
    }

    const leaves = root => [...root.querySelectorAll('input[data-leaf]')];

    function updateChecks() {
        const update = (box, container) => {
            const items = leaves(container);
            const count = items.filter(item => item.checked).length;
            box.indeterminate = count > 0 && count < items.length;
            box.checked = count > 0 && count === items.length;
        };
        tree.querySelectorAll('details').forEach(node => update(node.querySelector('summary input'), node));
        update(all, tree);
        apply.disabled = !tree.querySelector('[data-leaf]:checked');
    }

    function select(root, checked) {
        leaves(root).forEach(box => {
            box.checked = checked;
            active.changes.set(box.value, checked);
        });
        updateChecks();
    }

    function render() {
        tree.replaceChildren();
        const term = normalize(search.value);
        const years = new Map();
        const periods = new Map();
        for (const value of active.values) {
            const label = value || '(Vacías)';
            const date = datePattern.exec(value);
            const month = date ? months.format(new Date(2000, Number(date[2]) - 1, 1)) : '';
            if (!normalize(label + ' ' + month).includes(term)) continue;
            let parent = tree;
            if (date) {
                const year = date[3];
                const period = year + date[2];
                if (!years.has(year)) years.set(year, group(tree, year));
                if (!periods.has(period)) periods.set(period, group(years.get(year), month));
                parent = periods.get(period);
            }
            const item = option(label);
            item.box.dataset.leaf = '';
            item.box.value = value;
            item.box.checked = active.changes.get(value) ?? (!!term || !active.selected || active.selected.has(value));
            item.box.addEventListener('change', () => {
                active.changes.set(value, item.box.checked);
                updateChecks();
            });
            parent.append(item.label);
        }
        all.disabled = !tree.childElementCount;
        message.hidden = !all.disabled;
        message.textContent = active.values.length ? 'Sin coincidencias.' : 'No hay valores disponibles.';
        updateChecks();
    }

    function open(button, name, values, selected, commit) {
        active = {button, values, selected, commit, changes: new Map()};
        button.setAttribute('aria-expanded', 'true');
        menu.querySelector('strong').textContent = 'Filtrar por ' + name;
        search.value = '';
        search.disabled = !values.length;
        clear.disabled = !selected;
        render();
        menu.showModal();
        const rect = button.getBoundingClientRect();
        const scale = Number(getComputedStyle(document.body).zoom) || 1;
        const width = window.innerWidth / scale;
        const height = window.innerHeight / scale;
        menu.style.left = Math.max(8, Math.min(rect.left / scale, width - menu.offsetWidth - 8)) + 'px';
        menu.style.top = Math.max(8, Math.min(rect.bottom / scale + 5, height - 365 - 8)) + 'px';
    }

    search.addEventListener('input', render);
    all.addEventListener('change', () => select(tree, all.checked));
    apply.addEventListener('click', () => {
        const picked = new Set(leaves(tree).filter(box => box.checked).map(box => box.value));
        active.commit(picked.size === active.values.length ? null : picked);
        menu.close();
    });
    clear.addEventListener('click', () => { active.commit(null); menu.close(); });
    menu.querySelector('[data-cancel]').addEventListener('click', () => menu.close());
    menu.addEventListener('close', () => active.button.setAttribute('aria-expanded', 'false'));
    menu.addEventListener('click', event => {
        if (event.target !== menu) return;
        const r = menu.getBoundingClientRect();
        if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) menu.close();
    });

    document.querySelectorAll('.icu main table, [data-icu-access-table]').forEach(table => {
        if (!table.tHead || !table.tBodies.length) return;
        const rows = () => [...table.tBodies[0].rows].filter(row => row.cells.length > 1);
        const filters = new Map();
        const summary = document.createElement('div');
        summary.className = 'icu-filter-summary';
        summary.hidden = true;
        const count = document.createElement('span');
        count.setAttribute('aria-live', 'polite');
        const reset = document.createElement('button');
        reset.type = 'button';
        reset.textContent = 'Quitar filtros de columna';
        summary.append(count, reset);
        table.parentElement.before(summary);

        function refresh() {
            let total = 0;
            const currentRows = rows();
            for (const row of currentRows) {
                const hide = [...filters].some(([index, set]) => !set.has(cellValue(row.cells[index])));
                row.classList.toggle('drsam-table-filter-hidden', hide);
                // Keep hidden orders out of the reconciliation and restore them with the row.
                const order = row.querySelector('[form="new-statement"]');
                if (order) order.disabled = hide;
                if (!hide) total++;
            }
            buttons.forEach((button, index) => button.setAttribute('aria-pressed', String(filters.has(index))));
            summary.hidden = !filters.size;
            count.textContent = total + ' de ' + currentRows.length + ' registros en esta página';
        }

        const buttons = [...table.tHead.rows[0].cells].map((cell, index) => {
            const name = cell.textContent.trim();
            const wrapper = document.createElement('span');
            wrapper.className = 'drsam-table-filter-head';
            const text = document.createElement('span');
            text.className = 'drsam-table-filter-label';
            text.append(...cell.childNodes);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'drsam-table-filter-button';
            button.setAttribute('aria-label', 'Filtrar ' + name);
            button.setAttribute('aria-haspopup', 'dialog');
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-pressed', 'false');
            button.addEventListener('click', () => {
                const values = [...new Set(rows().map(row => cellValue(row.cells[index])))];
                values.sort(compareValues);
                open(button, name, values, filters.get(index), selection => {
                    if (selection) filters.set(index, selection);
                    else filters.delete(index);
                    refresh();
                });
            });
            wrapper.append(text, button);
            cell.append(wrapper);
            return button;
        });
        table.addEventListener('change', event => {
            if (event.target.matches('input[form="new-statement"]') && filters.has(event.target.closest('td').cellIndex)) {
                refresh();
            }
        });
        reset.addEventListener('click', () => { filters.clear(); refresh(); });
        table.addEventListener('icu:rows-updated', refresh);
    });
})();
