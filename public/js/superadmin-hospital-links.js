(() => {
    const hospital = document.querySelector('[data-hospital-links-unit]');
    const form = hospital?.form;
    if (form?.method.toLowerCase() === 'get') {
        hospital.addEventListener('change', () => form.requestSubmit());
    }

    const picker = document.querySelector('[data-hospital-links-picker]');
    if (!picker) return;

    const find = key => picker.querySelector(`[data-hospital-links-${key}]`);
    const trigger = find('trigger'), value = find('value'), menu = find('menu');
    const input = find('search'), destination = find('destination-id'), more = find('more');
    const results = picker.querySelector('[role="listbox"]'), status = picker.querySelector('[role="status"]');
    const activation = input.form;
    const fallback = activation.querySelector('[data-hospital-links-fallback]');
    fallback.querySelector('select').disabled = true;
    fallback.hidden = true;
    picker.hidden = false;
    destination.disabled = false;

    let timer, inFlight;
    let sequence = 0, active = -1, page = 0;
    let options = [];

    function cancel() {
        sequence++;
        clearTimeout(timer);
        inFlight?.abort();
    }

    function close(restoreFocus = false) {
        cancel();
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        if (restoreFocus) trigger.focus();
    }

    function choose(row, label) {
        destination.value = String(row.id);
        value.textContent = label;
        trigger.removeAttribute('aria-invalid');
        close(true);
    }

    function display(payload, nextPage) {
        for (const row of payload.items ?? []) {
            const option = document.createElement('li');
            const label = [row.name, row.municipality, ...(row.institutions || []), `#${row.id}`,
                String(row.id) === picker.dataset.previousId ? 'Destino anterior' : null].filter(Boolean).join(' · ');
            option.id = `hospital-link-option-${options.length}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.textContent = label;
            option.addEventListener('mousedown', event => event.preventDefault());
            option.addEventListener('click', () => choose(row, label));
            options.push({ option, choose: () => choose(row, label) });
            results.append(option);
        }
        page = nextPage;
        results.hidden = !options.length;
        input.setAttribute('aria-expanded', String(options.length > 0));
        more.hidden = !payload.more || page >= 1000;
        status.textContent = options.length ? `${options.length} ${options.length === 1 ? 'hospital visible' : 'hospitales visibles'}.`
            : 'No encontramos hospitales con esa búsqueda.';
    }

    function search({ append = false, delay = 0 } = {}) {
        cancel();
        if (!append) {
            options = [];
            page = 0;
            active = -1;
            results.replaceChildren();
            results.hidden = true;
            results.scrollTop = 0;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }
        more.hidden = true;
        status.textContent = 'Buscando hospitales…';
        const current = sequence, query = input.value.trim(), nextPage = page + 1;
        timer = setTimeout(async () => {
            inFlight = new AbortController();
            const url = new URL(picker.dataset.searchUrl, window.location.href);
            if (query) url.searchParams.set('q', query);
            url.searchParams.set('page', String(nextPage));
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: inFlight.signal });
                if (!response.ok) throw new Error('No se pudo consultar MezclasPro');
                const payload = await response.json();
                if (current === sequence) display(payload, nextPage);
            } catch (error) {
                if (error.name !== 'AbortError' && current === sequence) {
                    status.textContent = 'No se pudo consultar MezclasPro.';
                    more.textContent = 'Reintentar';
                    more.hidden = false;
                }
            }
        }, delay);
    }

    trigger.addEventListener('click', () => {
        if (!menu.hidden) return close(true);
        menu.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        input.value = '';
        more.textContent = 'Mostrar más hospitales';
        search();
        input.focus();
    });
    input.addEventListener('input', () => {
        more.textContent = 'Mostrar más hospitales';
        search({ delay: 300 });
    });
    more.addEventListener('click', () => {
        more.textContent = 'Mostrar más hospitales';
        input.focus();
        search({ append: page > 0 });
    });
    picker.addEventListener('focusout', event => {
        if (!menu.hidden && !picker.contains(event.relatedTarget)) close();
    });
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !menu.hidden) {
            event.preventDefault();
            close(true);
        }
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            if (!results.hidden && active >= 0) options[active].choose();
        } else if (!results.hidden && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            active = event.key === 'ArrowDown' ? Math.min(active + 1, options.length - 1)
                : active < 0 ? options.length - 1 : Math.max(active - 1, 0);
            options.forEach(({ option }, index) => option.setAttribute('aria-selected', String(index === active)));
            input.setAttribute('aria-activedescendant', options[active].option.id);
            options[active].option.scrollIntoView({ block: 'nearest' });
        }
    });
    activation.addEventListener('submit', event => {
        if (!destination.value) {
            event.preventDefault();
            trigger.setAttribute('aria-invalid', 'true');
            if (menu.hidden) trigger.click();
            input.focus();
            status.textContent = 'Selecciona un hospital de la lista antes de continuar.';
        }
    });
})();
