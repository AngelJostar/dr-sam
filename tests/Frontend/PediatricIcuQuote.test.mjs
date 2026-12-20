import test from 'node:test';
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFileSync} from 'node:fs';

const require = createRequire(import.meta.url);
let JSDOM;
try { ({JSDOM} = require(process.env.QUOTE_TEST_DOM || 'jsdom')); } catch {}

test('recipe, presentation search, backend pricing and preview do not submit until confirmed', {skip: !JSDOM}, async () => {
    const view = readFileSync(new URL('../../resources/views/pediatric-icu/partials/quote-form.blade.php', import.meta.url), 'utf8');
    const js = readFileSync(new URL('../../public/js/pediatric-icu-quote.js', import.meta.url), 'utf8');
    const form = view.slice(view.indexOf('<form class="npt-quote-form'), view.indexOf('</form>') + 7)
        .replace(/\{\{[^}]*\}\}|@foreach[^\n]*|@endforeach|@selected\([^\n]*?\)/g, '')
        .replace('@csrf', '<input name="_token" value="test-csrf">');
    const dom = new JSDOM(form, {url: 'http://klini.test', runScripts: 'outside-only'});
    const {window} = dom;
    try {
        const {document} = window;
        const get = key => document.querySelector(`[data-quote-${key}]`);
        const root = document.querySelector('form');
        root.dataset.previewUrl = '/preview'; root.dataset.submissionId = 'test-submission'; root.action = '/store';
        get('patient').innerHTML = '<option value="7" data-name="Paciente" data-surnames="QA" data-platform="UCI-TEST">Paciente QA</option>';
        get('catalog').textContent = JSON.stringify([
            {product_id: 1, id: 10, name: 'Componente QA', brand: 'Marca A', presentation: 'Frasco A', unit: 'ml', unit_price: 2},
            {product_id: 1, id: 11, name: 'Componente QA', brand: 'Marca B', presentation: 'Frasco B', unit: 'frasco', unit_price: 20, container_ml: 10},
            {product_id: 2, id: 12, name: 'Otro medicamento', brand: 'Marca C', presentation: 'Frasco C', unit: 'ml', unit_price: 3},
        ]);
        const calls = [];
        window.fetch = async (url, options) => {
            const sent = JSON.parse(options.body);
            calls.push({url, sent});
            if (url.endsWith('/store')) return {ok: false, json: async () => ({errors: {quote: ['La tarifa cambió.']}})};
            const row = sent.mixtures[0].items[0];
            const bottle = row.presentation_id === 11;
            return {ok: true, json: async () => ({pricing: {pricing_token: 'revisión-qa', subtotal: 23, vat: 2, total: 25, mixture_totals: {1: 25},
                lines: [{mixture_number: 1, presentation_id: row.presentation_id, description: 'Componente QA', presentation: 'Presentación de prueba',
                    unit: bottle ? 'frasco' : 'ml', unit_price: bottle ? 20 : 2, quantity: row.quantity, total: 20},
                {mixture_number: 1, description: 'Servicio de mezclado', quantity: 1, unit: 'servicio', unit_price: 5, total: 5}]}, document: {date: '27 de julio'}})};
        };
        get('error').scrollIntoView = () => {};
        const waitFor = async predicate => {
            const deadline = Date.now() + 2500;
            while (!predicate() && Date.now() < deadline) await new Promise(resolve => setTimeout(resolve, 20));
            assert.ok(predicate());
        };
        const input = (element, value) => { element.value = value; element.dispatchEvent(new window.Event('input', {bubbles: true})); };
        const search = (element, term) => { element.focus(); input(element, term); };
        const options = scope => [...scope.querySelectorAll('[role=option]')];
        window.eval(js);
        assert.equal(get('patient-platform').value, 'UCI-TEST');
        assert.equal(get('send').hidden, true);

        // Paso 1: la receta usa un buscador con lista de resultados y no avanza hasta estar completa.
        assert.equal(get('next').disabled, true);
        const medicine = get('groups').querySelector('input[type=search]');
        search(medicine, 'compon');
        assert.deepEqual(options(get('groups')).map(option => option.textContent), ['Componente QA']);
        options(get('groups'))[0].click();
        assert.equal(medicine.value, 'Componente QA');
        assert.equal(get('next').disabled, true);
        input(get('groups').querySelector('input[type=number]'), '8');
        assert.equal(get('next').disabled, false);
        get('next').click();

        // Paso 2: las presentaciones se buscan y agregan; no se preselecciona ninguna ni se consulta el precio sin ellas.
        assert.equal(get('detail').hidden, false);
        assert.equal(calls.length, 0);
        assert.equal(get('next').disabled, true);
        assert.match(get('presentations').textContent, /Componente QA8 mL/);
        const presentationSearch = get('presentations').querySelector('input[type=search]');
        // Solo se ofrecen las presentaciones del medicamento de la receta.
        search(presentationSearch, 'marca');
        assert.deepEqual(options(get('presentations')).map(option => option.querySelector('small').textContent), ['Marca A · Frasco A', 'Marca B · Frasco B']);
        search(presentationSearch, 'marca c');
        assert.equal(options(get('presentations')).length, 0);
        assert.match(get('presentations').textContent, /Sin coincidencias/);
        assert.doesNotMatch(get('presentations').textContent, /Otro medicamento/);
        search(presentationSearch, 'marca b');
        assert.equal(options(get('presentations')).length, 1);
        assert.match(options(get('presentations'))[0].textContent, /Marca B · Frasco B/);
        options(get('presentations'))[0].click();
        assert.equal(get('presentations').querySelectorAll('tbody tr').length, 1);
        assert.equal(calls.length, 0);
        // La misma presentación no se puede agregar dos veces; otra del mismo medicamento sí.
        search(get('presentations').querySelector('input[type=search]'), 'componente');
        assert.deepEqual(options(get('presentations')).map(option => option.getAttribute('aria-disabled')), ['false', 'true']);
        input(get('presentations').querySelector('.npt-quote-qty input'), '1');
        await waitFor(() => calls.length === 1 && !get('grand-total').hidden);
        assert.deepEqual(calls[0].sent.mixtures[0].recipe, [{medicine: 'Componente QA', volume_ml: '8'}]);
        assert.deepEqual(calls[0].sent.mixtures[0].items, [{product_id: 1, presentation_id: 11, quantity: '1'}]);
        assert.match(get('presentations').textContent, /Servicio de mezclado/);
        get('next').click();
        assert.equal(get('preview').hidden, false);
        assert.match(get('preview').textContent, /\$25\.00/);
        assert.match(get('recipient').textContent, /Paciente · QA · UCI-TEST/);
        assert.equal(calls.length, 1);
        get('send').click();
        await waitFor(() => !get('error').hidden);
        assert.equal(calls[1].sent.patient_id, '7');
        assert.equal(calls[1].sent.pricing_token, 'revisión-qa');
        assert.match(get('error').textContent, /tarifa cambió/);
        get('back').click();
        assert.equal(get('detail').hidden, false);
        await waitFor(() => calls.length === 3 && !get('grand-total').hidden);
    } finally {
        window.close();
    }
});
