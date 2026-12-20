import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../public/js/pediatric-icu.js', import.meta.url), 'utf8');

function fixture(mode = 'order', hasAdvisory = false) {
    function element(properties = {}) {
        const listeners = {};
        return {
            listeners,
            addEventListener(name, handler) { listeners[name] = handler; },
            querySelectorAll() { return []; },
            ...properties,
        };
    }
    const title = element();
    const message = element();
    const wait = element({ hidden: true });
    const loading = element({
        open: false,
        querySelector: selector => ({
            '[data-icu-submit-title]': title,
            '[data-icu-submit-message]': message,
            '[data-icu-submit-wait]': wait,
        })[selector],
        showModal() { this.open = true; },
        close() { this.open = false; },
    });
    const patient = element({ selectedOptions: [] });
    const calls = [];
    const frames = [];
    const timers = new Map();
    const attributes = new Map();
    const window = element();
    const register = { name: '' };
    const advisoryDialog = { open: true, close() { this.open = false; } };
    const advisory = element({
        elements: { testimony: element({ value: '', setCustomValidity(message) { this.error = message; }, reportValidity() {} }) },
        closest: () => advisoryDialog,
    });
    const form = element({
        elements: {
            mode: { value: mode }, registration: { value: '' },
            infusion_hours: element({ value: '1' }),
            infusion_rate: element({ value: '', setCustomValidity() {} }),
            review_acknowledged: { disabled: true }, review_testimony: { disabled: true, value: '' },
        },
        querySelector: selector => ({
            '[data-icu-patient]': patient, '[data-icu-demographics]': {},
            '[data-products]': element({ children: [] }), '[data-npt-mode]': element({ value: 'INF' }),
            '[data-icu-register]': register,
        })[selector] ?? null,
        setAttribute: (key, value) => attributes.set(key, value),
        removeAttribute: key => attributes.delete(key),
        reportValidity: () => true,
        requestSubmit(button) {
            if (!submit(button)) calls.push(button);
        },
    });
    const document = element({
        querySelector: selector => ({
            '[data-icu-form]': form, '[data-icu-submit-loading]': loading, '[data-icu-advisory-form]': hasAdvisory ? advisory : null,
        })[selector] ?? null,
    });
    function submit(button) {
        const event = { submitter: button, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
        form.listeners.submit(event);
        return event.defaultPrevented;
    }
    runInNewContext(script, {
        document, window, requestAnimationFrame: callback => frames.push(callback),
        setTimeout(callback, delay) { timers.set(delay, callback); return delay; },
        clearTimeout: id => timers.delete(id),
    });
    return { submit, loading, title, message, wait, calls, frames, timers, window, attributes, advisory, advisoryDialog, form, register };
}

test('registration paints a loading dialog before submitting and blocks duplicates', () => {
    const page = fixture();
    const button = { name: '' };
    assert.equal(page.submit(button), true);
    assert.equal(page.loading.open, true);
    assert.match(page.title.textContent, /Validando y enviando/);
    assert.equal(page.attributes.get('aria-busy'), 'true');
    assert.equal(page.submit(button), true);
    assert.deepEqual(page.calls, []);
    page.frames.shift()();
    page.frames.shift()();
    assert.deepEqual(page.calls, [button]);
    assert.equal(page.submit(button), true);

    page.timers.get(12000)();
    assert.equal(page.wait.hidden, false);
    page.window.listeners.pageshow({ persisted: true });
    assert.equal(page.loading.open, false);
    assert.equal(page.wait.hidden, true);
    assert.equal(page.attributes.has('aria-busy'), false);
});

test('confirmation requires a nonblank testimony and submits it through the loading flow', () => {
    const page = fixture('order', true);
    const testimony = page.advisory.elements.testimony;
    const confirm = () => page.advisory.listeners.submit({ preventDefault() {} });
    testimony.value = '   ';
    confirm();
    assert.match(testimony.error, /Escribe tu testimonio/);
    assert.equal(page.advisoryDialog.open, true);
    assert.equal(page.form.elements.review_acknowledged.disabled, true);

    testimony.value = '  Revisé las advertencias de prueba.  ';
    confirm();
    assert.equal(page.advisoryDialog.open, false);
    assert.equal(page.form.elements.review_acknowledged.disabled, false);
    assert.equal(page.form.elements.review_testimony.value, 'Revisé las advertencias de prueba.');
    assert.equal(page.loading.open, true);
    page.frames.shift()();
    page.frames.shift()();
    assert.deepEqual(page.calls, [page.register]);
});

test('recommendations preserve the original preview submitter; drafts and quotes do not show the dialog', () => {
    const preview = fixture();
    const button = { name: 'preview_review', value: '1' };
    assert.equal(preview.submit(button), true);
    assert.match(preview.message.textContent, /No se enviará/);
    preview.timers.get(150)();
    for (const frame of preview.frames.splice(0)) frame();
    for (const frame of preview.frames.splice(0)) frame();
    assert.deepEqual(preview.calls, [button]);

    const draft = fixture();
    assert.equal(draft.submit({ name: 'save_draft' }), false);
    assert.equal(draft.loading.open, false);
    const quote = fixture('quote');
    assert.equal(quote.submit({ name: '' }), false);
    assert.equal(quote.loading.open, false);
});
