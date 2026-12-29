import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../public/js/pediatric-icu-board-refresh.js', import.meta.url), 'utf8');

test('refreshes the current filtered table without navigating or overwriting a focused row', async () => {
    const table = new EventTarget();
    const rows = { innerHTML: 'Pendiente', closest: () => table, contains: node => node === 'row' };
    const pager = { innerHTML: '', contains: () => false };
    const total = { textContent: '1' };
    const counter = { textContent: '1', dataset: { icuLiveCount: 'pending' } };
    const endpoint = '/uci-pediatrica/estado-del-tablero?unit=3&state=pending';
    const board = { dataset: { icuLiveBoard: endpoint }, querySelector: selector => ({
        '[data-icu-live-rows]': rows, '[data-icu-live-pager]': pager, '[data-icu-live-total]': total,
    })[selector] };
    let tick, fetches = 0, updates = 0;
    table.addEventListener('icu:rows-updated', () => { updates++; });
    const document = {
        hidden: false, activeElement: 'row',
        querySelector: selector => selector === '[data-icu-live-board]' ? board : null,
        querySelectorAll: () => [counter], addEventListener() {},
    };
    runInNewContext(script, {
        document, Event, AbortSignal, clearInterval,
        setInterval: (callback, delay) => { tick = callback; assert.equal(delay, 4000); },
        fetch: async url => {
            assert.equal(url, endpoint);
            fetches++;
            return { ok: true, json: async () => ({ counts: { pending: 0 }, total: 2, rows: 'Aceptada', pager: 'Siguiente' }) };
        },
    });

    await tick();
    assert.equal(rows.innerHTML, 'Pendiente');
    document.activeElement = null;
    await tick();
    assert.equal(rows.innerHTML, 'Aceptada');
    assert.equal(pager.innerHTML, 'Siguiente');
    assert.equal(counter.textContent, '0');
    assert.equal(total.textContent, '2');
    await tick();
    assert.equal(updates, 1);
    document.hidden = true;
    await tick();
    assert.equal(fetches, 3);
});
