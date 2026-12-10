import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';

const storageScript = readFileSync(new URL('../../public/js/oncology-storage.js', import.meta.url), 'utf8');
const moduleScript = readFileSync(new URL('../../public/js/oncology-center.js', import.meta.url), 'utf8');
const priceKey = 'klini.oncologia.precio.v1.general.cat-001';

function runtime({ canEdit = true, records = {}, fetch = async () => ({ok:true,json:async()=>({value:{cents:500,validFrom:'2026-12-10'},version:1})}) } = {}) {
  const elements = new Map();
  const element = key => {
    if (!elements.has(key)) elements.set(key, {innerHTML:'',classList:{toggle(){}},addEventListener(){},setAttribute(){}});
    return elements.get(key);
  };
  element('oncology-context').textContent = JSON.stringify({canEdit,records,saveUrl:'/centro-oncologico/records',csrf:'test-token',accessUrl:canEdit?'/superadmin/centro-oncologico/accesos':null});
  const context = createContext({
    document:{getElementById:element,querySelector:element,querySelectorAll:()=>[],addEventListener(){}},
    window:{addEventListener(){},location:{assign(){}}},location:{href:'http://klini.test/centro-oncologico',hash:''},
    history:{replaceState(){}},navigator:{},URL,AbortController,structuredClone,setTimeout,clearTimeout,fetch,
  });
  runInContext(storageScript, context);
  return {context,element,run:source=>runInContext(source,context)};
}

test('server acknowledgement is required before caching a saved change', async () => {
  let finish;
  let request;
  const {run} = runtime({fetch: async (url, options) => {
    request = {url, ...options};
    return new Promise(resolve => { finish = resolve; });
  }});
  const pending = run(`oncologyStorage.setItem('${priceKey}', JSON.stringify({cents:500,validFrom:'2026-12-10'}))`);
  assert.equal(run(`oncologyStorage.getItem('${priceKey}')`), null);
  assert.equal(JSON.parse(request.body).version, 0);
  assert.equal(request.headers['X-CSRF-TOKEN'], 'test-token');
  finish({ok:true,json:async()=>({value:{cents:500,validFrom:'2026-12-10'},version:1})});
  await pending;
  assert.equal(JSON.parse(run(`oncologyStorage.getItem('${priceKey}')`)).cents, 500);
});

test('read-only access makes no write request, and rejected writes retain server data', async () => {
  const read = runtime({canEdit:false, fetch:()=>assert.fail('read-only access sent a request')});
  await assert.rejects(read.run(`oncologyStorage.setItem('${priceKey}', '{}')`), /consulta/);
  const conflict = runtime({records:{[priceKey]:{value:{cents:500},version:3}},fetch:async()=>({ok:false,status:409,json:async()=>({message:'Los datos cambiaron en otra sesión.'})})});
  await assert.rejects(conflict.run(`oncologyStorage.setItem('${priceKey}', '{"cents":999}')`), /otra sesión/);
  assert.equal(JSON.parse(conflict.run(`oncologyStorage.getItem('${priceKey}')`)).cents, 500);
});

test('all imported sections render with Klini access and without the simulated account editor', () => {
  const {run,element} = runtime();
  run(moduleScript);
  for (const [section, title] of Object.entries({agenda:'Agenda de infusiones',pacientes:'Pacientes',aseguradoras:'Aseguradoras',administracion:'Administración',comisiones:'Comisiones',catalogo:'Catálogo y listas de precios',users:'Usuarios y autorizaciones'})) {
    run(`centralSection='${section}';render()`);
    assert.ok(element('#app').innerHTML.includes(title), section);
  }
  run("view='local';tab='agenda';render()");
  assert.match(element('#app').innerHTML, /Agenda por sillón/);
  run("tab='admin';render()");
  assert.match(element('#app').innerHTML, /Horario de atención/);
  assert.equal(run('typeof writeDirectory'), 'undefined');
});

test('empty server hours remain an object and a failed schedule write restores the visible data', async () => {
  let body;
  const {run} = runtime({records:{'klini.centro-oncologico.demo.2':{value:{visits:[],blocks:[],hours:[]},version:1}},fetch:async(url,options)=>{
    body=JSON.parse(options.body);
    return {ok:false,status:409,json:async()=>({message:'Recarga la página.'})};
  }});
  run(moduleScript);
  const message = await run("update(() => {data.hours['valle|2026-12-10']={start:480,end:1080,closed:false};return '';})");
  assert.equal(body.value.hours['valle|2026-12-10'].start, 480);
  assert.equal(message, 'Recarga la página.');
  assert.equal(run('Object.keys(data.hours).length'), 0);
});
