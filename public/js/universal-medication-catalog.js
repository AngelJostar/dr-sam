(() => {
    const confirmation = document.getElementById('medication-created-dialog');
    if (!confirmation) return;
    confirmation.querySelector('[data-close-medication-created]').addEventListener('click', () => confirmation.close());
    confirmation.addEventListener('close', () => document.querySelector('[data-new-medication]')?.focus({preventScroll: true}));
    confirmation.showModal();
})();

(() => {
    const dialog = document.getElementById('medication-identifiers-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('[data-medication-form]');
    const open = (button, old = null) => {
        const medication = JSON.parse(button.dataset.medication);
        form.reset();
        form.action = medication.action;
        form.elements.identifier_id.value = medication.id;
        for (const field of ['sku', 'barcode', 'barcode_type', 'qr_code']) {
            form.elements[field].value = (old ? old[field] : medication[field]) ?? (field === 'barcode_type' ? 'internal' : '');
        }
        for (const kind of ['qr', 'barcode']) {
            const preview = form.querySelector(`[data-code-image-preview="${kind}"]`);
            const url = medication[`${kind}_image_url`];
            preview.dataset.savedUrl = url || '';
            if (url) preview.src = url;
            else preview.removeAttribute('src');
            preview.hidden = !url;
        }
        form.elements.barcode.dispatchEvent(new Event('input', {bubbles: true}));
        dialog.querySelector('[data-medication-caption]').textContent = `${medication.name} · ${medication.cnis || 'Sin CNIS'}`;
        dialog.showModal();
    };
    document.querySelectorAll('[data-medication]').forEach(button => button.addEventListener('click', () => open(button)));
    dialog.querySelectorAll('[data-close-medication]').forEach(button => button.addEventListener('click', () => dialog.close()));
    if (dialog.dataset.reopenId) {
        const button = [...document.querySelectorAll('[data-medication-id]')].find(button => button.dataset.medicationId === dialog.dataset.reopenId);
        if (button) open(button, JSON.parse(dialog.dataset.oldIdentifiers));
    }
    const createDialog = document.getElementById('new-medication-dialog');
    if (createDialog) {
        const createForm = createDialog.querySelector('form');
        const updateProductType = () => {
            const isSupply = createForm.elements.product_type.value === 'supply';
            createForm.querySelector('[data-product-name-label]').textContent = isSupply ? 'Nombre del insumo *' : 'Nombre del medicamento *';
            createForm.querySelector('[data-product-group-label]').textContent = isSupply ? 'Grupo / categoría' : 'Grupo terapéutico';
            createForm.elements.presentation.placeholder = isSupply ? 'Ej. Guantes, caja con 100' : 'Ej. Tabletas, envase con 10';
        };
        createForm.querySelectorAll('[name=product_type]').forEach(input => input.addEventListener('change', updateProductType));
        updateProductType();
        document.querySelectorAll('[data-new-medication]').forEach(button => button.addEventListener('click', () => {
            createForm.reset();
            // A deliberate new capture must not reuse a previous scan or flashed values.
            createForm.querySelectorAll('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), textarea').forEach(input => { input.value = ''; });
            createForm.elements.product_type.value = 'medicine';
            updateProductType();
            for (const [name, value] of Object.entries({barcode_type: 'commercial', status: 'active', mobile_units: 'No especificado', basic_units: 'No especificado', cessa: 'No especificado'})) {
                createForm.elements[name].value = value;
            }
            createForm.querySelector('[role=alert]')?.remove();
            const submit = createForm.querySelector('button[type=submit]');
            submit.disabled = false;
            submit.textContent = 'Guardar producto';
            createDialog.showModal();
            createForm.scrollTop = 0;
        }));
        createDialog.querySelectorAll('[data-close-new-medication]').forEach(button => button.addEventListener('click', () => createDialog.close()));
        if (createDialog.dataset.hasErrors === 'true') createDialog.showModal();
        createDialog.querySelector('form').addEventListener('submit', () => {
            const button = createDialog.querySelector('button[type="submit"]');
            button.disabled = true;
            button.textContent = 'Guardando…';
        });
    }
})();

(() => {
    document.querySelectorAll('[data-code-image-input]').forEach(input => {
        let objectUrl;
        const preview = input.form.querySelector(`[data-code-image-preview="${input.dataset.codeImageInput}"]`);
        const release = () => {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        };
        input.form.addEventListener('reset', () => {
            release();
            input.setCustomValidity('');
            preview.hidden = true;
            preview.removeAttribute('src');
            delete preview.dataset.savedUrl;
        });
        input.addEventListener('change', () => {
            release();
            const file = input.files[0];
            input.setCustomValidity('');
            if (file && (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024)) {
                input.setCustomValidity('Selecciona una imagen PNG, JPG o WebP de hasta 5 MB.');
                input.reportValidity();
            }
            const url = file && input.validity.valid ? (objectUrl = URL.createObjectURL(file)) : preview.dataset.savedUrl;
            if (url) preview.src = url;
            else preview.removeAttribute('src');
            preview.hidden = !url;
        });
    });
})();

(() => {
    const dialog = document.getElementById('medication-status-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    let trigger;
    const openStatus = (button, old = null) => {
        trigger = button;
        const item = JSON.parse(button.dataset.statusMedication);
        form.action = item.action;
        form.elements.status_medication_id.value = item.id;
        form.elements.status.value = old || item.status;
        dialog.querySelector('[data-status-caption]').textContent = `${item.name} · SKU ${item.sku || 'por registrar'}`;
        dialog.showModal();
    };
    document.querySelectorAll('[data-status-medication]').forEach(button => {
        button.addEventListener('click', () => openStatus(button));
        if (String(JSON.parse(button.dataset.statusMedication).id) === dialog.dataset.reopenStatus) openStatus(button, dialog.dataset.oldStatus);
    });
    dialog.querySelectorAll('[data-close-status]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => trigger?.focus({preventScroll: true}));
    form.addEventListener('submit', () => { form.querySelector('[type=submit]').disabled = true; });

    document.querySelectorAll('[data-medication-publication]').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('[role=switch]');
        if (button.disabled) return;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        const feedback = document.querySelector('.medication-publication-feedback');
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            if (!response.ok) throw new Error('No se pudo guardar. Recarga la página e inténtalo de nuevo.');
            const result = await response.json();
            button.setAttribute('aria-checked', String(result.enabled));
            button.querySelector('b').textContent = result.enabled ? 'ON' : 'OFF';
            form.elements.digital_pharmacy_enabled.value = result.enabled ? '0' : '1';
            feedback.textContent = result.message;
            feedback.classList.remove('is-error');
            const publication = new URL(window.location.href).searchParams.get('pharmacy_publication');
            if ((publication === 'on' && !result.enabled) || (publication === 'off' && result.enabled)) {
                window.location.reload();
            }
        } catch (error) {
            feedback.textContent = error.message;
            feedback.classList.add('is-error');
        } finally {
            feedback.hidden = false;
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.focus({preventScroll: true});
        }
    }));
})();

(() => {
    const menu = document.getElementById('medication-publication-filter');
    const button = document.querySelector('.medication-publication-filter-button');
    if (!menu || !button) return;
    menu.addEventListener('toggle', event => {
        if (event.newState !== 'open') return;
        menu.querySelector('form').reset();
        const anchor = button.getBoundingClientRect();
        const width = menu.offsetWidth;
        const height = menu.offsetHeight;
        menu.style.left = `${Math.max(12, Math.min(anchor.right - width, window.innerWidth - width - 12))}px`;
        menu.style.top = `${Math.max(12, Math.min(anchor.bottom + 6, window.innerHeight - height - 12))}px`;
        menu.querySelector('input[type=radio]:checked')?.focus({preventScroll: true});
    });
    const close = event => {
        if (menu.matches(':popover-open') && !menu.contains(event.target)) menu.hidePopover();
    };
    window.addEventListener('resize', close);
    window.addEventListener('scroll', close, true);
})();
