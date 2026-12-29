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

test('legacy user links open the access workspace only for an authorized administrator', () => {
  for (const authorized of [true, false]) {
    const {context, run} = runtime({canEdit: authorized});
    context.location.hash = '#usuarios';
    let redirect;
    context.window.location.replace = url => { redirect = url; };
    run(moduleScript);
    assert.equal(redirect, authorized ? '/superadmin/centro-oncologico/accesos' : undefined);
    if (!authorized) assert.equal(run('centralSection'), 'agenda');
  }
});

test('all imported sections render with Klini access and without the simulated account editor', () => {
  const {run,element} = runtime();
  run(moduleScript);
  for (const [section, title] of Object.entries({agenda:'Agenda de infusiones',pacientes:'Pacientes',aseguradoras:'Aseguradoras',administracion:'Administración',comisiones:'Comisiones',catalogo:'Catálogo y listas de precios',users:'Usuarios y accesos'})) {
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

const listKey = 'klini.oncologia.lista.v1.nube';
const listValue = {id:'nube',name:'Convenio renovado',category:'Oncológicos',type:'Convenio',active:false,
  central:'CDMX',warehouse:'Almacén Norte',institutions:['Institución Uno'],hospitals:['Hospital Dos'],createdAt:null};

test('list overview searches metadata and combines status and column filters', () => {
  const {run,element} = runtime({records:{[listKey]:{value:listValue,version:1}}});
  run(moduleScript);
  run("centralSection='catalogo';binderTab='listas';render()");
  assert.match(element('#app').innerHTML, /Instituciones asignadas/);
  assert.match(element('#app').innerHTML, /data-list-view="general"/);
  assert.doesNotMatch(element('#app').innerHTML, /Ácido fólico/);
  assert.equal(run('binderFilteredRows().length'), 2);
  run("binderState().search='institucion uno'");
  assert.equal(run('binderFilteredRows()[0].id'), 'nube');
  run("binderState().status='active'");
  assert.equal(run('binderFilteredRows().length'), 0);
  run("binderState().status='inactive';binderState().selections.set('warehouse',new Set(['Almacén Norte']))");
  assert.equal(run('binderFilteredRows().length'), 1);
  run("binderState().selections.set('category',new Set(['Nutricionales']))");
  assert.equal(run('binderFilteredRows().length'), 0);
});

test('opening a list preserves its saved prices and returning preserves overview filters', () => {
  const {run,element} = runtime({records:{[listKey]:{value:listValue,version:1},[priceKey]:{value:{cents:55500,validFrom:'2026-12-11'},version:2}}});
  element('binder-sheet').focus = () => {};
  run(moduleScript);
  run("centralSection='catalogo';binderTab='listas';binderState().search='general';binderShowList('general')");
  assert.match(element('#app').innerHTML, /Volver a listas de precios/);
  assert.equal(run("binderReadPrice('cat-001','general',binderStoredPrice('"+priceKey+"')).cents"), 55500);
  assert.equal(run("binderReadPrice('cat-001','nube',null).cents"), 45500);
  run('binderShowList(null)');
  assert.equal(run('binderState().search'), 'general');
  assert.equal(run('binderFilteredRows().length'), 1);
});

test('new saved lists survive reload, escape metadata and start without copied prices', async () => {
  const newKey = 'klini.oncologia.lista.v1.lista-nueva';
  const value = {...listValue,id:'lista-nueva',name:'<img src=x onerror=alert(1)>',active:true,createdAt:'2026-12-11'};
  const {run} = runtime({records:{[newKey]:{value,version:1}}});
  run(moduleScript);
  run("binderTab='listas'");
  assert.equal(run('binderPriceLists().length'), 3);
  const markup = run('binderListsPage()');
  assert.match(markup, /&lt;img src=x onerror=alert\(1\)&gt;/);
  assert.doesNotMatch(markup, /<img src=x/);
  assert.equal(run("binderReadPrice('cat-001','lista-nueva',null)"), null);
  assert.equal(run("binderPriceRows('lista-nueva',binderProducts())[0].price"), 'Sin registrar');
});
