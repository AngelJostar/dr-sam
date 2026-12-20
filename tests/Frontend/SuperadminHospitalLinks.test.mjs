import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../public/js/superadmin-hospital-links.js', import.meta.url), 'utf8');

test('changing the Klini hospital submits only the directory GET form', () => {
    let submitted = 0;
    const form = { method: 'get', requestSubmit: () => { submitted++; } };
    const hospital = new EventTarget();
    hospital.form = form;
    runInNewContext(script, { document: { querySelector: selector => selector === '[data-hospital-links-unit]' ? hospital : null } });

    assert.equal(submitted, 0);
    hospital.dispatchEvent(new Event('change'));
    assert.equal(submitted, 1);
});

test('the script does not auto-submit a form that changes data', () => {
    const hospital = new EventTarget();
    hospital.form = { method: 'post', requestSubmit: () => assert.fail('POST must not be submitted') };
    runInNewContext(script, { document: { querySelector: selector => selector === '[data-hospital-links-unit]' ? hospital : null } });
    hospital.dispatchEvent(new Event('change'));
});

test('typing queries the full directory and requires an explicit destination selection', async () => {
    const element = () => Object.assign(new EventTarget(), {
        value: '', hidden: true, textContent: '', attrs: {},
        setAttribute(key, value) { this.attrs[key] = value; },
        removeAttribute(key) { delete this.attrs[key]; },
        focus() {},
        replaceChildren(...children) { this.children = children; },
        append(child) { this.children.push(child); },
        scrollIntoView() {},
    });
    const input = element(), destination = element(), results = element(), status = element();
    const picker = element(), fallback = element(), native = element();
    const form = new EventTarget();
    form.querySelector = () => fallback;
    fallback.querySelector = () => native;
    input.form = form;
    picker.dataset = { searchUrl: '/hospitales', previousId: '99' };
    const trigger = element(), value = element(), menu = element(), more = element();
    picker.querySelector = selector => ({ '[data-hospital-links-search]': input, '[data-hospital-links-destination-id]': destination,
        '[data-hospital-links-trigger]': trigger, '[data-hospital-links-value]': value, '[data-hospital-links-menu]': menu, '[data-hospital-links-more]': more,
        '[role="listbox"]': results, '[role="status"]': status })[selector];
    const fetched = [];
    const flush = () => new Promise(resolve => setTimeout(resolve, 15));
    runInNewContext(script, {
        document: { querySelector: selector => selector === '[data-hospital-links-picker]' ? picker : null, createElement: element },
        window: { location: { href: 'http://localhost/' } }, URL, AbortController, clearTimeout,
        setTimeout: callback => setTimeout(callback, 0),
        fetch: async url => {
            const q = url.searchParams.get('q'), page = url.searchParams.get('page');
            fetched.push([q, page]);
            const item = q ? { id: 99, name: 'Hospital Municipal Temoaya' } : { id: Number(page), name: `Hospital ${page}` };
            return { ok: true, json: async () => ({ items: [item], more: !q && page === '1' }) };
        },
    });
    trigger.dispatchEvent(new Event('click'));
    await flush();
    assert.equal(menu.hidden, false);
    assert.deepEqual(fetched[0], [null, '1']);
    assert.equal(more.hidden, false);
    more.dispatchEvent(new Event('click'));
    await flush();
    assert.deepEqual(fetched[1], [null, '2']);
    assert.equal(results.children.length, 2);
    input.value = 'Temoaya';
    input.dispatchEvent(new Event('input'));
    await flush();
    assert.deepEqual(fetched[2], ['Temoaya', '1']);
    assert.equal(destination.value, '');
    assert.match(results.children[0].textContent, /Destino anterior/);
    const key = new Event('keydown', { cancelable: true });
    Object.defineProperty(key, 'key', { value: 'ArrowDown' });
    input.dispatchEvent(key);
    const enter = new Event('keydown', { cancelable: true });
    Object.defineProperty(enter, 'key', { value: 'Enter' });
    input.dispatchEvent(enter);
    assert.equal(destination.value, '99');
    assert.equal(enter.defaultPrevented, true);
    assert.equal(menu.hidden, true);
    assert.match(value.textContent, /Temoaya/);
});
