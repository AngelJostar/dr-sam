(() => {
    const hospital = document.querySelector('[data-icu-hospital]');
    hospital?.addEventListener('change', () => hospital.form.requestSubmit());

    const tabs = document.querySelector('.icu-order-tabs');
    const activeTab = tabs?.querySelector('[aria-current="page"]');
    if (activeTab && tabs.scrollWidth > tabs.clientWidth) {
        tabs.scrollLeft = activeTab.offsetLeft - (tabs.clientWidth - activeTab.offsetWidth) / 2;
    }

    document.querySelectorAll('dialog[data-icu-auto]').forEach(dialog => dialog.showModal());
    document.addEventListener('click', event => {
        const opener = event.target.closest('[data-icu-open]');
        if (opener) document.getElementById(opener.dataset.icuOpen)?.showModal();
        if (event.target.closest('[data-icu-close]')) event.target.closest('dialog')?.close();
        if (event.target.closest('[data-icu-print]')) window.print();
    });

    const form = document.querySelector('[data-icu-form]');
    if (!form) return;
    if (!document.querySelector('dialog[open][aria-labelledby="notice-title"]')) {
        form.querySelector('[data-icu-review-result]')?.focus();
    }
    const patient = form.querySelector('[data-icu-patient]');
    function updatePatient(change) {
        const data = patient.selectedOptions[0]?.dataset ?? {};
        form.querySelector('[data-icu-demographics]').textContent = data.birth
            ? ['Nacimiento ' + data.birth, data.sex].filter(Boolean).join(' · ') : '';
        if (change || !form.elements.registration.value) form.elements.registration.value = data.registration || '';
    }
    patient.addEventListener('change', () => updatePatient(true));
    updatePatient(false);

    const time = form.elements.infusion_hours;
    const rate = form.elements.infusion_rate;
    function checkInfusion() {
        time.required = !rate.value;
        rate.required = !time.value;
        rate.setCustomValidity(time.value && rate.value ? 'Indica solo el tiempo o la velocidad.' : '');
    }
    [time, rate].forEach(control => control.addEventListener('input', checkInfusion));
    checkInfusion();

    const products = form.querySelector('[data-products]');
    if (!products) return;
    const add = form.querySelector('[data-add-line]');
    const npt = form.querySelector('[data-npt-mode]');
    const units = option => option?.dataset[npt.value === 'ADULT' ? 'unitsAdult' : 'unitsInf'] || '';
    function measures(row) {
        const measure = row.querySelector('[data-measure]');
        const previous = measure.value;
        const component = row.querySelector('[data-component]');
        Array.from(component.options).forEach(option => {
            if (!option.value) return;
            option.disabled = option.hidden = !units(option);
        });
        if (component.selectedOptions[0]?.disabled) component.value = '';
        const values = units(component.selectedOptions[0]).split('|').filter(Boolean);
        measure.replaceChildren(...values.map(value => new Option(value === 'ml' ? 'mL' : value, value, false, value === previous)));
    }
    function filterPatients() {
        patient.querySelectorAll('[data-npt-patient]').forEach(option => {
            option.disabled = option.hidden = option.dataset.nptPatient !== npt.value;
        });
        if (patient.selectedOptions[0]?.disabled) {
            patient.value = '';
            updatePatient(true);
        }
    }
    filterPatients();
    npt.addEventListener('change', () => {
        filterPatients();
        Array.from(products.children).forEach(row => {
            row.querySelector('input').value = '';
            measures(row);
        });
    });
    function renumber() {
        Array.from(products.children).forEach((row, index) => {
            row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace(/^products\[\d+\]/, 'products[' + index + ']');
            });
            const remove = row.querySelector('[data-remove-line]');
            if (remove) remove.disabled = products.childElementCount === 1;
        });
        if (add) add.disabled = products.childElementCount >= 100;
    }
    Array.from(products.children).forEach(measures);
    renumber();
    add?.addEventListener('click', () => {
        const row = products.firstElementChild.cloneNode(true);
        row.querySelector('[data-component]').value = '';
        row.querySelector('input').value = '';
        products.append(row);
        measures(row);
        renumber();
        row.querySelector('select').focus();
    });
    products.addEventListener('change', event => {
        const row = event.target.closest('.icu-component');
        if (row && event.target.matches('[data-component], [data-measure]')) row.querySelector('input').value = '';
        if (row && event.target.matches('[data-component]')) measures(row);
    });
    products.addEventListener('click', event => {
        if (event.target.closest('[data-remove-line]') && products.childElementCount > 1) {
            event.target.closest('.icu-component').remove();
            renumber();
        }
    });
    if (form.elements.quote) {
        form.querySelectorAll('input:not([type=hidden],[type=checkbox],[name=delivery_at]),textarea').forEach(el => el.readOnly = true);
        form.querySelectorAll('select').forEach(el => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = el.name;
            hidden.value = el.value;
            el.after(hidden);
            el.disabled = true;
        });
    }
    const loading = document.querySelector('[data-icu-submit-loading]');
    const loadingTitle = loading.querySelector('[data-icu-submit-title]');
    const loadingMessage = loading.querySelector('[data-icu-submit-message]');
    const waitMessage = loading.querySelector('[data-icu-submit-wait]');
    const advisory = document.querySelector('[data-icu-advisory-form]');
    function clearAcceptance() {
        if (!advisory) return;
        form.elements.review_acknowledged.disabled = true;
        form.elements.review_testimony.disabled = true;
        form.elements.review_testimony.value = '';
    }
    advisory?.addEventListener('submit', event => {
        event.preventDefault();
        const testimony = advisory.elements.testimony;
        if (!testimony.value.trim()) {
            testimony.setCustomValidity('Escribe tu testimonio para continuar.');
            testimony.reportValidity();
            return;
        }
        advisory.closest('dialog').close();
        if (!form.reportValidity()) return;
        form.elements.review_acknowledged.disabled = false;
        form.elements.review_testimony.disabled = false;
        form.elements.review_testimony.value = testimony.value.trim();
        form.requestSubmit(form.querySelector('[data-icu-register]'));
    });
    advisory?.elements.testimony.addEventListener('input', event => event.target.setCustomValidity(''));
    let submitting = false;
    let resume = false;
    let submitTimer;
    let waitTimer;
    function resetSubmission() {
        clearTimeout(submitTimer);
        clearTimeout(waitTimer);
        submitting = false;
        resume = false;
        form.removeAttribute('aria-busy');
        clearAcceptance();
        if (loading.open) loading.close();
        waitMessage.hidden = true;
    }
    loading.addEventListener('cancel', event => event.preventDefault());
    form.addEventListener('invalid', () => {
        if (resume) resetSubmission();
    }, true);
    form.addEventListener('submit', event => {
        if (resume) {
            resume = false;
            if (event.defaultPrevented) resetSubmission();
            return;
        }
        if (event.defaultPrevented) return;
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
        const button = event.submitter;
        if (button?.name === 'save_draft' || form.elements.mode.value === 'quote') return;

        event.preventDefault();
        const preview = button?.name === 'preview_review';
        loadingTitle.textContent = preview ? 'Consultando recomendaciones' : 'Validando y enviando a MezclasPro';
        loadingMessage.textContent = preview
            ? 'Estamos consultando a MezclasPro. No se enviará una solicitud con esta consulta.'
            : 'MezclasPro está revisando la captura. El envío solo continuará si pasa la validación.';
        form.setAttribute('aria-busy', 'true');
        loading.showModal();
        waitTimer = setTimeout(() => { waitMessage.hidden = false; }, 12000);

        // Give the browser a chance to paint the dialog before navigation.
        let started = false;
        function submitAfterPaint() {
            if (started || !submitting) return;
            started = true;
            clearTimeout(submitTimer);
            resume = true;
            form.requestSubmit(button ?? undefined);
        }
        submitTimer = setTimeout(submitAfterPaint, 150);
        requestAnimationFrame(() => requestAnimationFrame(submitAfterPaint));
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) resetSubmission();
    });
})();
