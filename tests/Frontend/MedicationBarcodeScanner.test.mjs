import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../public/js/medication-barcode-scanner.js', import.meta.url), 'utf8');

class Element extends EventTarget {
    value = '';
    hidden = false;
    disabled = false;
    open = false;
    dataset = {};
    nodes = {};
    classList = { toggle() {} };
    querySelector(selector) { return this.nodes[selector] ?? null; }
    querySelectorAll(selector) { return this.nodes[selector] ?? []; }
    setAttribute(name, value) { this[name] = value; }
    removeAttribute(name) { delete this[name]; }
    focus() { this.focused = true; }
    select() { this.selected = true; }
    showModal() { this.open = true; }
    close() { this.open = false; this.dispatchEvent(new Event('close')); }
    click() { this.dispatchEvent(new Event('click')); }
    closest() { return this.form; }
}

function preview(container) {
    const figure = new Element();
    const image = new Element();
    const message = new Element();
    figure.hidden = true;
    container.nodes['[data-generated-barcode-preview]'] = figure;
    figure.nodes['[data-generated-barcode-image]'] = image;
    figure.nodes['[data-generated-barcode-message]'] = message;
    return { figure, image };
}

function fixture() {
    const dialog = new Element();
    const input = new Element();
    const use = new Element();
    const cancel = new Element();
    const status = new Element();
    dialog.dataset.barcodePreviewUrl = '/superadmin/medications/barcode-preview';
    Object.assign(dialog.nodes, {
        '#medication-scanner-input': input, '#medication-scanner-status': status,
        '[data-use-scanned-barcode]': use, '[data-close-barcode-scanner]': [cancel],
    });
    const scanner = preview(dialog);
    const fields = ['', '7503028619207'].map(value => {
        const field = new Element();
        const barcode = new Element();
        const form = new Element();
        const button = new Element();
        barcode.value = value;
        barcode.form = button.form = form;
        form.elements = { barcode };
        field.nodes['input[name=barcode]'] = barcode;
        return { field, barcode, form, button, ...preview(field) };
    });
    // CNIS shares layout classes with barcode fields, but has no barcode preview.
    const cnis = new Element();
    const document = {
        getElementById: () => dialog,
        querySelectorAll: selector => ({
            '.medication-barcode-field': [cnis, ...fields.map(item => item.field)],
            '[data-barcode-field]': fields.map(item => item.field),
            '[data-open-barcode-scanner]': fields.map(item => item.button),
        })[selector] ?? [],
    };
    let nextTimer = 0;
    const timers = new Map();
    runInNewContext(script, {
        document, Event, URL, window: { location: { href: 'http://klini.test/catalog' } },
        setTimeout: callback => { const id = ++nextTimer; timers.set(id, callback); return id; },
        clearTimeout: id => timers.delete(id),
    });
    const flush = () => { const callbacks = [...timers.values()]; timers.clear(); callbacks.forEach(callback => callback()); };
    return { dialog, input, use, cancel, status, scanner, fields, flush };
}

test('CNIS field does not block scanning, image preview, confirmation or a clean next scan', () => {
    const { dialog, input, use, cancel, scanner, fields, flush } = fixture();
    const [create, edit] = fields;
    create.button.click();
    assert.equal(dialog.open, true);
    assert.equal(input.focused, true);
    assert.equal(input.value, '');
    assert.equal(use.disabled, true);
    assert.equal(scanner.figure.hidden, true);

    input.value = '0001234567890';
    input.dispatchEvent(new Event('input'));
    flush();
    assert.equal(use.disabled, false);
    assert.equal(new URL(scanner.image.src).searchParams.get('code'), '0001234567890');
    scanner.image.dispatchEvent(new Event('load'));
    assert.equal(scanner.image.hidden, false);
    const enter = new Event('keydown', { cancelable: true });
    enter.key = 'Enter';
    input.dispatchEvent(enter);
    assert.equal(enter.defaultPrevented, true);
    assert.equal(dialog.open, true);
    assert.equal(create.barcode.value, '');

    use.click();
    flush();
    assert.equal(create.barcode.value, '0001234567890');
    assert.equal(new URL(create.image.src).searchParams.get('code'), '0001234567890');
    assert.equal(dialog.open, false);
    assert.equal(create.button.focused, true);
    assert.equal(input.value, '');

    edit.button.click();
    assert.equal(input.value, '');
    assert.equal(scanner.figure.hidden, true);
    assert.equal(scanner.image.src, undefined);
    assert.equal(use.disabled, true);
    input.value = 'ABC';
    input.dispatchEvent(new Event('input'));
    assert.equal(use.disabled, true);
    assert.equal(input['aria-invalid'], 'true');
    cancel.click();
    assert.equal(edit.barcode.value, '7503028619207');
    create.form.dispatchEvent(new Event('reset'));
    flush();
    assert.equal(create.figure.hidden, true);
    assert.equal(create.image.src, undefined);
});
