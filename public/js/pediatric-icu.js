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
    function measures(row) {
        const measure = row.querySelector('[data-measure]');
        const previous = measure.value;
        const values = row.querySelector('[data-component]').selectedOptions[0]?.dataset.units || 'ml';
        measure.replaceChildren(...values.split('|').map(value => new Option(value === 'ml' ? 'mL' : value, value, false, value === previous)));
    }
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
        if (event.target.matches('[data-component]')) measures(event.target.closest('.icu-component'));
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
    let submitting = false;
    form.addEventListener('submit', event => {
        if (submitting) event.preventDefault();
        submitting = true;
    });
    window.addEventListener('pageshow', () => { submitting = false; });
})();
