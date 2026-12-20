(() => {
    const form = document.querySelector('[data-npt-quote]');
    if (!form) return;

    const find = key => form.querySelector(`[data-quote-${key}]`);
    const sections = [find('capture'), find('detail'), find('preview')];
    const normalized = value => String(value ?? '').trim().normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
    const catalog = JSON.parse(find('catalog').textContent);
    const byId = new Map(catalog.map(product => [String(product.id), product]));
    // Receta: medicamentos genéricos. Desglose: cualquier presentación del catálogo, como en MezclasPro.
    const medicines = new Map();
    for (const product of catalog) {
        const key = normalized(product.name);
        if (!medicines.has(key)) medicines.set(key, product.name);
    }
    const currency = new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN'});
    const unitPrice = new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN', minimumFractionDigits: 2, maximumFractionDigits: 4});
    const number = new Intl.NumberFormat('es-MX', {maximumFractionDigits: 4});
    const unit = value => value === 'ml' ? 'mL' : value;
    const units = new Set(catalog.map(product => product.unit));
    const quantityHeading = units.size > 1 ? 'Cantidad solicitada' : units.has('frasco') ? 'Cantidad de frascos' : 'Concentración disponible';
    const newRecipe = () => ({medicine: '', volume: ''});
    const newGroup = () => ({recipe: [newRecipe()], items: []});
    const groups = [newGroup()];
    const trash = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>';
    let step = 0, estimate = null, generation = 0, scheduled, submitting = false, navigating = false, ids = 0;

    function el(tag, text, cls) {
        const node = document.createElement(tag);
        if (text != null) node.textContent = text;
        if (cls) node.className = cls;
        return node;
    }

    function button(text, fn, disabled = false) {
        const result = el('button', text, 'ghost');
        result.type = 'button';
        result.disabled = disabled;
        result.addEventListener('click', fn);
        return result;
    }

    function iconButton(title, fn, disabled = false) {
        const result = el('button', null, 'npt-quote-icon');
        result.type = 'button'; result.title = title; result.disabled = disabled;
        result.setAttribute('aria-label', title);
        result.innerHTML = trash;
        result.addEventListener('click', fn);
        return result;
    }

    function quantity(value, whole = false) {
        const input = el('input');
        input.type = 'number'; input.inputMode = whole ? 'numeric' : 'decimal'; input.required = true;
        input.step = input.min = whole ? '1' : '0.0001'; input.max = '1000000'; input.value = value;
        return input;
    }

    function amountField(input, suffix) {
        const wrapper = el('div', null, 'npt-quote-qty');
        wrapper.append(input, el('span', suffix));
        return wrapper;
    }

    function cell(row, ...children) {
        const node = row.insertCell();
        // La etiqueta se muestra en pantallas angostas, donde el encabezado de la tabla se oculta.
        node.dataset.label = row.parentElement.parentElement.tHead?.rows[0]?.cells[node.cellIndex]?.textContent ?? '';
        node.append(...children);
        return node;
    }

    function gridTable(columns) {
        const table = el('table', null, 'npt-quote-grid');
        const header = table.createTHead().insertRow();
        columns.forEach(title => { const th = el('th', title); th.scope = 'col'; header.append(th); });
        return {table, body: table.createTBody()};
    }

    function quoteGroup(index, onRemove) {
        const group = el('fieldset', null, 'npt-quote-group');
        group.append(el('legend', `Mezcla ${index + 1}`));
        if (groups.length > 1) {
            const head = el('div', null, 'npt-quote-group-head');
            head.append(iconButton(`Eliminar mezcla ${index + 1}`, onRemove));
            group.append(head);
        }
        return group;
    }

    // Buscador con lista de resultados, igual que en MezclasPro.
    function autocomplete({label, placeholder, value = '', suggest, pick, type}) {
        const id = `npt-quote-results-${++ids}`;
        const wrap = el('div', null, 'qw-autocomplete');
        const holder = el('label', null, 'qw-search');
        const search = el('input');
        search.type = 'search'; search.placeholder = placeholder; search.autocomplete = 'off'; search.maxLength = 255; search.value = value;
        search.setAttribute('role', 'combobox'); search.setAttribute('aria-label', label); search.setAttribute('aria-autocomplete', 'list');
        search.setAttribute('aria-haspopup', 'listbox'); search.setAttribute('aria-expanded', 'false'); search.setAttribute('aria-controls', id);
        const results = el('div', null, 'qw-results'); results.hidden = true;
        const list = el('div'); list.id = id; list.setAttribute('role', 'listbox');
        const status = el('p', null, 'qw-result-status'); status.hidden = true; status.setAttribute('role', 'status');
        results.append(list, status); holder.append(search); wrap.append(holder, results);

        function close() {
            results.hidden = true;
            search.setAttribute('aria-expanded', 'false'); search.removeAttribute('aria-activedescendant');
        }

        function render() {
            close(); list.replaceChildren(); status.hidden = true;
            const term = normalized(search.value);
            if (document.activeElement !== search || !term) return;
            const matches = suggest(term).slice(0, 5);
            matches.forEach((match, index) => {
                const row = el('div', null, 'qw-result');
                row.id = `${id}-${index}`; row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', 'false'); row.setAttribute('aria-disabled', String(!!match.disabled));
                const title = el('div'); title.append(el('strong', match.title));
                if (match.subtitle) title.append(el('small', match.subtitle));
                row.append(title);
                if (match.price) row.append(el('span', match.price, 'qw-result-price'));
                row.addEventListener('mousedown', event => event.preventDefault());
                row.addEventListener('click', () => { if (!match.disabled) { close(); pick(match); } });
                list.append(row);
            });
            if (!matches.length) { status.textContent = 'Sin coincidencias.'; status.hidden = false; }
            results.hidden = false; search.setAttribute('aria-expanded', 'true');
        }

        search.addEventListener('input', () => { type?.(search.value); render(); });
        search.addEventListener('focus', render);
        search.addEventListener('blur', close);
        search.addEventListener('keydown', event => {
            if (event.isComposing) return;
            if (event.key === 'Escape' && !results.hidden) { event.preventDefault(); event.stopPropagation(); close(); return; }
            if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
            // Enter en el buscador elige una sugerencia; nunca envía la cotización.
            event.preventDefault();
            if (results.hidden) { if (event.key === 'Enter') return; render(); }
            const options = [...list.querySelectorAll('[role=option][aria-disabled=false]')];
            if (results.hidden || !options.length) return;
            const active = options.findIndex(option => option.id === search.getAttribute('aria-activedescendant'));
            if (event.key === 'Enter') { options[Math.max(active, 0)].click(); return; }
            const next = event.key === 'ArrowDown' ? (active + 1) % options.length : (active <= 0 ? options.length : active) - 1;
            list.querySelectorAll('[role=option]').forEach(option => option.setAttribute('aria-selected', String(option === options[next])));
            search.setAttribute('aria-activedescendant', options[next].id);
            options[next].scrollIntoView({block: 'nearest'});
        });

        return {wrap, search};
    }

    const totalRecipe = () => groups.reduce((count, group) => count + group.recipe.length, 0);
    const totalItems = () => groups.reduce((count, group) => count + group.items.length, 0);
    const recipeComplete = () => groups.every(group => group.recipe.length > 0
        && group.recipe.every(row => medicines.has(normalized(row.medicine)) && Number(row.volume) > 0 && Number(row.volume) <= 1000000)
        && new Set(group.recipe.map(row => normalized(row.medicine))).size === group.recipe.length);
    const itemsComplete = () => groups.every(group => group.items.length > 0);

    function syncNext() {
        find('next').disabled = step === 0 ? !recipeComplete() : step === 1 ? !itemsComplete() : false;
        form.querySelector('[data-add-quote-group]').disabled = groups.length >= 20 || totalRecipe() >= 100;
    }

    function groupBox(container, index) { return container.querySelectorAll(':scope > fieldset')[index]; }

    function removeGroup(index, rerender) {
        groups.splice(index, 1);
        rerender(); syncNext();
    }

    function renderRecipe() {
        find('groups').replaceChildren(...groups.map((group, index) => {
            const box = quoteGroup(index, () => { removeGroup(index, renderRecipe); form.querySelector('[data-add-quote-group]').focus(); });
            const {table, body} = gridTable(['Medicamento', 'Concentración (mL)', 'Eliminar']);
            group.recipe.forEach((row, rowIndex) => {
                const tr = body.insertRow();
                const volume = quantity(row.volume);
                volume.required = true; volume.placeholder = 'Capturar'; volume.setAttribute('aria-label', `Concentración del medicamento ${rowIndex + 1}, mezcla ${index + 1}, en mL`);
                volume.addEventListener('input', () => { row.volume = volume.value; syncNext(); });
                const medicine = autocomplete({
                    label: `Medicamento ${rowIndex + 1} de la receta, mezcla ${index + 1}`, placeholder: 'Buscar medicamento', value: row.medicine,
                    suggest: term => [...medicines.values()].filter(name => normalized(name).includes(term)).map(name => ({
                        title: name, disabled: group.recipe.some(other => other !== row && normalized(other.medicine) === normalized(name)),
                    })),
                    pick: option => { row.medicine = option.title; medicine.search.value = option.title; syncNext(); volume.focus(); },
                    type: text => { row.medicine = text; syncNext(); },
                });
                cell(tr, medicine.wrap);
                cell(tr, amountField(volume, 'mL'));
                cell(tr, iconButton(`Eliminar medicamento ${rowIndex + 1} de la receta, mezcla ${index + 1}`, () => {
                    group.recipe.splice(rowIndex, 1);
                    if (!group.recipe.length) group.recipe.push(newRecipe());
                    renderRecipe(); syncNext();
                    groupBox(find('groups'), index).querySelector('input[type=search]').focus();
                }));
            });
            const actions = el('div', null, 'npt-quote-actions');
            actions.append(button('+ Agregar medicamento', () => {
                group.recipe.push(newRecipe()); renderRecipe(); syncNext();
                [...groupBox(find('groups'), index).querySelectorAll('input[type=search]')].at(-1).focus();
            }, totalRecipe() >= 100));
            box.append(table, actions);
            return box;
        }));
        syncNext();
    }

    function renderItemRow(group, item, body, index) {
        const product = byId.get(item.presentation);
        const bottle = product.unit === 'frasco';
        const tr = body.insertRow();
        const name = el('div'); name.append(el('strong', product.name), el('small', [product.brand, product.presentation].filter(Boolean).join(' · ')));
        const input = quantity(item.quantity, bottle);
        input.setAttribute('aria-label', bottle ? `Cantidad de frascos de ${product.name}` : `Concentración de ${product.name} en mL`);
        input.addEventListener('input', () => { item.quantity = input.value; refresh(); });
        item.priceCell = el('span', `${unitPrice.format(product.unit_price)} / ${unit(product.unit)}`);
        item.amountCell = el('span', '—');
        cell(tr, name); cell(tr, amountField(input, bottle ? 'frascos' : 'mL')); cell(tr, item.priceCell); cell(tr, item.amountCell);
        cell(tr, iconButton(`Eliminar ${product.name}`, () => {
            group.items.splice(group.items.indexOf(item), 1);
            renderDetail(); refresh();
            groupBox(find('presentations'), index).querySelector('input[type=search]').focus();
        }));
    }

    function renderDetail() {
        find('presentations').replaceChildren(...groups.map((group, index) => {
            const box = quoteGroup(index, () => {
                removeGroup(index, () => { renderDetail(); refresh(); });
                form.querySelector('[data-add-quote-group-detail]').focus();
            });
            const summary = el('dl', null, 'npt-quote-recipe');
            group.recipe.forEach(row => {
                const pair = el('div'); pair.append(el('dt', row.medicine), el('dd', `${number.format(row.volume)} mL`)); summary.append(pair);
            });
            const {table, body} = gridTable(['Selección de presentación', quantityHeading, 'Precio unitario', 'Importe', 'Eliminar']);
            group.items.forEach(item => renderItemRow(group, item, body, index));
            const empty = el('p', 'Busca y agrega al menos una presentación para esta mezcla.', 'npt-quote-note'); empty.hidden = group.items.length > 0;
            // Solo se ofrecen presentaciones de los medicamentos de la receta de esta mezcla.
            const recipeNames = new Set(group.recipe.map(row => normalized(row.medicine)));
            const search = autocomplete({
                label: `Buscar presentación para la mezcla ${index + 1}`, placeholder: 'Buscar medicamento',
                suggest: term => catalog.filter(product => recipeNames.has(normalized(product.name))
                    && normalized(`${product.name} ${product.brand} ${product.presentation}`).includes(term)).map(product => ({
                    product, title: product.name, subtitle: [product.brand, product.presentation].filter(Boolean).join(' · '),
                    price: `${unitPrice.format(product.unit_price)} / ${unit(product.unit)}`,
                    disabled: group.items.some(item => item.presentation === String(product.id)) || totalItems() >= 100,
                })),
                pick: match => {
                    group.items.push({presentation: String(match.product.id), quantity: ''});
                    renderDetail(); refresh();
                    groupBox(find('presentations'), index).querySelectorAll('.npt-quote-qty input').item(group.items.length - 1)?.focus();
                },
            });
            group.charges = el('p', null, 'npt-quote-note'); group.total = el('p', null, 'npt-quote-total');
            box.append(summary, table, empty, search.wrap, group.charges, group.total);
            return box;
        }));
    }

    function pricingData() {
        return {mixtures: groups.map(group => ({
            recipe: group.recipe.map(row => ({medicine: row.medicine, volume_ml: row.volume})),
            items: group.items.map(item => ({product_id: Number(byId.get(item.presentation).product_id), presentation_id: Number(item.presentation), quantity: item.quantity})),
        }))};
    }

    async function post(url, data) {
        const response = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value,
        }, body: JSON.stringify(data)});
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const messages = Object.values(result.errors ?? {}).flat().join(' ');
            throw new Error(messages || (response.status === 419 ? 'La sesión venció. Vuelve a iniciar sesión.' : 'No se pudo confirmar la operación. Reintenta.'));
        }
        return result;
    }

    function error(message = '') {
        find('error').textContent = message;
        find('error').hidden = !message;
    }

    function refresh(delay = 350) {
        const current = ++generation;
        clearTimeout(scheduled);
        estimate = null;
        error();
        groups.forEach(group => {
            if (group.charges) { group.charges.textContent = ''; group.total.textContent = ''; }
            group.items.forEach(item => { item.amountCell.textContent = '—'; });
        });
        find('grand-total').hidden = true;
        syncNext();
        if (!itemsComplete()) {
            find('status').textContent = 'Agrega al menos una presentación en cada mezcla.';
            return;
        }
        if (![...find('presentations').querySelectorAll('input')].every(input => input.validity.valid)) {
            find('status').textContent = 'Revisa las cantidades para calcular el desglose.';
            return;
        }
        find('status').textContent = 'Consultando precios en MezclasPro…';
        scheduled = setTimeout(async () => {
            try {
                const data = pricingData();
                const result = await post(form.dataset.previewUrl, data);
                if (current !== generation || step !== 1) return;
                const pricing = result.pricing;
                if (!pricing?.pricing_token || !Array.isArray(pricing.lines) || !pricing.mixture_totals) throw new Error('MezclasPro no devolvió el desglose.');
                estimate = {data, ...result};
                groups.forEach((group, i) => {
                    const lines = pricing.lines.filter(line => line.mixture_number === i + 1);
                    for (const item of group.items) {
                        const line = lines.find(entry => Number(entry.presentation_id) === Number(item.presentation));
                        if (line) {
                            item.priceCell.textContent = `${unitPrice.format(line.unit_price)} / ${unit(line.unit)}`;
                            item.amountCell.textContent = currency.format(line.total);
                        }
                    }
                    group.charges.textContent = lines.filter(line => line.unit === 'servicio').map(line => `${line.description}: ${currency.format(line.total)}`).join(' · ');
                    group.total.textContent = 'Total de la mezcla: ' + currency.format(pricing.mixture_totals[i + 1]);
                });
                find('grand-total').textContent = `Gran total: ${currency.format(pricing.total)} MXN`;
                find('grand-total').hidden = false;
                find('status').textContent = '';
            } catch (reason) {
                if (current !== generation) return;
                find('status').textContent = '';
                error(reason.message);
            }
        }, delay);
    }

    function prefillPatient() {
        const data = find('patient').selectedOptions[0]?.dataset ?? {};
        find('patient-name').value = data.name ?? '';
        find('patient-surnames').value = data.surnames ?? '';
        find('patient-platform').value = data.platform ?? '';
    }

    function setText(key, text = '') {
        const node = find(key);
        node.textContent = text;
        node.hidden = !text;
    }

    function renderPreview() {
        const {pricing, document: info} = estimate;
        setText('recipient', [find('patient-name').value, find('patient-surnames').value, find('patient-platform').value].filter(Boolean).join(' · '));
        setText('date', info?.date); find('date').dateTime = info?.date_iso ?? '';
        setText('words', info?.total_in_words ?? '');
        setText('preview-observations', find('observations').value);
        find('preview-lines').replaceChildren(...groups.map((_, index) => {
            const wrapper = el('div', null, 'npt-quote-table');
            const table = el('table');
            table.createCaption().textContent = `Mezcla ${index + 1}`;
            const header = table.createTHead().insertRow();
            for (const title of ['Concepto', 'Cantidad', 'Precio unitario', 'Importe']) {
                const th = el('th', title); th.scope = 'col'; header.append(th);
            }
            const body = table.createTBody();
            for (const line of pricing.lines.filter(row => row.mixture_number === index + 1)) {
                const tr = body.insertRow();
                for (const text of [[line.description, line.presentation].filter(Boolean).join(' · '),
                    `${number.format(line.quantity)} ${unit(line.unit)}`, unitPrice.format(line.unit_price), currency.format(line.total)]) tr.insertCell().textContent = text;
            }
            wrapper.append(table); return wrapper;
        }));
        setText('subtotal', currency.format(pricing.subtotal));
        setText('iva', currency.format(pricing.vat));
        setText('total', `${currency.format(pricing.total)} MXN`);
    }

    function showStep(index) {
        step = index;
        sections.forEach((section, i) => { section.hidden = i !== index; });
        form.querySelectorAll('[data-quote-step]').forEach((item, i) => {
            if (i === index) item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
        });
        find('next').hidden = index === 2;
        find('send').hidden = index !== 2; find('send').disabled = index !== 2;
        find('back').hidden = index === 0;
        find('status').textContent = ''; error();
        syncNext();
        sections[index].querySelector('h2').focus();
    }

    function addGroup() {
        ++generation; clearTimeout(scheduled);
        groups.push(newGroup()); renderRecipe(); showStep(0);
        [...find('groups').querySelectorAll('input[type=search]')].at(-1).focus();
    }

    form.querySelector('[data-add-quote-group]').addEventListener('click', addGroup);
    form.querySelector('[data-add-quote-group-detail]').addEventListener('click', addGroup);
    find('patient').addEventListener('change', prefillPatient);
    find('next').addEventListener('click', () => {
        if (step === 0 && recipeComplete()) {
            groups.forEach(group => group.recipe.forEach(row => { row.medicine = medicines.get(normalized(row.medicine)); }));
            renderDetail(); showStep(1); refresh(0);
        } else if (step === 1 && itemsComplete() && form.reportValidity()) {
            if (estimate) { renderPreview(); showStep(2); }
            else if (!find('status').textContent) refresh(0);
        }
    });
    find('back').addEventListener('click', () => {
        if (submitting) return;
        if (step === 2) { showStep(1); refresh(0); }
        else { ++generation; clearTimeout(scheduled); renderRecipe(); showStep(0); }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (step !== 2) { find('next').click(); return; }
        if (submitting || navigating || !estimate) return;
        submitting = true;
        find('send').disabled = find('back').disabled = true;
        form.setAttribute('aria-busy', 'true');
        find('status').textContent = 'Enviando cotización a MezclasPro…'; error();
        try {
            const result = await post(form.action, {...estimate.data, pricing_token: estimate.pricing.pricing_token,
                submission_id: form.dataset.submissionId, patient_id: find('patient').value || null, observations: find('observations').value || null});
            if (!result.url) throw new Error('No se confirmó el folio. Reintenta desde aquí.');
            navigating = true;
            window.location.assign(result.url);
        } catch (reason) {
            find('status').textContent = ''; error(reason.message);
            find('error').scrollIntoView({block: 'nearest'});
        } finally {
            submitting = false;
            if (!navigating) {
                find('send').disabled = find('back').disabled = false;
                form.removeAttribute('aria-busy');
            }
        }
    });
    renderRecipe(); prefillPatient();
})();
