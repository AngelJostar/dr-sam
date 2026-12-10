(() => {
    const dialog = document.getElementById('medication-cnis-search');
    const form = document.querySelector('[data-new-medication-form]');
    if (!dialog || !form) return;
    const status = dialog.querySelector('[data-cnis-status]');
    const results = dialog.querySelector('[data-cnis-results]');
    const retry = dialog.querySelector('[data-retry-cnis-search]');
    let activeRequest;
    const addText = (parent, tag, value) => {
        const element = document.createElement(tag);
        element.textContent = value;
        parent.append(element);
        return element;
    };
    async function search() {
        activeRequest?.abort();
        const controller = new AbortController();
        activeRequest = controller;
        results.replaceChildren();
        retry.hidden = true;
        results.setAttribute('aria-busy', 'false');
        const fields = new FormData(form);
        const data = Object.fromEntries(['generic_name', 'presentation', 'description', 'product_type'].map(key => [key, String(fields.get(key) || '').trim()]));
        dialog.querySelector('[data-cnis-query]').textContent = data.generic_name ? `Nombre genérico: ${data.generic_name}` : 'Búsqueda por nombre genérico';
        if (data.generic_name.length < 3) {
            status.textContent = 'Captura el nombre genérico (al menos 3 caracteres) en el formulario y vuelve a buscar.';
            return;
        }
        status.textContent = `Buscando claves y productos relacionados con «${data.generic_name}» en fuentes oficiales…`;
        results.setAttribute('aria-busy', 'true');
        const timeout = setTimeout(() => controller.abort(), 100000);
        try {
            const response = await fetch(dialog.dataset.searchUrl, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value},
                body: JSON.stringify(data)
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                const message = response.status === 419 ? 'La sesión venció. Guarda tus datos antes de recargar la página.'
                    : response.status === 429 ? 'Espera un momento antes de volver a buscar.'
                    : response.status === 422 ? 'Revisa el nombre genérico y los datos del producto antes de buscar.'
                    : body.message || 'No se pudo realizar la búsqueda. Intenta de nuevo.';
                throw new Error(message);
            }
            if (controller !== activeRequest || !dialog.open) return;
            if (!Array.isArray(body.results)) throw new Error('La búsqueda no devolvió resultados válidos.');
            status.textContent = body.results.length ? `${body.results.length} opciones para «${data.generic_name}». Compara sus semejanzas y diferencias y selecciona la clave que corresponda.` : 'No se encontraron claves respaldadas por las fuentes consultadas. Revisa el nombre genérico o agrega una descripción más precisa.';
            body.results.forEach(item => {
                const card = document.createElement('article');
                addText(card, 'strong', `${item.cnis} · ${item.name}`);
                addText(card, 'p', item.match_type === 'same_generic' ? 'Mismo genérico o tipo de insumo' : 'Producto relacionado');
                addText(card, 'p', item.description);
                addText(card, 'p', `Semejanzas: ${item.similarity}`);
                addText(card, 'p', `Diferencias: ${item.differences}`);
                const actions = document.createElement('div');
                const source = addText(actions, 'a', 'Consultar fuente oficial ↗');
                source.href = item.source_url;
                source.target = '_blank';
                source.rel = 'noopener noreferrer';
                const select = addText(actions, 'button', 'Seleccionar');
                select.type = 'button';
                select.setAttribute('aria-label', `Seleccionar clave ${item.cnis}`);
                select.addEventListener('click', () => {
                    const field = form.elements.namedItem('cnis');
                    field.value = item.cnis;
                    field.dispatchEvent(new Event('input', {bubbles: true}));
                    dialog.close();
                    field.focus();
                });
                card.append(actions);
                results.append(card);
            });
        } catch (error) {
            if (controller !== activeRequest || !dialog.open) return;
            status.textContent = error.name === 'AbortError' ? 'La búsqueda tardó demasiado. Intenta de nuevo.' : error.message;
        } finally {
            clearTimeout(timeout);
            if (controller === activeRequest) {
                results.setAttribute('aria-busy', 'false');
                retry.hidden = false;
            }
        }
    }
    form.querySelector('[data-open-cnis-search]').addEventListener('click', () => {
        dialog.showModal();
        dialog.scrollTop = 0;
        search();
    });
    retry.addEventListener('click', search);
    dialog.querySelectorAll('[data-close-cnis-search]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        activeRequest?.abort();
        activeRequest = null;
        results.replaceChildren();
        results.setAttribute('aria-busy', 'false');
        status.textContent = '';
    });
})();
