(() => {
    const dialog = document.getElementById('medication-barcode-scanner');
    if (!dialog) return;
    const input = dialog.querySelector('#medication-scanner-input');
    const status = dialog.querySelector('#medication-scanner-status');
    const useCode = dialog.querySelector('[data-use-scanned-barcode]');
    const previewFor = container => {
        const figure = container.querySelector('[data-generated-barcode-preview]');
        const image = figure.querySelector('[data-generated-barcode-image]');
        const message = figure.querySelector('[data-generated-barcode-message]');
        let code = '';
        let timer;
        image.addEventListener('load', () => {
            if (!code) return;
            image.hidden = false;
            message.hidden = true;
        });
        image.addEventListener('error', () => {
            if (!code) return;
            image.hidden = true;
            message.textContent = 'No se pudo cargar la imagen. Vuelve a escanear o capturar el código.';
            message.hidden = false;
            code = '';
        });
        return number => {
            const next = /^[0-9]{8,32}$/.test(number) ? number : '';
            if (next && next === code) return;
            code = next;
            clearTimeout(timer);
            image.hidden = true;
            image.removeAttribute('src');
            figure.hidden = !code;
            if (!code) return;
            message.textContent = 'Generando imagen…';
            message.hidden = false;
            // Wait until the scanner finishes typing, avoiding a request per digit.
            timer = setTimeout(() => {
                const url = new URL(dialog.dataset.barcodePreviewUrl, window.location.href);
                url.searchParams.set('code', code);
                image.alt = `Código de barras ${code}`;
                image.src = url.href;
            }, 150);
        };
    };
    const scannerPreview = previewFor(dialog);
    document.querySelectorAll('[data-barcode-field]').forEach(field => {
        const barcode = field.querySelector('input[name=barcode]');
        const update = previewFor(field);
        barcode.addEventListener('input', () => update(barcode.value));
        barcode.addEventListener('change', () => update(barcode.value));
        barcode.form.addEventListener('reset', () => update(''));
        update(barcode.value);
    });
    let target;
    let trigger;
    const value = () => input.value.replace(/[\r\n]+$/, '');
    const validate = (finished = false) => {
        const code = value();
        const valid = /^[0-9]{8,32}$/.test(code);
        scannerPreview(code);
        useCode.disabled = !valid;
        const invalid = code !== '' && (!/^[0-9]+$/.test(code) || code.length > 32 || (finished && !valid));
        input.setAttribute('aria-invalid', String(invalid));
        status.classList.toggle('is-error', invalid);
        status.textContent = invalid ? 'Lectura no válida. Escanea un código numérico de entre 8 y 32 dígitos.'
            : valid ? 'Código recibido. Confirma con «Usar código».'
                : code ? 'Recibiendo código…' : 'Esperando lectura…';
        return valid;
    };
    document.querySelectorAll('[data-open-barcode-scanner]').forEach(button => button.addEventListener('click', () => {
        trigger = button;
        target = button.closest('form').elements.barcode;
        input.value = '';
        validate();
        dialog.showModal();
        input.focus({preventScroll: true});
    }));
    input.addEventListener('input', () => validate());
    input.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        // Keep suffixes (including CR/LF) inside this dialog, away from product submission.
        event.preventDefault();
        event.stopPropagation();
        validate(true);
        input.select();
    });
    useCode.addEventListener('click', () => {
        if (!target || !validate(true)) return;
        target.value = value();
        target.dispatchEvent(new Event('input', {bubbles: true}));
        target.dispatchEvent(new Event('change', {bubbles: true}));
        dialog.close();
    });
    dialog.querySelectorAll('[data-close-barcode-scanner]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        target = null;
        input.value = '';
        scannerPreview('');
        trigger?.focus({preventScroll: true});
    });
})();
