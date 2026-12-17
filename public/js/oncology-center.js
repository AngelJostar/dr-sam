"use strict";

const iconPaths = {
  funnel: 'M3 5h18l-7 8v6l-4 2v-8z',
  commission: 'M6 18L18 6 M9 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M19 17a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
  catalogBook: 'M4 5h12.5l3.5 3.5V20H4z M8 5v15 M12 9h3 M12 13h4',
  download: 'M12 3v12m-5-5 5 5 5-5 M4 17v3h16v-3',
  fileFolder: 'M3 7V5a1 1 0 0 1 1-1h5l2 3h9a1 1 0 0 1 1 1v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z',
  patient: 'M15 8a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2',
  shield: 'M12 3l8 3v5c0 5-3 8-8 10-5-2-8-5-8-10V6z M8.5 11.5l2.4 2.4 4.6-4.8',
  settings: 'M4 7h7m4 0h5 M4 17h3m4 0h9 M15 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M11 17a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
  users: 'M16 20v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M14 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0 M17 4a4 4 0 0 1 0 7 M20 20v-2a4 4 0 0 0-2-3.5',
  plus: 'M12 5v14M5 12h14',
  calendar: 'M4 7h16v13H4z M4 10h16 M8 4v5 M16 4v5',
  network: 'M4 20v-7h6v7 M14 20V8h6v12 M7 9V5h9',
  site: 'M5 21V4h11v17 M16 10h4v11 M3 21h18 M8 8h1 M12 8h1 M8 12h1 M12 12h1 M8 16h1 M12 16h1',
  left: 'm14 6-6 6 6 6',
  right: 'm9 6 6 6-6 6',
  arrow: 'M5 12h14m-5-5 5 5-5 5',
  x: 'm6 6 12 12M18 6 6 18',
  search: 'M16 16l5 5 M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0',
  room: 'M5 21V5h14v16M9 12h1M3 21h18'
};
function icon(key) {
  return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + iconPaths[key] + '"/></svg>';
}
const branches = [{
  id: 'valle',
  name: 'Del Valle',
  chairs: 4
}, {
  id: 'roma',
  name: 'Roma',
  chairs: 3
}, {
  id: 'satelite',
  name: 'Satélite',
  chairs: 3
}];
const durations = [30, 60, 90, 120, 150, 180, 240];
const people = ['Mariana Ríos', 'Daniel Soto', 'Elena Ruiz', 'Diego Ruiz', 'Sofía Lara', 'Martín Vega', 'Ana Mora', 'Paula Solís', 'Daniel Luna', 'Lucía Torres', 'Pablo Ortiz', 'Irene Gil', 'Mateo Rojas', 'Andrea Paz'];
const DEMO_DATE = '2026-12-08',
  STORE = 'klini.centro-oncologico.demo.2',
  states = ['Confirmada', 'En sala', 'Finalizada'];
const appointments = [['a1', 0, 'valle', 1, 480, 600, 2], ['a2', 1, 'roma', 1, 630, 750, 0], ['a3', 2, 'valle', 2, 540, 720, 1], ['a4', 3, 'satelite', 1, 570, 690, 1], ['a5', 4, 'roma', 2, 600, 690, 1], ['a6', 5, 'valle', 3, 660, 780, 0], ['a7', 6, 'satelite', 2, 720, 810, 0], ['a8', 7, 'valle', 1, 780, 900, 0], ['a9', 8, 'roma', 1, 840, 960, 0], ['a10', 9, 'satelite', 3, 900, 990, 0]].map(([id, patient, branch, chair, start, end, status]) => ({
  id,
  patient,
  branch,
  chair,
  start,
  end,
  status,
  date: DEMO_DATE
}));
function seed() {
  return {
    visits: appointments.map(v => ({
      ...v
    })),
    blocks: [],
    hours: {}
  };
}
let storageUnavailable = false;
function readData() {
  try {
    const v = oncologyStorage.getItem(STORE);
    const saved = v ? JSON.parse(v) : seed();
    return {...saved, hours: {...saved.hours}};
  } catch {
    storageUnavailable = true;
    return seed();
  }
}
let data = readData(),
  view = 'central',
  date = DEMO_DATE,
  centralBranch = 'all',
  localBranch = 'valle',
  tab = 'agenda',
  wantedDuration = 60,
  search = '',
  statusFilter = 'all';
const app = document.querySelector('#app'),
  dialog = document.querySelector('#booking'),
  bookForm = document.querySelector('#book-form');
const branchBy = id => branches.find(b => b.id === id),
  dayBranch = (v, b, d) => v.branch === b && v.date === d;
const time = n => String(Math.floor(n / 60)).padStart(2, '0') + ':' + String(n % 60).padStart(2, '0');
const minutes = t => /^\d{2}:\d{2}$/.test(t) ? Number(t.slice(0, 2)) * 60 + Number(t.slice(3)) : NaN;
const overlaps = (a, b, c, d) => a < d && c < b;
const dayHours = (b, d) => data.hours[b + '|' + d] || {
  start: 480,
  end: 1080,
  closed: false
};
const escapeHTML = s => String(s).replace(/[<>&"']/g, c => ({
  '<': '&lt;',
  '>': '&gt;',
  '&': '&amp;',
  '"': '&quot;',
  "'": '&#39;'
})[c]);
const num = n => new Intl.NumberFormat('es-MX', {
  maximumFractionDigits: 1
}).format(n);
function dateLabel(d) {
  return new Intl.DateTimeFormat('es-MX', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    year: 'numeric'
  }).format(new Date(d + 'T12:00:00'));
}
function shiftDate(d, by) {
  const day = new Date(d + 'T12:00:00');
  day.setDate(day.getDate() + by);
  return [day.getFullYear(), String(day.getMonth() + 1).padStart(2, '0'), String(day.getDate()).padStart(2, '0')].join('-');
}
function options(items, selected) {
  return items.map(([value, label]) => '<option value="' + escapeHTML(value) + '"' + (String(value) === String(selected) ? ' selected' : '') + '>' + escapeHTML(label) + '</option>').join('');
}
function hoursText(h) {
  return h.closed ? 'Cerrada' : time(h.start) + '–' + time(h.end);
}
function visits(b, d) {
  return data.visits.filter(v => dayBranch(v, b, d));
}
function blocks(b, d) {
  return data.blocks.filter(v => dayBranch(v, b, d));
}
function resources(b, d) {
  return visits(b, d).concat(blocks(b, d));
}
function newId() {
  return window.crypto?.randomUUID?.() || String(Date.now()) + '-' + Math.random().toString(36).slice(2);
}
function notify(s) {
  const messageDialog = document.querySelector('#oncology-message');
  document.querySelector('#oncology-message-text').textContent = s;
  if (!messageDialog.open) messageDialog.showModal();
}
document.querySelectorAll('[data-close-oncology-message]').forEach(button => {
  button.addEventListener('click', () => document.querySelector('#oncology-message').close());
});
async function update(fn) {
  if (!oncologyContext.canEdit) return 'Tu acceso es de consulta.';
  data = readData();
  const previous = structuredClone(data);
  const error = fn();
  if (error) { data = previous; return error; }
  try {
    await oncologyStorage.setItem(STORE, JSON.stringify(data));
    data = readData();
    return '';
  } catch (problem) {
    data = previous;
    return problem.message;
  }
}
function isSlot(b, d, c, start, end, patient) {
  const h = dayHours(b, d);
  if (h.closed || start < h.start || end > h.end || start >= end || c < 1 || c > branchBy(b).chairs) return false;
  return !resources(b, d).some(a => a.chair === c && overlaps(start, end, a.start, a.end)) && !data.visits.some(v => v.date === d && v.patient === patient && overlaps(start, end, v.start, v.end));
}
function availableChairs(b, d, start, duration, patient) {
  return Array.from({
    length: branchBy(b).chairs
  }, (_, i) => i + 1).filter(c => isSlot(b, d, c, start, start + duration, patient));
}
function availableStarts(b, d, duration, patient) {
  const list = [],
    h = dayHours(b, d);
  if (h.closed) return list;
  for (let s = h.start; s + duration <= h.end; s += 30) {
    if (availableChairs(b, d, s, duration, patient).length) list.push(s);
  }
  return list;
}
function statCard(b) {
  const h = dayHours(b.id, date),
    total = h.closed ? 0 : b.chairs * (h.end - h.start),
    reserved = visits(b.id, date).reduce((s, v) => s + v.end - v.start, 0),
    blocked = blocks(b.id, date).reduce((s, v) => s + v.end - v.start, 0),
    capacity = Math.max(0, total - blocked),
    free = Math.max(0, capacity - reserved),
    load = capacity ? Math.round(100 * reserved / capacity) : 0;
  const first = availableStarts(b.id, date, wantedDuration, -1)[0];
  return '<article class="sitecard"><div class="cardhead"><div><h3>' + b.name + '</h3><small>' + b.chairs + ' sillones · ' + hoursText(h) + '</small></div><span class="mark">' + icon('site') + '</span></div><div class="statsline"><strong>' + num(free / 60) + '</strong><span>horas-sillón libres</span></div><div class="meter" aria-hidden="true"><i style="width:' + load + '%"></i></div><div class="firstslot">' + (first === undefined ? '<span class="dim">Sin horario continuo</span>' : '<button class="slot-btn" data-open-slot="' + b.id + '" data-start="' + first + '" aria-label="Agendar en ' + b.name + ' a las ' + time(first) + '">Primer horario · ' + time(first) + ' ' + icon('plus') + '</button>') + '</div><div class="cardfoot"><span>' + load + ' % ocupado</span><button class="textbtn" data-site="' + b.id + '">Ver sucursal ' + icon('arrow') + '</button></div></article>';
}
function dateControl() {
  return '<div class="date-nav"><button class="icon-button" data-day="-1" aria-label="Día anterior">' + icon('left') + '</button><label class="date-field">' + icon('calendar') + dateLabel(date) + '<input type="date" id="day" aria-label="Fecha de la agenda" value="' + date + '"></label><button class="icon-button" data-day="1" aria-label="Día siguiente">' + icon('right') + '</button></div>';
}
function branchControl() {
  return '<label class="select">' + icon('site') + '<select id="branch" aria-label="Sucursal">' + options((view === 'central' ? [['all', 'Todas las sucursales']] : []).concat(branches.map(b => [b.id, b.name])), view === 'central' ? centralBranch : localBranch) + '</select></label>';
}
function hero() {
  const central = view === 'central',
    b = branchBy(localBranch);
  return '<div class="hero"><div><p class="kicker">' + (central ? 'Operación central' : 'Control de sucursal') + '</p><h1>' + (central ? 'Agenda de infusiones' : 'Sucursal ' + b.name) + '<i>.</i></h1><p class="sub">' + (central ? 'Disponibilidad y citas de la red oncológica.' : b.chairs + ' sillones · ' + hoursText(dayHours(b.id, date))) + '</p></div><button class="primary" data-new>' + icon('plus') + 'Agendar infusión</button></div><div class="toolbar">' + dateControl() + branchControl() + '</div>';
}
function scheduleRows() {
  let rows = data.visits.filter(v => v.date === date && (view === 'central' ? centralBranch === 'all' || v.branch === centralBranch : v.branch === localBranch) && (statusFilter === 'all' || Number(statusFilter) === v.status));
  const norm = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  rows = rows.filter(v => norm(people[v.patient]).includes(norm(search))).sort((a, b) => a.start - b.start || a.chair - b.chair);
  const local = view === 'local';
  return {
    count: rows.length,
    html: rows.length ? '<table><thead><tr><th>Horario</th><th>Paciente</th>' + (local ? '' : '<th>Sucursal</th>') + '<th>Sillón</th><th>Estado</th>' + (local ? '<th>Acción</th>' : '') + '</tr></thead><tbody>' + rows.map(v => '<tr><td class="range">' + time(v.start) + ' – ' + time(v.end) + '</td><td class="name">' + people[v.patient] + '</td>' + (local ? '' : '<td>' + branchBy(v.branch).name + '</td>') + '<td>' + String(v.chair).padStart(2, '0') + '</td><td><span class="status s' + v.status + '">' + states[v.status] + '</span></td>' + (local ? '<td>' + (v.status < 2 ? '<button class="mini" data-advance="' + escapeHTML(v.id) + '" data-stage="' + v.status + '">' + (v.status === 0 ? 'Registrar ingreso' : 'Finalizar') + '</button>' : '<span class="dim">—</span>') + '</td>' : '') + '</tr>').join('') + '</tbody></table>' : '<div class="empty">No hay citas que coincidan con esta vista.</div>'
  };
}
function agendaTable() {
  const t = scheduleRows();
  return '<section class="surface"><div class="sectionhead"><div><h2>Citas del día</h2></div><div class="cluster"><label class="search">' + icon('search') + '<input id="patient-search" type="search" placeholder="Buscar paciente" aria-label="Buscar paciente" value="' + escapeHTML(search) + '"></label><label class="select"><select id="status-filter" aria-label="Filtrar por estado">' + options([['all', 'Todos los estados'], ...states.map((s, i) => [i, s])], statusFilter) + '</select></label></div></div><div id="table-body" class="tablewrap">' + t.html + '</div><div class="panel-foot" id="count">' + t.count + ' ' + (t.count === 1 ? 'cita' : 'citas') + '</div></section>';
}
function centralContent() {
  return '<div class="sectionhead"><h2>Disponibilidad por sucursal</h2><label class="select duration"><span>Duración</span><select id="find-duration" aria-label="Duración para buscar disponibilidad">' + options(durations.map(n => [n, n + ' min']), wantedDuration) + '</select></label></div><section class="cards">' + branches.filter(b => centralBranch === 'all' || b.id === centralBranch).map(statCard).join('') + '</section>' + agendaTable();
}
function timeline() {
  const b = branchBy(localBranch),
    h = dayHours(b.id, date);
  if (h.closed) return '<section class="surface"><div class="empty">La sucursal está cerrada en esta fecha.</div></section>';
  const pct = v => 100 * (v - h.start) / (h.end - h.start),
    items = resources(b.id, date),
    marks = [h.start];
  for (let t = h.start + 120; t < h.end - 30; t += 120) marks.push(t);
  marks.push(h.end);
  const slots = Array.from({
    length: b.chairs
  }, (_, i) => {
    const n = i + 1;
    return '<div class="g-row"><span class="g-label">Sillón ' + String(n).padStart(2, '0') + '</span><div class="track" style="--step:' + 100 * 60 / (h.end - h.start) + '%">' + items.filter(v => v.chair === n).map(v => {
      const block = v.patient === undefined,
        display = block ? 'Bloqueado' : people[v.patient],
        desc = display + ' · ' + time(v.start) + '–' + time(v.end);
      return '<span title="' + escapeHTML(desc) + '" class="slot ' + (block ? 'blocked' : 's' + v.status) + '" style="left:' + pct(v.start) + '%;width:calc(' + (pct(v.end) - pct(v.start)) + '% - 2px)">' + display + '</span>';
    }).join('') + '</div></div>';
  }).join('');
  return '<section class="surface"><div class="sectionhead"><h2>Agenda por sillón</h2></div><div class="timeline-wrap"><div class="timeline"><div class="g-row g-head"><span></span><div class="ticks">' + marks.map(t => '<span style="left:' + pct(t) + '%">' + time(t) + '</span>').join('') + '</div></div>' + slots + '</div></div></section>';
}
function adminContent() {
  const h = dayHours(localBranch, date),
    b = branchBy(localBranch),
    bl = blocks(localBranch, date).slice().sort((a, b) => a.start - b.start);
  return '<div class="admin"><section class="box"><h2>Horario de atención</h2><p>Horario de ' + b.name + ' para la fecha seleccionada.</p><form id="hours-form"><div class="formgrid"><label class="field">Apertura<input id="open-time" type="time" step="1800" value="' + time(h.start) + '" required></label><label class="field">Cierre<input id="close-time" type="time" step="1800" value="' + time(h.end) + '" required></label></div><label class="check"><input type="checkbox" id="closed" ' + (h.closed ? 'checked' : '') + '>Cerrar la sucursal este día</label><p class="error" id="hours-error" role="alert"></p><button class="soft" type="submit">Guardar horario</button></form></section><section class="box"><h2>Bloquear un sillón</h2><p>El intervalo reservado se descuenta de la disponibilidad.</p><form id="block-form"><div class="formgrid"><label class="field full">Sillón<select id="block-chair">' + options(Array.from({
    length: b.chairs
  }, (_, i) => [i + 1, 'Sillón ' + String(i + 1).padStart(2, '0')]), 1) + '</select></label><label class="field">Desde<input type="time" id="block-start" step="1800" value="' + time(h.start) + '" required></label><label class="field">Hasta<input type="time" id="block-end" step="1800" value="' + time(Math.min(h.start + 60, h.end)) + '" required></label></div><p class="error" role="alert" id="block-error"></p><button class="soft" type="submit" ' + (h.closed ? 'disabled' : '') + '>Bloquear horario</button></form><h3>Bloqueos del día</h3>' + (bl.length ? bl.map(v => '<div class="blockline"><span>Sillón ' + String(v.chair).padStart(2, '0') + ' · ' + time(v.start) + '–' + time(v.end) + '</span><button class="mini" data-release="' + escapeHTML(v.id) + '">Liberar</button></div>').join('') : '<p class="small">Sin bloqueos registrados.</p>') + '</section></div>';
}
function render() {
  closeRegisterFilter();
  app.classList.toggle('binder-wide', view === 'central' && centralSection === 'catalogo');
  document.querySelectorAll('[data-view]').forEach(button => button.setAttribute('aria-pressed', button.dataset.view === view));
  if (view === 'central') {
    let content;
    if (centralSection === 'agenda') content = hero() + centralContent();else if (centralSection === 'users') content = usersPage();else if (centralSection === 'comisiones') content = comisionesPage();else if (centralSection === 'catalogo') content = binderPage();else content = centralCatalogPage(centralSection);
    app.innerHTML = centralNav() + content;
    applyOncologyPermissions();
    return;
  }
  app.innerHTML = hero() + '<div class="local-tabs"><button data-tab="agenda" aria-pressed="' + (tab === 'agenda') + '">Agenda</button><button data-tab="admin" aria-pressed="' + (tab === 'admin') + '">Administración</button></div>' + (tab === 'agenda' ? timeline() + agendaTable() : adminContent());
  applyOncologyPermissions();
}
function openBooking(preferredBranch, preferredStart) {
  if (!oncologyContext.canEdit) { notify('Tu acceso es de consulta.'); return; }
  if (!storageUnavailable) data = readData();
  const b = preferredBranch || (view === 'local' ? localBranch : centralBranch === 'all' ? 'valle' : centralBranch);
  bookForm.innerHTML = '<div class="formgrid"><label class="field full">Paciente<select name="patient" required>' + options([['', 'Seleccionar paciente'], ...people.map((n, i) => [i, n])], '') + '</select></label><label class="field">Sucursal<select name="branch" ' + (view === 'local' ? 'disabled' : '') + '>' + options(branches.map(b => [b.id, b.name]), b) + '</select></label><label class="field">Fecha<input type="date" name="date" value="' + date + '" required></label><label class="field">Duración<select name="duration">' + options(durations.map(n => [n, n + ' min']), view === 'central' ? wantedDuration : 60) + '</select></label><label class="field">Hora de inicio<select name="start" required></select></label><label class="field full">Sillón disponible<select name="chair" required></select></label></div><p class="hint" id="availability"></p><p class="error" id="book-error" role="alert"></p><div class="actions"><button type="button" class="ghost" id="cancel-book">Cancelar</button><button type="submit" class="primary">Confirmar cita</button></div>';
  refreshOptions();
  if (preferredStart !== undefined && Array.from(bookForm.elements.start.options).some(o => o.value === String(preferredStart))) {
    bookForm.elements.start.value = String(preferredStart);
    refreshOptions();
  }
  dialog.showModal();
  bookForm.elements.patient.focus();
}
function refreshOptions() {
  const e = bookForm.elements,
    b = e.branch.value,
    d = e.date.value,
    duration = Number(e.duration.value),
    p = e.patient.value === '' ? -1 : Number(e.patient.value);
  const starts = d ? availableStarts(b, d, duration, p) : [],
    curr = e.start.value;
  e.start.innerHTML = starts.length ? options(starts.map(s => [s, time(s)]), starts.includes(Number(curr)) && curr !== '' ? curr : starts[0]) : '<option value="">Sin disponibilidad</option>';
  const start = e.start.value,
    chairs = start === '' ? [] : availableChairs(b, d, Number(start), duration, p),
    currentChair = e.chair.value;
  e.chair.innerHTML = chairs.length ? options(chairs.map(c => [c, 'Sillón ' + String(c).padStart(2, '0')]), chairs.includes(Number(currentChair)) ? currentChair : chairs[0]) : '<option value="">—</option>';
  e.start.disabled = !starts.length;
  e.chair.disabled = !chairs.length;
  bookForm.querySelector('[type=submit]').disabled = !starts.length;
  document.querySelector('#availability').textContent = chairs.length ? 'Termina a las ' + time(Number(start) + duration) + ' · ' + (chairs.length === 1 ? '1 sillón disponible' : chairs.length + ' sillones disponibles') : 'Elige otra fecha, duración o sucursal para encontrar un horario.';
}
async function confirmBooking(event) {
  event.preventDefault();
  const e = bookForm.elements,
    p = e.patient.value === '' ? -1 : Number(e.patient.value),
    b = e.branch.value,
    d = e.date.value,
    c = Number(e.chair.value),
    s = Number(e.start.value),
    length = Number(e.duration.value);
  const error = await update(() => {
    if (!people[p] || !d || !isSlot(b, d, c, s, s + length, p)) return 'Ese horario ya está ocupado. Selecciona otro horario.';
    data.visits.push({
      id: newId(),
      patient: p,
      branch: b,
      date: d,
      chair: c,
      start: s,
      end: s + length,
      status: 0
    });
    return '';
  });
  if (error) {
    refreshOptions();
    notify(error);
    return;
  }
  date = d;
  if (view === 'local') {
    tab = 'agenda';
  } else if (centralBranch !== 'all') centralBranch = b;
  search = '';
  statusFilter = 'all';
  dialog.close();
  render();
  notify('Cita confirmada · ' + people[p] + ' · ' + branchBy(b).name + ' · ' + time(s));
}
async function handleHours(event) {
  event.preventDefault();
  const b = localBranch,
    d = date,
    start = minutes(document.querySelector('#open-time').value),
    end = minutes(document.querySelector('#close-time').value),
    closed = document.querySelector('#closed').checked;
  const error = await update(() => {
    if (!Number.isFinite(start) || !Number.isFinite(end) || start >= end || start % 30 !== 0 || end % 30 !== 0) return 'Indica una apertura y un cierre válidos en intervalos de 30 minutos.';
    if (resources(b, d).some(v => closed || v.start < start || v.end > end)) return 'El horario se superpone con citas o bloqueos existentes. Elige un horario que los incluya.';
    data.hours[b + '|' + d] = {
      start,
      end,
      closed
    };
    return '';
  });
  if (error) {
    notify(error);
    return;
  }
  render();
  notify('Horario actualizado · ' + branchBy(b).name);
}
async function handleBlock(event) {
  event.preventDefault();
  const b = localBranch,
    d = date,
    c = Number(document.querySelector('#block-chair').value),
    s = minutes(document.querySelector('#block-start').value),
    e = minutes(document.querySelector('#block-end').value);
  const error = await update(() => {
    const h = dayHours(b, d);
    if (h.closed || !Number.isFinite(s) || !Number.isFinite(e) || s >= e || s % 30 !== 0 || e % 30 !== 0 || s < h.start || e > h.end) return 'Elige un intervalo de 30 minutos o más dentro del horario de atención.';
    if (resources(b, d).some(v => v.chair === c && overlaps(s, e, v.start, v.end))) return 'El sillón ya tiene una cita o un bloqueo en ese intervalo.';
    data.blocks.push({
      id: newId(),
      branch: b,
      date: d,
      chair: c,
      start: s,
      end: e
    });
    return '';
  });
  if (error) {
    notify(error);
    return;
  }
  render();
  notify('Bloqueo registrado · Sillón ' + String(c).padStart(2, '0'));
}
function resetFilters() {
  search = '';
  statusFilter = 'all';
}
document.addEventListener('click', async ev => {
  const b = ev.target.closest('button');
  if (!b) return;
  if (b.matches('[data-view]')) {
    view = b.dataset.view;
    tab = 'agenda';
    resetFilters();
    syncCentralUrl();
    render();
  } else if (b.matches('[data-day]')) {
    date = shiftDate(date, Number(b.dataset.day));
    render();
  } else if (b.matches('[data-site], [data-manage-branch]')) {
    localBranch = b.dataset.manageBranch || b.dataset.site;
    view = 'local';
    tab = b.hasAttribute('data-manage-branch') ? 'admin' : 'agenda';
    resetFilters();
    syncCentralUrl();
    render();
  } else if (b.matches('[data-tab]')) {
    tab = b.dataset.tab;
    render();
  } else if (b.matches('[data-new]')) openBooking();else if (b.matches('[data-open-slot]')) openBooking(b.dataset.openSlot, Number(b.dataset.start));else if (b.id === 'close-book' || b.id === 'cancel-book') dialog.close();else if (b.matches('[data-advance]')) {
    const err = await update(() => {
      const v = data.visits.find(v => v.id === b.dataset.advance && dayBranch(v, localBranch, date));
      if (!v || v.status !== Number(b.dataset.stage) || v.status >= 2) return 'La cita ya cambió de estado.';
      v.status++;
      return '';
    });
    render();
    notify(err || 'Estado de la cita actualizado');
  } else if (b.matches('[data-release]')) {
    const err = await update(() => {
      const i = data.blocks.findIndex(v => v.id === b.dataset.release && dayBranch(v, localBranch, date));
      if (i < 0) return 'El bloqueo ya fue retirado.';
      data.blocks.splice(i, 1);
      return '';
    });
    render();
    notify(err || 'Sillón disponible en ese intervalo');
  }
});
document.addEventListener('change', ev => {
  const el = ev.target;
  if (el.id === 'day' && el.value) {
    date = el.value;
    render();
  } else if (el.id === 'branch') {
    if (view === 'central') centralBranch = el.value;else localBranch = el.value;
    resetFilters();
    render();
  } else if (el.id === 'find-duration') {
    wantedDuration = Number(el.value);
    render();
  } else if (el.id === 'status-filter') {
    statusFilter = el.value;
    render();
  } else if (el.form === bookForm) {
    if (el.name !== 'chair') refreshOptions();
  }
});
document.addEventListener('input', ev => {
  if (ev.target.id === 'patient-search') {
    search = ev.target.value;
    const t = scheduleRows();
    document.querySelector('#table-body').innerHTML = t.html;
    document.querySelector('#count').textContent = t.count + ' ' + (t.count === 1 ? 'cita' : 'citas');
  }
});
document.addEventListener('submit', ev => {
  if (ev.target === bookForm) confirmBooking(ev);else if (ev.target.id === 'hours-form') handleHours(ev);else if (ev.target.id === 'block-form') handleBlock(ev);
});
window.addEventListener('storage', ev => {
  if (ev.key === STORE) {
    data = readData();
    if (dialog.open) refreshOptions();else render();
  }
});
document.querySelector('#close-book').innerHTML = icon('x');
document.querySelectorAll('[data-view]').forEach(b => b.insertAdjacentHTML('afterbegin', icon(b.dataset.view === 'central' ? 'network' : 'site')));

const centralMenus = [
  {key:'agenda',label:'Agenda',icon:'calendar',hash:''},
  {key:'pacientes',label:'Pacientes',icon:'patient',hash:'#pacientes'},
  {key:'aseguradoras',label:'Aseguradoras',icon:'shield',hash:'#aseguradoras'},
  {key:'administracion',label:'Administración',icon:'settings',hash:'#administracion'},
  {key:'comisiones',label:'Comisiones',icon:'commission',hash:'#comisiones'},
  {key:'catalogo',label:'Catálogo y listas de precios',icon:'catalogBook',hash:'#catalogo'},
  ...(oncologyContext.accessUrl ? [{key:'users',label:'Usuarios y autorizaciones',icon:'users',hash:'#usuarios'}] : [])
];
function sectionFromHash() { return centralMenus.find(menu => menu.hash === location.hash)?.key || 'agenda'; }
let centralSection = sectionFromHash();
function centralNav() {
  return '<nav class="central-menu" aria-label="Herramientas de operación central">' + centralMenus.map(menu => '<button type="button" data-central-tab="' + menu.key + '" aria-pressed="' + (centralSection === menu.key) + '">' + icon(menu.icon) + menu.label + '</button>').join('') + '</nav>';
}
function usersPage() {
  return '<section class="surface"><div class="sectionhead"><h1>Usuarios y autorizaciones</h1><a class="primary" href="' + escapeHTML(oncologyContext.accessUrl || '#') + '">Administrar accesos de Klini</a></div></section>';
}
function fold(value) { return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); }
function initials(name) { return name.trim().split(/\s+/).slice(0,2).map(part => part[0]).join('').toUpperCase(); }
function setCentralSection(section) {
  if (section === 'users' && oncologyContext.accessUrl) { window.location.assign(oncologyContext.accessUrl); return; }
  if (!centralMenus.some(menu => menu.key === section)) return;
  centralSection = section; syncCentralUrl(); render();
}
function syncCentralUrl() {
  const hash = view === 'central' ? centralMenus.find(menu => menu.key === centralSection)?.hash : '';
  history.replaceState(null, '', location.href.split('#')[0] + (hash || ''));
}
document.addEventListener('click', event => {
  const button = event.target.closest('[data-central-tab]');
  if (button) setCentralSection(button.dataset.centralTab);
});
window.addEventListener('hashchange', () => { centralSection = sectionFromHash(); view = 'central'; render(); });
function centralCatalogPage(section) {
  const titles = {
    pacientes: 'Pacientes',
    aseguradoras: 'Aseguradoras',
    administracion: 'Administración'
  };
  const heading = '<div class="hero"><div><p class="kicker">Operación central</p><h1>' + titles[section] + '<i>.</i></h1></div></div>';
  switch (section) {
    case 'pacientes':
      return heading + patientCatalog();
    case 'aseguradoras':
      return heading + insurerCatalog();
    case 'administracion':
      return heading + infusionRegister() + branchAdministrationCatalog();
  }
}
function patientCatalog() {
  const rows = people.map((name, patient) => {
    const visits = data.visits.filter(visit => visit.patient === patient).sort((a, b) => b.date.localeCompare(a.date) || a.start - b.start);
    const siteNames = branches.filter(site => visits.some(visit => visit.branch === site.id)).map(site => site.name);
    const summary = '<span class="catalog-person"><span class="user-monogram" aria-hidden="true">' + escapeHTML(initials(name)) + '</span><strong>' + escapeHTML(name) + '</strong></span>' + '<span class="catalog-sites">' + (siteNames.map(escapeHTML).join(' · ') || 'Sin sucursal asignada') + '</span>' + '<span class="catalog-count">' + visits.length + (visits.length === 1 ? ' cita' : ' citas') + '</span>';
    if (!visits.length) {
      return '<div class="catalog-patient" data-patient-name="' + escapeHTML(fold(name)) + '">' + '<div class="catalog-person-row">' + summary + '</div></div>';
    }
    const records = visits.map(visit => '<li><span>' + escapeHTML(dateLabel(visit.date)) + ' · ' + time(visit.start) + '–' + time(visit.end) + '</span><span>' + escapeHTML(branchBy(visit.branch).name) + ' · Sillón ' + escapeHTML(visit.chair) + '</span>' + '<span class="status s' + visit.status + '">' + escapeHTML(states[visit.status]) + '</span></li>');
    return '<details class="catalog-patient" data-patient-name="' + escapeHTML(fold(name)) + '"><summary class="catalog-person-row">' + summary + '<span class="catalog-chevron">' + icon('right') + '</span></summary><ul class="catalog-visits" aria-label="Citas de ' + escapeHTML(name) + '">' + records.join('') + '</ul></details>';
  });
  return '<section class="surface"><div class="sectionhead"><h2>Directorio de pacientes</h2>' + '<label class="search">' + icon('search') + '<input type="search" id="catalog-patient-search" placeholder="Buscar paciente" aria-label="Buscar paciente en el directorio"></label></div>' + '<div class="catalog-list" id="patient-catalog">' + rows.join('') + '</div>' + '<div class="empty" id="catalog-patients-empty" hidden>Sin coincidencias.</div></section>';
}
const insurerEntries = [['ASE-001', 'Aseguradora Horizonte'], ['ASE-002', 'Aseguradora Litoral'], ['ASE-003', 'Aseguradora Nube']];
function insurerCatalog() {
  return '<section class="surface"><div class="sectionhead"><h2>Directorio de aseguradoras</h2></div>' + '<ul class="catalog-insurers">' + insurerEntries.map(([code, name]) => '<li><div class="catalog-person"><span class="user-monogram" aria-hidden="true">' + escapeHTML(initials(name)) + '</span><strong>' + escapeHTML(name) + '</strong></div><span class="catalog-ref">' + code + '</span></li>').join('') + '</ul></section><p class="access-note">Directorio de demostración con aseguradoras ficticias.</p>';
}
function branchAdministrationCatalog() {
  return '<section class="surface"><div class="sectionhead"><h2>Sucursales</h2><span class="small">' + escapeHTML(dateLabel(date)) + '</span>' + '</div><div class="catalog-branches">' + branches.map(site => '<article><div><h3>' + escapeHTML(site.name) + '</h3><span class="small">' + site.chairs + ' sillones · ' + hoursText(dayHours(site.id, date)) + '</span></div>' + '<button type="button" class="textbtn" data-manage-branch="' + escapeHTML(site.id) + '" aria-label="Administrar sucursal ' + escapeHTML(site.name) + '">Administrar ' + icon('right') + '</button></article>').join('') + '</div></section>';
}
document.addEventListener('input', event => {
  if (event.target.id !== 'catalog-patient-search') return;
  const query = fold(event.target.value);
  const rows = document.querySelectorAll('#patient-catalog [data-patient-name]');
  let matches = 0;
  rows.forEach(row => {
    row.hidden = !row.dataset.patientName.includes(query);
    if (!row.hidden) matches++;
  });
  document.getElementById('catalog-patients-empty').hidden = matches > 0;
});
const infusionPriceFormatter = new Intl.NumberFormat('es-MX', {
  style: 'currency',
  currency: 'MXN',
  currencyDisplay: 'narrowSymbol',
  minimumFractionDigits: 2,
  maximumFractionDigits: 2
});
function formatInfusionMoney(cents) {
  return infusionPriceFormatter.format(cents / 100);
}

// Precios en centavos y tasas ilustrativas, asignados sólo a sesiones de ejemplo.
const demoInfusionItems = {
  immuno: {
    description: 'Preparación para inmunoterapia',
    unit: 'Preparación',
    price: 1250000,
    vat: 0
  },
  chemo: {
    description: 'Preparación para quimioterapia',
    unit: 'Preparación',
    price: 860000,
    vat: 0
  },
  support: {
    description: 'Preparación para terapia de soporte',
    unit: 'Preparación',
    price: 385000,
    vat: 0
  },
  set: {
    description: 'Equipo de infusión',
    unit: 'Equipo',
    price: 48000,
    vat: 16
  },
  dressing: {
    description: 'Apósito estéril',
    unit: 'Pieza',
    price: 6590,
    vat: 16
  },
  care: {
    description: 'Atención en sala de infusión',
    unit: 'Sesión',
    price: 115000,
    vat: 16
  }
};
const demoInfusionTreatments = {
  immuno: {
    name: 'Inmunoterapia',
    items: [['immuno', 1], ['set', 1], ['dressing', 2], ['care', 1]]
  },
  chemo: {
    name: 'Quimioterapia',
    items: [['chemo', 1], ['set', 1], ['dressing', 1], ['care', 1]]
  },
  support: {
    name: 'Terapia de soporte',
    items: [['support', 1], ['set', 1], ['care', 1]]
  }
};
const demoTreatmentByVisit = new Map([['a1', 'immuno'], ['a2', 'support'], ['a3', 'chemo'], ['a4', 'immuno'], ['a5', 'support'], ['a6', 'chemo'], ['a7', 'support'], ['a8', 'immuno'], ['a9', 'chemo'], ['a10', 'support']]);
function getInfusionBilling(visit) {
  const treatment = demoInfusionTreatments[demoTreatmentByVisit.get(visit.id)];
  if (!treatment) return null;
  const items = treatment.items.map(([code, quantity]) => {
    const product = demoInfusionItems[code];
    const lineSubtotal = quantity * product.price;
    const lineTax = Math.round(lineSubtotal * product.vat / 100);
    return {
      ...product,
      quantity,
      lineSubtotal,
      lineTax
    };
  });
  const subtotal = items.reduce((sum, item) => sum + item.lineSubtotal, 0);
  const tax = items.reduce((sum, item) => sum + item.lineTax, 0);
  return {
    name: treatment.name,
    items,
    subtotal,
    tax,
    total: subtotal + tax
  };
}
function treatmentDetail(visit) {
  const bill = getInfusionBilling(visit);
  if (!bill) {
    return '<div class="infusion-detail"><p class="empty">Aún no se han registrado el tratamiento ni sus insumos para esta infusión.</p></div>';
  }
  const applied = visit.status === 2;
  const rows = bill.items.map(item => '<tr><td class="quantity">' + item.quantity + '</td><td>' + escapeHTML(item.unit) + '</td><td>' + escapeHTML(item.description) + '</td><td class="amount">' + formatInfusionMoney(item.price) + '</td><td class="amount">' + formatInfusionMoney(item.lineSubtotal) + '</td></tr>').join('');
  const rates = [...new Set(bill.items.map(item => item.vat))].sort((a, b) => a - b);
  const taxRows = rates.map(rate => {
    const charges = bill.items.filter(item => item.vat === rate);
    const amount = charges.reduce((sum, item) => sum + item.lineTax, 0);
    const base = charges.reduce((sum, item) => sum + item.lineSubtotal, 0);
    return '<tr><th colspan="4" scope="row">IVA ' + rate + '% <small>sobre ' + formatInfusionMoney(base) + '</small></th><td class="amount">' + formatInfusionMoney(amount) + '</td></tr>';
  }).join('');
  return '<section class="infusion-detail"><div class="infusion-detail-top"><h3>' + escapeHTML(bill.name) + '</h3><span>MXN</span></div><p class="infusion-detail-caption">' + (applied ? 'Tratamiento e insumos aplicados' : 'Tratamiento e insumos previstos · importes estimados') + '</p><div class="infusion-cost-scroll" tabindex="0" role="region" aria-label="Desglose del tratamiento">' + '<table class="infusion-cost-grid" aria-label="Tratamiento e insumos en pesos mexicanos"><thead><tr>' + '<th scope="col">Cantidad</th><th scope="col">Unidad</th><th scope="col">Descripción del producto</th>' + '<th scope="col" class="amount">Precio unitario</th><th scope="col" class="amount">Precio total</th>' + '</tr></thead><tbody>' + rows + '</tbody><tfoot><tr><th colspan="4" scope="row">Subtotal sin IVA</th>' + '<td class="amount">' + formatInfusionMoney(bill.subtotal) + '</td></tr>' + taxRows + '<tr class="infusion-cost-total"><th colspan="4" scope="row">Total con IVA</th><td class="amount">' + formatInfusionMoney(bill.total) + '</td></tr></tfoot></table></div>' + '<p class="infusion-detail-note">Ejemplo ficticio. Precios y tasas de IVA ilustrativos.</p></section>';
}

// Only the demonstration visits have attached session documents. Patient-level records
// follow the patient when a second visit is booked, including at another center.
const infusionFileDefinitions = [{
  id: 'ficha',
  title: 'Ficha de identificación',
  scope: 'Paciente'
}, {
  id: 'poliza',
  title: 'Constancia de cobertura',
  scope: 'Paciente'
}, {
  id: 'consentimiento',
  title: 'Consentimiento de la sesión',
  scope: 'Sesión'
}, {
  id: 'autorizacion',
  title: 'Autorización de la aseguradora',
  scope: 'Sesión'
}, {
  id: 'registro',
  title: 'Registro de infusión',
  scope: 'Sesión'
}];
const infusionPatientAttachments = {
  0: ['completo', 'completo'],
  1: ['completo', 'completo'],
  2: ['completo', 'completo'],
  3: ['completo', 'parcial'],
  4: ['completo', 'completo'],
  5: ['completo', 'completo'],
  6: ['completo', 'completo'],
  7: ['completo', 'faltante'],
  8: ['completo', 'completo'],
  9: ['completo', 'completo']
};
const infusionSessionAttachments = {
  a1: ['completo', 'parcial', 'completo'],
  a2: ['parcial', 'completo', 'faltante'],
  a3: ['completo', 'completo', 'parcial'],
  a4: ['completo', 'completo', 'parcial'],
  a5: ['completo', 'completo', 'parcial'],
  a6: ['faltante', 'parcial', 'faltante'],
  a7: ['parcial', 'completo', 'faltante'],
  a8: ['faltante', 'faltante', 'faltante'],
  a9: ['parcial', 'completo', 'faltante'],
  a10: ['faltante', 'parcial', 'faltante']
};
const infusionPendingField = {
  poliza: 'Vigencia pendiente de captura',
  consentimiento: 'Firma del paciente pendiente',
  autorizacion: 'Folio de autorización pendiente',
  registro: 'Cierre de la sesión pendiente'
};
function infusionFileItems(visit) {
  const patientFiles = infusionPatientAttachments[visit.patient] || ['faltante', 'faltante'];
  const sourceVisit = appointments.find(record => record.id === visit.id && record.patient === visit.patient);
  const sessionFiles = sourceVisit && infusionSessionAttachments[sourceVisit.id] || ['faltante', 'faltante', 'faltante'];
  const states = patientFiles.concat(sessionFiles);
  return infusionFileDefinitions.map((item, index) => ({
    ...item,
    complete: states[index] === 'completo',
    available: states[index] !== 'faltante',
    note: states[index] === 'faltante' ? 'Sin archivo adjunto' : states[index] === 'parcial' ? infusionPendingField[item.id] : ''
  }));
}
function infusionFileStatus(doc) {
  return '<span class="if-doc-state ' + (doc.complete ? 'is-complete' : 'is-incomplete') + '">' + (doc.complete ? 'Completo' : 'Incompleto') + '</span>';
}
function infusionChecklist(visit) {
  const documents = infusionFileItems(visit);
  const complete = documents.filter(doc => doc.complete).length;
  const rows = documents.map(doc => {
    const viewButton = doc.available ? '<button type="button" class="mini if-doc-view" data-infusion-doc="' + doc.id + '" aria-label="Ver ' + doc.title + '">Ver</button>' : '<button type="button" class="mini if-doc-view" disabled aria-label="' + doc.title + ' sin archivo adjunto" title="Sin archivo adjunto">Ver</button>';
    return '<tr><th scope="row">' + doc.title + '<small>' + (doc.note || doc.scope) + '</small></th><td>' + infusionFileStatus(doc) + '</td><td>' + viewButton + '</td></tr>';
  });
  return '<div class="if-files"><p class="if-file-count">' + complete + ' de ' + documents.length + ' documentos completos</p><table aria-label="Checklist de documentos del expediente"><thead><tr>' + '<th scope="col">Documento</th><th scope="col">Estado</th><th scope="col">Ver</th></tr></thead><tbody>' + rows.join('') + '</tbody></table></div>';
}
function infusionDocument(visit, docId) {
  const doc = infusionFileItems(visit).find(item => item.id === docId);
  if (!doc || !doc.available) return '<p class="empty">Este documento aún no tiene un archivo adjunto.</p>';
  const patientNumber = String(visit.patient + 1).padStart(3, '0');
  const fields = [['Paciente', people[visit.patient]], ['Expediente', 'EXP-' + patientNumber]];
  if (doc.scope === 'Sesión') {
    fields.push(['Centro de infusión', branchBy(visit.branch).name], ['Fecha de sesión', dateLabel(visit.date)]);
  }
  switch (doc.id) {
    case 'ficha':
      fields.push(['Tipo de registro', 'Paciente del centro oncológico'], ['Revisión de identidad', 'Registrada']);
      break;
    case 'poliza':
      fields.push(['Referencia de cobertura', 'COB-' + patientNumber], ['Vigencia', doc.complete ? 'Diciembre de 2026' : 'Pendiente de captura']);
      break;
    case 'consentimiento':
      fields.push(['Documento', 'Consentimiento para la sesión de infusión'], ['Firma del paciente', doc.complete ? 'Registrada' : 'Pendiente']);
      break;
    case 'autorizacion':
      fields.push(['Solicitud', 'Cobertura de la sesión de infusión'], ['Folio de autorización', doc.complete ? 'AUT-' + visit.id.toUpperCase() : 'Pendiente']);
      break;
    case 'registro':
      fields.push(['Sillón', String(visit.chair).padStart(2, '0')], ['Cierre de la sesión', doc.complete ? 'Registrado' : 'Pendiente de registro']);
      break;
  }
  return '<article class="if-doc-paper" aria-label="' + doc.title + '"><p class="if-paper-type">Documento de ejemplo</p><h3>' + doc.title + '</h3>' + infusionFileStatus(doc) + '<dl>' + fields.map(([label, value]) => '<div><dt>' + escapeHTML(label) + '</dt><dd>' + escapeHTML(value) + '</dd></div>').join('') + '</dl></article>';
}

// La cobertura de ejemplo corresponde a la cita. Las nuevas reservas quedan sin asignar.
const demoVisitInsurers = {
  a1: 'ASE-001',
  a2: 'ASE-002',
  a3: 'ASE-003',
  a4: 'ASE-001',
  a5: 'ASE-002',
  a6: 'ASE-003',
  a7: 'ASE-002',
  a8: 'ASE-001',
  a9: 'ASE-003',
  a10: 'ASE-002'
};
const infusionDialog = document.getElementById('infusion-dialog');
const registerFilter = {
  search: '',
  branch: 'all',
  sort: 'start',
  direction: 1,
  allDates: false
};
let infusionSelection = null;
function registerEntry(visit) {
  const bill = getInfusionBilling(visit);
  const files = infusionFileItems(visit);
  const fileCount = files.filter(item => item.complete).length;
  const insurer = insurerEntries.find(([code]) => code === demoVisitInsurers[visit.id]);
  return {
    visit,
    center: branchBy(visit.branch).name,
    patient: people[visit.patient],
    rep: visit.salesRepresentative || demoSalesReps[visit.id] || 'Sin asignar',
    date: visit.date,
    treatment: bill?.name || 'Sin registrar',
    file: fileCount + '/' + files.length,
    insurer: insurer ? insurer[1] : 'Por confirmar',
    subtotal: bill?.subtotal ?? null,
    total: bill?.total ?? null,
    status: visit.status,
    start: visit.start
  };
}
function registerEntries() {
  const entries = filteredRegisterRows();
  const {
    sort,
    direction
  } = registerFilter;
  return entries.sort((a, b) => {
    if (a[sort] === null && b[sort] !== null) return 1;
    if (b[sort] === null && a[sort] !== null) return -1;
    const diff = typeof a[sort] === 'string' ? a[sort].localeCompare(b[sort], 'es') : a[sort] - b[sort];
    return diff * direction || a.date.localeCompare(b.date) || a.start - b.start || a.patient.localeCompare(b.patient, 'es');
  });
}
const registerSelections = new Map();
const registerColumns = {
  center: {
    title: 'Centro de infusión'
  },
  insurer: {
    title: 'Aseguradora'
  },
  patient: {
    title: 'Paciente'
  },
  rep: {
    title: 'Representante de ventas'
  },
  date: {
    title: 'Fecha'
  },
  treatment: {
    title: 'Tratamiento',
    sort: false
  },
  subtotal: {
    title: 'Precio de tratamiento sin IVA',
    money: true
  },
  total: {
    title: 'Precio de tratamiento con IVA',
    money: true
  },
  file: {
    title: 'Expediente',
    sort: false
  },
  status: {
    title: 'Estatus'
  }
};
const demoSalesReps = {
  a1: 'Andrea Castillo',
  a2: 'Rafael Molina',
  a3: 'Valeria Núñez',
  a4: 'Andrea Castillo',
  a5: 'Rafael Molina',
  a6: 'Valeria Núñez',
  a7: 'Andrea Castillo',
  a8: 'Rafael Molina',
  a9: 'Valeria Núñez',
  a10: 'Rafael Molina'
};
function shortRegisterDate(iso) {
  return iso.split('-').reverse().join('/');
}
function registerValue(row, key) {
  return row[key] === null ? 'pending' : String(row[key]);
}
function registerValueLabel(key, value) {
  if (registerColumns[key].money) return value === 'pending' ? 'Pendiente' : formatInfusionMoney(Number(value));
  if (key === 'status') return states[Number(value)];
  if (key === 'date') return shortRegisterDate(value);
  if (key === 'file') return value.replace('/', ' de ') + ' documentos completos';
  return value;
}
function filteredRegisterRows(exceptColumn) {
  const needle = fold(registerFilter.search);
  return data.visits.filter(v => (registerFilter.allDates || v.date === date) && (registerFilter.branch === 'all' || registerFilter.branch === v.branch)).map(registerEntry).filter(row => !needle || fold(row.patient + ' ' + row.insurer + ' ' + row.center).includes(needle)).filter(row => {
    for (const [key, selection] of registerSelections) {
      if (key !== exceptColumn && !selection.has(registerValue(row, key))) return false;
    }
    return true;
  });
}
function availableRegisterValues(key) {
  const values = new Set(filteredRegisterRows(key).map(row => registerValue(row, key)));
  for (const value of registerSelections.get(key) || []) values.add(value);
  return [...values].sort((a, b) => {
    if (a === 'pending') return 1;
    if (b === 'pending') return -1;
    return a.localeCompare(b, 'es', {
      numeric: true
    });
  }).map(value => ({
    value,
    label: registerValueLabel(key, value)
  }));
}
function applyRegisterSelection(key, selection) {
  if (selection === null) registerSelections.delete(key);else registerSelections.set(key, new Set(selection));
  refreshRegister();
  document.querySelector('[data-register-filter="' + key + '"]')?.focus({
    preventScroll: true
  });
}
function registerHeader(key) {
  const column = registerColumns[key];
  const active = registerSelections.has(key);
  const sorted = registerFilter.sort === key;
  const sortState = sorted ? registerFilter.direction === 1 ? 'ascending' : 'descending' : 'none';
  const sortHint = sorted ? registerFilter.direction === 1 ? ' ↑' : ' ↓' : '';
  const name = column.sort === false ? '<span>' + column.title + '</span>' : '<button type="button" class="register-sort" data-register-sort="' + key + '" aria-label="Ordenar por ' + column.title + '">' + column.title + '<span aria-hidden="true">' + sortHint + '</span></button>';
  return '<th scope="col"' + (column.sort === false ? '' : ' aria-sort="' + sortState + '"') + (column.money ? ' class="money-col"' : '') + '><div class="register-th">' + name + '<button type="button" class="register-funnel' + (active ? ' is-filtered' : '') + '" data-register-filter="' + key + '" aria-haspopup="dialog" aria-expanded="false" aria-label="Filtrar por ' + column.title + (active ? ', filtro activo' : '') + '" title="Filtrar por ' + column.title + '">' + icon('funnel') + '</button></div></th>';
}
function registerRow(row) {
  const {
    visit,
    center,
    insurer,
    patient,
    subtotal,
    total
  } = row;
  const safeId = escapeHTML(visit.id),
    safeName = escapeHTML(patient);
  const [count, fileTotal] = row.file.split('/');
  const amount = value => value === null ? '<span class="pending-price">Pendiente</span>' : formatInfusionMoney(value);
  return '<tr><td>' + escapeHTML(center) + '</td><td>' + escapeHTML(insurer) + '</td>' + '<td><strong class="register-patient">' + safeName + '</strong><small class="register-time">' + time(visit.start) + '–' + time(visit.end) + '</small></td>' + '<td>' + escapeHTML(row.rep) + '</td><td class="range"><time datetime="' + escapeHTML(row.date) + '">' + shortRegisterDate(row.date) + '</time></td>' + '<td><button type="button" class="register-action" data-treatment="' + safeId + '" aria-label="Ver tratamiento de ' + safeName + '">Ver detalle</button></td>' + '<td class="money-col">' + amount(subtotal) + '</td><td class="money-col total-col">' + amount(total) + '</td>' + '<td><button type="button" class="register-folder" data-file-list="' + safeId + '" aria-label="Ver expediente de ' + safeName + ', ' + count + ' de ' + fileTotal + ' documentos completos">' + icon('fileFolder') + '<span>' + count + ' / ' + fileTotal + '</span></button></td>' + '<td><span class="status s' + visit.status + '">' + escapeHTML(states[visit.status]) + '</span></td></tr>';
}
function registerTable(rows) {
  const headers = Object.keys(registerColumns).map(registerHeader).join('');
  const body = rows.length ? rows.map(registerRow).join('') : '<tr><td colspan="' + Object.keys(registerColumns).length + '" class="empty">No hay infusiones para esta fecha y estos filtros.</td></tr>';
  return '<table class="infusion-grid" aria-label="Registro de infusiones"><thead><tr>' + headers + '</tr></thead><tbody>' + body + '</tbody></table>';
}
function infusionRegister() {
  const rows = registerEntries();
  return '<section class="surface register-panel" aria-labelledby="register-heading">' + '<div class="register-head"><div><h2 id="register-heading">Registro de infusiones</h2>' + '<p>Tratamientos, importes y expedientes por sesión.</p></div><div class="register-date-tools">' + (registerFilter.allDates ? '' : dateControl()) + '<label class="register-all-dates"><input type="checkbox" id="register-all-dates"' + (registerFilter.allDates ? ' checked' : '') + '>Todas las fechas</label></div></div>' + '<div class="register-tools"><label class="search">' + icon('search') + '<input id="register-search" type="search" aria-label="Buscar paciente o aseguradora" ' + 'placeholder="Buscar paciente o aseguradora" value="' + escapeHTML(registerFilter.search) + '"></label>' + '<label class="select">' + icon('site') + '<select id="register-branch" aria-label="Centro de infusión">' + options([['all', 'Todos los centros'], ...branches.map(b => [b.id, b.name])], registerFilter.branch) + '</select></label><button type="button" class="reg-filter-reset" id="register-clear"' + (registerSelections.size ? '' : ' hidden') + '>Limpiar filtros de columnas</button><span class="register-count" id="register-count" role="status">' + registerCount(rows) + '</span></div>' + '<div class="tablewrap register-scroll" tabindex="0" role="region" aria-label="Tabla desplazable de infusiones" id="register-table">' + registerTable(rows) + '</div><div class="register-foot">Importes de ejemplo en MXN. Importes estimados hasta finalizar la infusión.</div></section>';
}
function registerCount(rows) {
  return rows.length + (rows.length === 1 ? ' infusión' : ' infusiones');
}
function refreshRegister() {
  closeRegisterFilter();
  document.getElementById('register-clear').hidden = !registerSelections.size;
  const rows = registerEntries();
  document.getElementById('register-table').innerHTML = registerTable(rows);
  document.getElementById('register-count').textContent = registerCount(rows);
}
function displayInfusion(visit, mode, documentId) {
  const file = mode === 'document' ? infusionFileItems(visit).find(item => item.id === documentId) : null;
  if (mode === 'document' && !file) return;
  infusionSelection = {
    id: visit.id,
    mode,
    documentId
  };
  const title = mode === 'treatment' ? 'Detalle del tratamiento' : file ? 'Documento del expediente' : 'Expediente del paciente';
  const body = mode === 'treatment' ? treatmentDetail(visit) : file ? infusionDocument(visit, documentId) : infusionChecklist(visit);
  const back = document.getElementById('infusion-back');
  back.hidden = !file;
  document.getElementById('infusion-title').textContent = title;
  document.getElementById('infusion-context').textContent = people[visit.patient] + ' · ' + branchBy(visit.branch).name + ' · ' + dateLabel(visit.date);
  const content = document.getElementById('infusion-content');
  content.innerHTML = body;
  content.scrollTop = 0;
  if (!infusionDialog.open) infusionDialog.showModal();
  document.getElementById('infusion-title').focus({
    preventScroll: true
  });
}
document.addEventListener('input', event => {
  if (event.target.id !== 'register-search') return;
  registerFilter.search = event.target.value;
  refreshRegister();
});
document.addEventListener('change', event => {
  if (event.target.id === 'register-all-dates') {
    registerFilter.allDates = event.target.checked;
    registerSelections.delete('date');
    render();
    document.getElementById('register-all-dates').focus({
      preventScroll: true
    });
    return;
  }
  if (event.target.id !== 'register-branch') return;
  registerFilter.branch = event.target.value;
  refreshRegister();
});
document.addEventListener('click', event => {
  const button = event.target.closest('button');
  if (!button || button.disabled) return;
  if (button.hasAttribute('data-register-filter')) {
    showRegisterFilter(button.dataset.registerFilter, button);
  } else if (button.id === 'register-clear') {
    registerSelections.clear();
    refreshRegister();
    document.getElementById('register-search').focus({
      preventScroll: true
    });
  } else if (button.hasAttribute('data-register-sort')) {
    const key = button.dataset.registerSort;
    registerFilter.direction = registerFilter.sort === key ? -registerFilter.direction : 1;
    registerFilter.sort = key;
    refreshRegister();
    const header = document.querySelector('[data-register-sort="' + key + '"]');
    header.focus({
      preventScroll: true
    });
  } else if (button.hasAttribute('data-treatment') || button.hasAttribute('data-file-list')) {
    const visit = data.visits.find(v => v.id === (button.dataset.treatment || button.dataset.fileList));
    if (visit) displayInfusion(visit, button.hasAttribute('data-treatment') ? 'treatment' : 'checklist');
  } else if (button.id === 'infusion-close') {
    infusionDialog.close();
  } else if (infusionDialog.open && (button.id === 'infusion-back' || button.hasAttribute('data-infusion-doc'))) {
    const visit = data.visits.find(v => v.id === infusionSelection.id);
    if (!visit) {
      infusionDialog.close();
      return;
    }
    if (button.id === 'infusion-back') {
      const previousDoc = infusionSelection.documentId;
      displayInfusion(visit, 'checklist');
      Array.from(infusionDialog.querySelectorAll('[data-infusion-doc]')).find(b => b.dataset.infusionDoc === previousDoc)?.focus({
        preventScroll: true
      });
    } else {
      displayInfusion(visit, 'document', button.dataset.infusionDoc);
    }
  }
});
infusionDialog.addEventListener('close', () => {
  infusionSelection = null;
});
window.addEventListener('storage', event => {
  if (event.key !== STORE || !infusionDialog.open || !infusionSelection) return;
  const visit = data.visits.find(row => row.id === infusionSelection.id);
  if (visit) displayInfusion(visit, infusionSelection.mode, infusionSelection.documentId);else infusionDialog.close();
});
let registerPopup = null;
function closeRegisterFilter(restoreFocus = false) {
  if (!registerPopup) return;
  const {
    panel,
    anchor,
    listeners
  } = registerPopup;
  registerPopup = null;
  listeners.abort();
  panel.remove();
  anchor.setAttribute('aria-expanded', 'false');
  anchor.removeAttribute('aria-controls');
  if (restoreFocus && anchor.isConnected) anchor.focus({
    preventScroll: true
  });
}
function showRegisterFilter(key, anchor, source = {
  columns: registerColumns,
  selections: registerSelections,
  options: availableRegisterValues,
  apply: applyRegisterSelection
}) {
  const wasOpen = registerPopup?.anchor === anchor;
  closeRegisterFilter();
  if (wasOpen) {
    anchor.focus({
      preventScroll: true
    });
    return;
  }
  const values = source.options(key);
  const original = source.selections.get(key);
  let draft = new Set(original ?? values.map(option => option.value));
  let customized = Boolean(original);
  const panel = document.createElement('form');
  panel.id = 'register-filter-panel';
  panel.className = 'reg-filter-popup';
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-labelledby', 'reg-filter-title');
  panel.innerHTML = '<div class="reg-filter-head"><strong id="reg-filter-title">' + escapeHTML(source.columns[key].title) + '</strong>' + (original ? '<button class="reg-filter-clear" type="button">Quitar filtro</button>' : '') + '</div>' + '<label class="reg-filter-search">' + icon('search') + '<input type="search" autocomplete="off" placeholder="Buscar valor" aria-label="Buscar valor en esta columna"></label>' + '<label class="reg-filter-all"><input type="checkbox"><span>Seleccionar todo</span></label>' + '<div class="reg-filter-values" role="group" aria-label="Valores de la columna"></div>' + '<div class="reg-filter-actions"><button type="button" class="reg-filter-cancel">Cancelar</button>' + '<button type="submit" class="reg-filter-apply">Aceptar</button></div>';
  document.body.appendChild(panel);
  anchor.setAttribute('aria-expanded', 'true');
  anchor.setAttribute('aria-controls', panel.id);
  const search = panel.querySelector('[type="search"]');
  const master = panel.querySelector('.reg-filter-all input');
  const optionsBox = panel.querySelector('.reg-filter-values');
  const applyButton = panel.querySelector('.reg-filter-apply');
  const listeners = new AbortController();
  const signal = listeners.signal;
  registerPopup = {
    anchor,
    panel,
    listeners
  };
  function matchingValues() {
    const needle = fold(search.value);
    return values.filter(item => fold(item.label).includes(needle));
  }

  // Una búsqueda sobre una columna sin filtro puede aplicarse directamente.
  // Después de la primera selección, el buscador conserva las casillas editadas.
  function selection() {
    if (!customized && fold(search.value)) {
      return new Set(matchingValues().map(item => item.value));
    }
    return draft;
  }
  function syncChecks() {
    const visible = matchingValues();
    const selected = selection();
    let checked = 0;
    for (const item of visible) if (selected.has(item.value)) checked++;
    master.checked = visible.length > 0 && checked === visible.length;
    master.indeterminate = checked > 0 && checked < visible.length;
    master.disabled = !visible.length;
    // Una búsqueda sin coincidencias no debe crear un filtro vacío por accidente.
    applyButton.disabled = !customized && Boolean(fold(search.value)) && !visible.length;
  }
  function drawValues() {
    const visible = matchingValues();
    const selected = selection();
    optionsBox.innerHTML = visible.length ? visible.map(item => '<label class="reg-filter-option"><input type="checkbox" value="' + escapeHTML(item.value) + '"' + (selected.has(item.value) ? ' checked' : '') + '><span>' + escapeHTML(item.label) + '</span></label>').join('') : '<p class="reg-filter-empty" role="status">' + (search.value.trim() ? 'Sin coincidencias' : 'Sin valores disponibles') + '</p>';
    syncChecks();
  }
  function position() {
    if (!anchor.isConnected) {
      closeRegisterFilter();
      return;
    }
    const rect = anchor.getBoundingClientRect();
    const gap = 6,
      margin = 8;
    const width = document.documentElement.clientWidth;
    const viewport = window.visualViewport;
    const topEdge = viewport?.offsetTop ?? 0;
    const height = viewport?.height ?? document.documentElement.clientHeight;
    const bottomEdge = topEdge + height;
    const down = bottomEdge - rect.bottom - gap - margin;
    const up = rect.top - topEdge - gap - margin;
    const placeAbove = down < Math.min(panel.scrollHeight, 245) && up > down;
    const space = Math.max(180, placeAbove ? up : down);
    panel.style.maxHeight = Math.min(height - 2 * margin, space) + 'px';
    panel.style.left = Math.max(margin, Math.min(rect.right - panel.offsetWidth, width - panel.offsetWidth - margin)) + 'px';
    const top = placeAbove ? rect.top - panel.offsetHeight - gap : rect.bottom + gap;
    panel.style.top = Math.max(topEdge + margin, Math.min(top, bottomEdge - panel.offsetHeight - margin)) + 'px';
  }
  search.addEventListener('input', () => {
    optionsBox.scrollTop = 0;
    drawValues();
    position();
  });
  panel.addEventListener('change', event => {
    const input = event.target;
    if (input.type !== 'checkbox') return;
    const visible = matchingValues();
    if (input === master) {
      // El selector global actúa solo en las filas que se muestran.
      for (const item of visible) {
        if (input.checked) draft.add(item.value);else draft.delete(item.value);
      }
      customized = true;
      drawValues();
    } else {
      draft = selection();
      customized = true;
      if (input.checked) draft.add(input.value);else draft.delete(input.value);
      syncChecks();
    }
  });
  panel.addEventListener('submit', event => {
    event.preventDefault();
    if (applyButton.disabled) return;
    const selected = selection();
    // Un filtro previo puede contener valores no visibles bajo otros filtros.
    // Conservar ese conjunto salvo cuando el usuario explícitamente vuelve a todo.
    const coversAll = values.length > 0 && values.every(item => selected.has(item.value));
    const unchanged = original && original.size === selected.size && [...original].every(value => selected.has(value));
    const clear = !original && !customized && !fold(search.value) || coversAll && !unchanged;
    source.apply(key, clear ? null : new Set(selected));
  });
  panel.querySelector('.reg-filter-cancel').addEventListener('click', () => closeRegisterFilter(true));
  panel.querySelector('.reg-filter-clear')?.addEventListener('click', () => source.apply(key, null));
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    event.preventDefault();
    closeRegisterFilter(true);
  }, {
    capture: true,
    signal
  });
  function closeOutside(event) {
    if (!panel.contains(event.target) && !anchor.contains(event.target)) closeRegisterFilter();
  }
  document.addEventListener('pointerdown', closeOutside, {
    capture: true,
    signal
  });
  document.addEventListener('focusin', closeOutside, {
    signal
  });
  window.addEventListener('resize', position, {
    signal
  });
  window.visualViewport?.addEventListener('resize', position, {
    signal
  });
  window.visualViewport?.addEventListener('scroll', position, {
    signal
  });
  document.addEventListener('scroll', event => {
    if (!panel.contains(event.target)) position();
  }, {
    capture: true,
    signal,
    passive: true
  });
  drawValues();
  position();
  search.focus({
    preventScroll: true
  });
}
const commissionGroups = {
  doctors: 'Médicos',
  sales: 'Representantes de ventas'
};
let commissionGroup = 'doctors';

// Importes ilustrativos en centavos, asignados individualmente a sesiones de demostración.
const sampleCommissions = {
  doctors: [{
    visitId: 'a1',
    name: 'Dra. Isabel Campos',
    concept: 'Supervisión de infusión',
    amount: 180000
  }, {
    visitId: 'a4',
    name: 'Dr. Ricardo León',
    concept: 'Vigilancia en sala',
    amount: 120000
  }, {
    visitId: 'a5',
    name: 'Dra. Adriana Rueda',
    concept: 'Supervisión de infusión',
    amount: 150000
  }],
  sales: [{
    visitId: 'a1',
    concept: 'Gestión de cuenta',
    amount: 75000
  }, {
    visitId: 'a4',
    concept: 'Seguimiento de convenio',
    amount: 65000
  }, {
    visitId: 'a2',
    concept: 'Coordinación comercial',
    amount: 50000
  }]
};
function commissionList() {
  const doctor = commissionGroup === 'doctors';
  const records = sampleCommissions[commissionGroup].flatMap(record => {
    const visit = data.visits.find(v => v.id === record.visitId);
    if (!visit) return [];
    return [{
      ...record,
      visit,
      name: doctor ? record.name : registerEntry(visit).rep
    }];
  }).sort((a, b) => b.visit.date.localeCompare(a.visit.date) || a.visit.start - b.visit.start);
  const rows = records.map(record => {
    const {
      visit
    } = record;
    return '<tr><th scope="row">' + escapeHTML(record.name) + '</th><td>' + escapeHTML(record.concept) + '</td><td>' + escapeHTML(branchBy(visit.branch).name) + '</td><td>' + escapeHTML(dateLabel(visit.date)) + '<small>' + time(visit.start) + '–' + time(visit.end) + '</small></td><td class="com-money">' + formatInfusionMoney(record.amount) + '</td></tr>';
  }).join('');
  return '<div class="tablewrap commission-scroll" tabindex="0" role="region" aria-label="Comisiones de ' + commissionGroups[commissionGroup] + '"><table class="commission-table"><thead><tr><th scope="col">' + (doctor ? 'Médico' : 'Representante de ventas') + '</th><th scope="col">Concepto</th>' + '<th scope="col">Centro de infusión</th><th scope="col">Fecha de la sesión</th><th class="com-money" scope="col">Comisión</th>' + '</tr></thead><tbody>' + (rows || '<tr><td colspan="5" class="empty">Sin comisiones registradas.</td></tr>') + '</tbody></table></div><div class="panel-foot commission-note">Importes de ejemplo en MXN.</div>';
}
function comisionesPage() {
  const controls = Object.entries(commissionGroups).map(([key, label]) => '<button type="button" data-commission-group="' + key + '" aria-pressed="' + (commissionGroup === key) + '" aria-controls="commission-list">' + label + '</button>').join('');
  return '<div class="hero"><div><p class="kicker">Operación central</p><h1>Comisiones<i>.</i></h1></div></div>' + '<section class="surface commission-panel"><div class="sectionhead"><h2>Registro de comisiones</h2>' + '<div class="commission-switch" role="group" aria-label="Tipo de comisión">' + controls + '</div></div>' + '<div id="commission-list">' + commissionList() + '</div></section>';
}
document.addEventListener('click', event => {
  const button = event.target.closest('button[data-commission-group]');
  if (!button || commissionGroup === button.dataset.commissionGroup) return;
  const list = document.getElementById('commission-list');
  if (!list) return;
  commissionGroup = button.dataset.commissionGroup;
  button.parentElement.querySelectorAll('button').forEach(item => {
    item.setAttribute('aria-pressed', String(item.dataset.commissionGroup === commissionGroup));
  });
  list.innerHTML = commissionList();
});
const binderProductPrefix = 'klini.centro-oncologico.catalogo.producto.v1.';
const binderSeedProducts = [['Ácido folínico', '50 mg', 'Ampolleta', 'Marca A', 265, 280], ['Ácido folínico', '50 mg', 'Frasco ámpula', 'Marca B', 295, 300], ['Ácido zoledrónico', '4 mg', 'Frasco ámpula', 'Marca A', 960, 1010], ['Ácido zoledrónico', '4 mg', 'Frasco ámpula', 'Marca B', 1120, 1150], ['Ácido zoledrónico', '4 mg', 'Frasco ámpula', 'Marca C', null, null], ['Alemtuzumab', '12 mg', 'Frasco ámpula', 'Marca A', null, null], ['Atezolizumab', '1,200 mg', 'Frasco ámpula', 'Marca A', 18700, 19200], ['Azacitidina', '100 mg', 'Frasco ámpula', 'Marca A', 1850, 1920], ['Azacitidina', '100 mg', 'Frasco ámpula', 'Marca B', 2140, 2140], ['Bendamustina', '100 mg', 'Frasco ámpula', 'Marca A', 3200, 3450]].map(([product, dose, presentation, brand, minPrice, lastPrice], i) => ({
  id: 'cat-' + String(i + 1).padStart(3, '0'),
  active: i !== 5,
  product,
  dose,
  presentation,
  brand,
  stability: '',
  barcode: '',
  minPrice,
  lastPrice,
  minDate: minPrice === null ? '' : '2026-11-20',
  lastDate: lastPrice === null ? '' : '2026-12-08'
}));
function binderProducts() {
  const records = new Map(binderSeedProducts.map(row => [row.id, {
    ...row
  }]));
  try {
    for (let index = 0; index < oncologyStorage.length; index++) {
      const key = oncologyStorage.key(index);
      if (!key?.startsWith(binderProductPrefix)) continue;
      try {
        const row = JSON.parse(oncologyStorage.getItem(key));
        if (row && key === binderProductPrefix + row.id && typeof row.product === 'string' && typeof row.active === 'boolean') {
          records.set(row.id, row);
        }
      } catch {/* A damaged record need not hide the rest of the catalog. */}
    }
  } catch {/* The demonstration catalog remains readable without local storage. */}
  return [...records.values()];
}
function binderStoreProduct(id, change) {
  const key = binderProductPrefix + id;
  const store = async () => {
    const raw = oncologyStorage.getItem(key);
    const previous = raw === null ? binderSeedProducts.find(row => row.id === id) : JSON.parse(raw);
    const next = change(previous);
    await oncologyStorage.setItem(key, JSON.stringify(next));
  };
  return navigator.locks ? navigator.locks.request(key, store) : Promise.resolve().then(store);
}
async function binderToggleProduct(id) {
  try {
    await binderStoreProduct(id, row => {
      if (!row) throw new Error('missing');
      return {
        ...row,
        active: !row.active
      };
    });
    binderRefresh();
  } catch (problem) {
    notify(problem.message);
  }
}
function binderOpenProduct(id) {
  if (!oncologyContext.canEdit) { notify('Tu acceso es de consulta.'); return; }
  const current = id ? binderProducts().find(row => row.id === id) : null;
  if (id && !current) {
    notify('El producto ya no está disponible.');
    return;
  }
  const blank = {
    active: true,
    product: '',
    dose: '',
    presentation: '',
    brand: '',
    stability: '',
    minPrice: null,
    minDate: '',
    lastPrice: null,
    lastDate: '',
    barcode: ''
  };
  const row = current || blank;
  const dialog = document.createElement('dialog');
  dialog.setAttribute('aria-labelledby', 'binder-product-heading');
  const fields = [['product', 'Producto', 'text'], ['brand', 'Denominación comercial', 'text'], ['dose', 'Dosis', 'text'], ['presentation', 'Presentación', 'text'], ['stability', 'Estabilidad reconstituido', 'text'], ['barcode', 'Código de barras', 'text'], ['minPrice', 'Precio de compra más bajo (MXN)', 'number'], ['minDate', 'Fecha del precio más bajo', 'date'], ['lastPrice', 'Último precio de compra (MXN)', 'number'], ['lastDate', 'Fecha de última compra', 'date']];
  const inputs = fields.map(([name, label, type]) => {
    const attributes = type === 'number' ? 'min="0" step="0.01"' : type === 'text' ? 'maxlength="150"' : '';
    return '<label class="field">' + label + '<input name="' + name + '" type="' + type + '" ' + attributes + (name === 'product' ? ' required autofocus' : '') + '></label>';
  }).join('');
  dialog.innerHTML = '<div class="dialog-head"><h2 id="binder-product-heading">' + (current ? 'Editar producto' : 'Nuevo producto') + '</h2><button class="icon-button" type="button" aria-label="Cerrar">' + icon('x') + '</button></div><form class="dialog-body"><div class="formgrid">' + inputs + '</div><label class="check"><input type="checkbox" name="active"> Producto activo</label>' + '<p class="error" role="alert"></p><div class="actions"><button type="button" class="ghost">Cancelar</button>' + '<button class="primary" type="submit">Guardar producto</button></div></form>';
  const form = dialog.querySelector('form');
  const controls = form.elements;
  fields.forEach(([name]) => {
    controls.namedItem(name).value = row[name] ?? '';
  });
  controls.namedItem('active').checked = row.active;
  dialog.querySelector('.icon-button').onclick = dialog.querySelector('.ghost').onclick = () => dialog.close();
  dialog.addEventListener('close', () => dialog.remove(), {
    once: true
  });
  form.onsubmit = async event => {
    event.preventDefault();
    const updated = {
      id: id || 'cat-new-' + newId(),
      active: controls.namedItem('active').checked
    };
    fields.forEach(([name, label, type]) => {
      const input = controls.namedItem(name);
      updated[name] = type === 'number' ? input.value === '' ? null : input.valueAsNumber : input.value.trim();
    });
    if (!updated.product) {
      controls.namedItem('product').focus();
      notify('Escribe el nombre del producto.');
      return;
    }
    if (updated.minPrice !== null && updated.lastPrice !== null && updated.minPrice > updated.lastPrice) {
      notify('El precio más bajo debe ser igual o menor al último precio de compra.');
      return;
    }
    const submit = form.querySelector('[type="submit"]');
    if (submit.disabled) return;
    submit.disabled = true;
    try {
      await binderStoreProduct(updated.id, latest => {
        if (JSON.stringify(latest || null) !== JSON.stringify(current)) throw new Error('changed');
        return updated;
      });
    } catch (problem) {
      notify(problem.message === 'changed' ? 'El producto cambió en otra pestaña. Cierra el formulario y vuelve a abrirlo para ver los cambios.' : problem.message);
      submit.disabled = false;
      return;
    }
    dialog.close();
    binderRefresh();
    notify(current ? 'Producto actualizado.' : 'Producto agregado.');
  };
  document.body.appendChild(dialog);
  dialog.showModal();
}
window.addEventListener('storage', event => {
  if (event.key === null || event.key.startsWith(binderProductPrefix)) binderRefresh();
});
const binderDefaultPriceLists = [{
  id: 'general',
  name: 'Lista general', type: 'Principal'
}, {
  id: 'nube',
  name: 'Convenio · Aseguradora Nube', type: 'Convenio'
}];
const binderListPrefix = 'klini.oncologia.lista.v1.';
const binderListColumns = [
  {key:'name', title:'Nombre de la lista'}, {key:'category', title:'Categoría'},
  {key:'type', title:'Tipo'}, {key:'central', title:'Central'}, {key:'warehouse', title:'Almacén'},
  {key:'institutions', title:'Instituciones asignadas'}, {key:'hospitals', title:'Hospitales asignados'},
  {key:'assignment', title:'Asignación'}, {key:'createdAt', title:'Fecha de creación'}
];
function binderPriceLists() {
  const lists = new Map(binderDefaultPriceLists.map(list => [list.id, {
    ...list, category:'Oncológicos', active:true, central:'', warehouse:'', institutions:[], hospitals:[], createdAt:null
  }]));
  for (let index = 0; index < oncologyStorage.length; index++) {
    const key = oncologyStorage.key(index);
    if (!key?.startsWith(binderListPrefix)) continue;
    try {
      const list = JSON.parse(oncologyStorage.getItem(key));
      if (list?.id === key.slice(binderListPrefix.length) && typeof list.name === 'string') lists.set(list.id, list);
    } catch { /* Invalid cached entries never replace the existing lists. */ }
  }
  return [...lists.values()];
}
function binderListOverview() { return binderTab === 'listas' && binderListId === null; }
function binderListRows() {
  return binderPriceLists().map(list => ({
    ...list, central:list.central || 'Sin asignar', warehouse:list.warehouse || 'Sin asignar',
    institutions:list.institutions.join(' · ') || 'Sin asignar', hospitals:list.hospitals.join(' · ') || 'Sin asignar',
    assignment:list.institutions.length || list.hospitals.length ? 'Asignada' : 'Sin asignar',
    createdAt:list.createdAt ? shortRegisterDate(list.createdAt) : 'Sin registrar'
  }));
}
function binderOpenList(id, assignmentsOnly = false) {
  if (!oncologyContext.canEdit) { notify('Tu acceso es de consulta.'); return; }
  if (document.getElementById('binder-list-dialog')) return;
  const current = id ? binderPriceLists().find(list => list.id === id) : null;
  if (id && !current) return;
  const list = current || {
    id:'lista-' + (globalThis.crypto?.randomUUID?.() || Date.now().toString(36) + Math.random().toString(36).slice(2)),
    name:'', category:'Oncológicos', type:'Principal', active:true, central:'', warehouse:'', institutions:[], hospitals:[]
  };
  const key = binderListPrefix + list.id;
  const savedAtOpen = oncologyStorage.getItem(key);
  const dialog = document.createElement('dialog');
  dialog.id = 'binder-list-dialog';
  dialog.setAttribute('aria-labelledby', 'binder-list-title');
  const title = assignmentsOnly ? 'Editar asignación' : current ? 'Editar lista de precios' : 'Crear nueva lista de precios';
  const textField = (name, label) => `<label class="field">${label}<input name="${name}" maxlength="150" value="${escapeHTML(list[name] || '')}"></label>`;
  const selectField = (name, label, choices, selected) => `<label class="field">${label}<select name="${name}">${options(choices, selected)}</select></label>`;
  dialog.innerHTML = `<div class="dialog-head"><div><h2 id="binder-list-title">${title}</h2>
    <p>${current ? escapeHTML(list.name) : 'Organiza los precios del catálogo oncológico.'}</p></div>
    <button type="button" class="icon-button" aria-label="Cerrar" data-list-close>${icon('x')}</button></div>
    <form class="dialog-body"><div class="formgrid">
    ${assignmentsOnly ? '' : `<label class="field full">Nombre de la lista *<input name="name" maxlength="150" value="${escapeHTML(list.name)}" required autofocus></label>
      ${selectField('category','Categoría',[['Oncológicos','Oncológicos'],['Nutricionales','Nutricionales'],['Mixta','Mixta']],list.category)}
      ${selectField('type','Tipo',[['Principal','Principal'],['Convenio','Convenio']],list.type)}`}
    ${textField('central','Central')}${textField('warehouse','Almacén')}
    ${assignmentsOnly ? '' : selectField('active','Estado',[['true','Activa'],['false','Inactiva']],String(list.active))}
    ${assignmentsOnly ? `<label class="field full">Instituciones asignadas<textarea name="institutions" rows="4" maxlength="10049" placeholder="Una institución por renglón">${escapeHTML(list.institutions.join('\n'))}</textarea><small>Hasta 50 instituciones; escribe su nombre completo.</small></label>
      <label class="field full">Hospitales asignados<textarea name="hospitals" rows="4" maxlength="20099" placeholder="Un hospital por renglón">${escapeHTML(list.hospitals.join('\n'))}</textarea><small>Hasta 100 hospitales; escribe su nombre completo.</small></label>` : ''}
    </div><div class="actions"><button type="button" class="ghost" data-list-close>Cancelar</button>
      <button type="submit" class="primary">${assignmentsOnly ? 'Guardar asignación' : 'Guardar lista'}</button></div></form>`;
  dialog.addEventListener('click', event => { if (event.target.closest('[data-list-close]')) dialog.close(); });
  dialog.addEventListener('close', () => dialog.remove(), {once:true});
  const form = dialog.querySelector('form');
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    const submit = form.querySelector('[type=submit]');
    if (submit.disabled) return;
    const field = name => form.elements.namedItem(name).value.trim();
    const updated = {...list, central:field('central'), warehouse:field('warehouse')};
    if (assignmentsOnly) {
      updated.institutions = field('institutions').split(/\r?\n/).map(value => value.trim()).filter(Boolean);
      updated.hospitals = field('hospitals').split(/\r?\n/).map(value => value.trim()).filter(Boolean);
    } else {
      Object.assign(updated, {name:field('name'), category:field('category'), type:field('type'), active:field('active') === 'true'});
      if (!updated.name) { notify('Escribe el nombre de la lista.'); return; }
    }
    submit.disabled = true;
    try {
      if (oncologyStorage.getItem(key) !== savedAtOpen) throw new Error('La lista cambió. Cierra y vuelve a abrir el formulario.');
      await oncologyStorage.setItem(key, JSON.stringify(updated));
      dialog.close();
      render();
      notify(assignmentsOnly ? 'Asignación guardada.' : current ? 'Lista de precios actualizada.' : 'Lista de precios creada.');
    } catch (error) { notify(error.message); submit.disabled = false; }
  });
  document.body.appendChild(dialog);
  dialog.showModal();
}
function binderOpenHospitals(id) {
  const list = binderPriceLists().find(item => item.id === id);
  if (!list || document.getElementById('binder-hospitals-dialog')) return;
  const dialog = document.createElement('dialog');
  dialog.id = 'binder-hospitals-dialog';
  dialog.setAttribute('aria-labelledby', 'binder-hospitals-title');
  dialog.innerHTML = `<div class="dialog-head"><div><h2 id="binder-hospitals-title">Hospitales asignados</h2><p>${escapeHTML(list.name)}</p></div>
    <button type="button" class="icon-button" aria-label="Cerrar" data-list-close>${icon('x')}</button></div>
    <div class="dialog-body">${list.hospitals.length ? '<ul class="binder-assigned-hospitals">' + list.hospitals.map(name => '<li>' + escapeHTML(name) + '</li>').join('') + '</ul>' : '<p>No hay hospitales asignados a esta lista.</p>'}
    <div class="actions"><button type="button" class="primary" data-list-close>Cerrar</button></div></div>`;
  dialog.addEventListener('click', event => { if (event.target.closest('[data-list-close]')) dialog.close(); });
  dialog.addEventListener('close', () => dialog.remove(), {once:true});
  document.body.appendChild(dialog);
  dialog.showModal();
}
function binderShowList(id) {
  if (id !== null && !binderPriceLists().some(list => list.id === id)) return;
  binderListId = id;
  render();
  document.getElementById('binder-sheet')?.focus({preventScroll:true});
}
const binderPriceColumns = [{
  key: 'product',
  title: 'Producto'
}, {
  key: 'dose',
  title: 'Dosis'
}, {
  key: 'presentation',
  title: 'Presentación'
}, {
  key: 'brand',
  title: 'Denominación comercial'
}, {
  key: 'price',
  title: 'Precio de lista (MXN)'
}, {
  key: 'validFrom',
  title: 'Vigente desde'
}];

// Importes ilustrativos en centavos por presentación y convenio.
const binderDemoPriceCents = {
  'cat-001': {
    general: 48000,
    nube: 45500
  },
  'cat-002': {
    general: 52000,
    nube: 49500
  },
  'cat-003': {
    general: 210000,
    nube: 190000
  },
  'cat-004': {
    general: 240000,
    nube: 225000
  },
  'cat-005': {
    general: 215000,
    nube: 198000
  },
  'cat-006': {
    general: 3850000,
    nube: 3725000
  },
  'cat-007': {
    general: 3975000,
    nube: 3815000
  },
  'cat-008': {
    general: 325000,
    nube: 305000
  },
  'cat-009': {
    general: 338000,
    nube: 310000
  },
  'cat-010': {
    general: 575000,
    nube: 549000
  }
};
function binderPriceKey(productId, listId) {
  return 'klini.oncologia.precio.v1.' + listId + '.' + productId;
}
function binderStoredPrice(key) {
  try {
    return oncologyStorage.getItem(key);
  } catch {
    return null;
  }
}
function binderValidPriceDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(value + 'T12:00:00Z');
  return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}
function binderReadPrice(productId, listId, saved) {
  if (saved != null) {
    try {
      const entry = JSON.parse(saved);
      if (entry && Number.isSafeInteger(entry.cents) && entry.cents >= 0 && binderValidPriceDate(entry.validFrom)) return entry;
    } catch {
      // Ante un dato ilegible, la fila permite volver a registrar su importe.
    }
    return null;
  }
  const cents = binderDemoPriceCents[productId]?.[listId];
  return Number.isSafeInteger(cents) ? {
    cents,
    validFrom: '2026-12-01'
  } : null;
}
function binderPriceRows(listId, products) {
  return products.map(product => {
    const saved = binderStoredPrice(binderPriceKey(product.id, listId));
    const entry = binderReadPrice(product.id, listId, saved);
    return {
      id: product.id,
      product: product.product,
      dose: product.dose || '—',
      presentation: product.presentation || '—',
      brand: product.brand || '—',
      price: entry ? formatInfusionMoney(entry.cents) : 'Sin registrar',
      validFrom: entry ? shortRegisterDate(entry.validFrom) : '—'
    };
  });
}
function binderOpenPrice(productId, listId) {
  if (!oncologyContext.canEdit) { notify('Tu acceso es de consulta.'); return; }
  const product = binderProducts().find(item => item.id === productId);
  const list = binderPriceLists().find(item => item.id === listId);
  if (!product || !list || document.getElementById('binder-price-dialog')) return;
  const key = binderPriceKey(productId, listId);
  const savedAtOpen = binderStoredPrice(key);
  const entry = binderReadPrice(productId, listId, savedAtOpen);
  const dialog = document.createElement('dialog');
  dialog.id = 'binder-price-dialog';
  dialog.setAttribute('aria-labelledby', 'binder-price-title');
  dialog.setAttribute('aria-describedby', 'binder-price-context');
  dialog.innerHTML = `
    <div class="dialog-head">
      <div><h2 id="binder-price-title">${entry ? 'Editar precio' : 'Registrar precio'}</h2>
        <p id="binder-price-context">${escapeHTML(list.name)}</p>
      </div>
      <button type="button" class="icon-button" aria-label="Cerrar" data-price-close>${icon('x')}</button>
    </div>
    <form class="dialog-body">
      <p class="binder-price-product"><strong>${escapeHTML(product.product)}</strong><br>
        ${[product.brand, product.dose, product.presentation].filter(Boolean).map(escapeHTML).join(' · ')}</p>
      <div class="formgrid">
        <label class="field">Precio de lista (MXN)
          <input name="amount" type="number" inputmode="decimal" min="0" max="999999999.99" step="0.01" placeholder="0.00" required autofocus>
        </label>
        <label class="field">Vigente desde<input name="validFrom" type="date" min="0001-01-01" max="9999-12-31" required></label>
      </div>
      <p class="error" role="alert"></p>
      <div class="actions"><button type="button" class="ghost" data-price-close>Cancelar</button>
        <button type="submit" class="primary">Guardar precio</button></div>
    </form>`;
  document.body.appendChild(dialog);
  const form = dialog.querySelector('form');
  const amount = form.elements.namedItem('amount');
  const date = form.elements.namedItem('validFrom');
  amount.value = entry ? (entry.cents / 100).toFixed(2) : '';
  date.value = entry?.validFrom || DEMO_DATE;
  dialog.addEventListener('click', event => {
    if (event.target.closest('[data-price-close]') || event.target === dialog) dialog.close();
  });
  dialog.addEventListener('close', () => dialog.remove(), {
    once: true
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const cents = Math.round(amount.valueAsNumber * 100);
    if (!Number.isSafeInteger(cents) || cents < 0 || !binderValidPriceDate(date.value)) {
      notify('Revisa el importe y la fecha.');
      return;
    }
    try {
      if (oncologyStorage.getItem(key) !== savedAtOpen) {
        notify('Este precio cambió en otra ventana. Cierra y vuelve a abrir la edición para ver el importe actual.');
        return;
      }
      await oncologyStorage.setItem(key, JSON.stringify({
        cents,
        validFrom: date.value
      }));
    } catch (problem) {
      notify(problem.message);
      return;
    }
    dialog.close();
    binderRefresh();
    notify('Precio guardado');
  });
  dialog.showModal();
}
const binderCatalogColumns = [{
  key: 'active',
  title: 'Estado'
}, {
  key: 'product',
  title: 'Producto'
}, {
  key: 'dose',
  title: 'Dosis'
}, {
  key: 'presentation',
  title: 'Presentación'
}, {
  key: 'brand',
  title: 'Denominación comercial'
}, {
  key: 'stability',
  title: 'Estabilidad reconstituido'
}, {
  key: 'minPrice',
  title: 'Precio de compra más bajo'
}, {
  key: 'minDate',
  title: 'Fecha',
  description: 'Fecha del precio más bajo'
}, {
  key: 'lastPrice',
  title: 'Último precio de compra'
}, {
  key: 'lastDate',
  title: 'Fecha',
  description: 'Fecha de la última compra'
}, {
  key: 'barcode',
  title: 'Código de barras'
}];
const binderSections = {
  catalogo: 'Catálogo',
  listas: 'Listas de precios'
};
let binderTab = 'catalogo';
let binderListId = null;
const binderStates = new Map();
function binderState() {
  const key = binderTab === 'catalogo' ? 'catalogo' : binderListOverview() ? 'listas' : 'lista/' + binderListId;
  if (!binderStates.has(key)) binderStates.set(key, {
    search: '', status: 'all',
    selections: new Map()
  });
  return binderStates.get(key);
}
function binderColumns() {
  return binderTab === 'catalogo' ? binderCatalogColumns : binderListOverview() ? binderListColumns : binderPriceColumns;
}
function binderRows() {
  if (binderListOverview()) return binderListRows();
  const products = binderProducts();
  if (binderTab === 'listas') return binderPriceRows(binderListId, products);
  return products.map(product => ({
    ...product,
    active: product.active ? 'Activo' : 'Inactivo',
    minPrice: product.minPrice == null ? '—' : formatInfusionMoney(Math.round(product.minPrice * 100)),
    lastPrice: product.lastPrice == null ? '—' : formatInfusionMoney(Math.round(product.lastPrice * 100)),
    minDate: product.minDate ? shortRegisterDate(product.minDate) : '—',
    lastDate: product.lastDate ? shortRegisterDate(product.lastDate) : '—',
    barcode: product.barcode || 'Sin registrar'
  }));
}
function binderFilteredRows(except) {
  const state = binderState();
  const query = fold(state.search);
  const columns = binderColumns();
  return binderRows().filter(row => (!binderListOverview() || state.status === 'all' || row.active === (state.status === 'active'))
    && (!query || columns.some(col => fold(String(row[col.key] || '')).includes(query)))
    && [...state.selections].every(([key, selected]) => key === except || selected.has(row[key] || '—')));
}
function binderFilter(key, anchor) {
  const state = binderState();
  const column = binderColumns().find(col => col.key === key);
  if (!column) return;
  showRegisterFilter(key, anchor, {
    columns: {
      [key]: {
        title: column.description || column.title
      }
    },
    selections: state.selections,
    options: () => {
      const values = new Set(binderFilteredRows(key).map(row => row[key] || '—'));
      for (const value of state.selections.get(key) || []) values.add(value);
      return [...values].sort((a, b) => a.localeCompare(b, 'es', {
        numeric: true
      })).map(value => ({
        value,
        label: value
      }));
    },
    apply: (_, selected) => {
      if (selected === null) state.selections.delete(key);else state.selections.set(key, selected);
      binderRefresh();
      document.querySelector('[data-binder-filter="' + key + '"]')?.focus({
        preventScroll: true
      });
    }
  });
}
function binderHeader(col) {
  const name = col.description || col.title;
  const active = binderState().selections.has(col.key);
  return '<th scope="col"><div class="binder-th"><span>' + col.title + '</span>' + '<button type="button" class="register-funnel' + (active ? ' is-filtered' : '') + '" data-binder-filter="' + col.key + '" title="Filtrar por ' + name + '" aria-label="Filtrar por ' + name + (active ? ', filtro activo' : '') + '" aria-haspopup="dialog" aria-expanded="false">' + icon('funnel') + '</button></div></th>';
}
function binderCells(row, columns) {
  const id = escapeHTML(row.id);
  const name = escapeHTML([row.product, row.brand, row.dose].filter(Boolean).join(' · '));
  const cells = columns.map(({
    key
  }) => {
    const value = row[key] || '—';
    if (key === 'active') return '<td><button class="binder-status" type="button" role="switch" aria-label="Producto activo, ' + name + '" aria-checked="' + (value === 'Activo') + '" data-binder-active="' + id + '">' + '<span class="binder-track" aria-hidden="true"></span>' + value + '</button></td>';
    const cellClass = ['minPrice', 'lastPrice', 'price'].includes(key) ? 'binder-money' : key === 'product' ? 'binder-product' : ['—', 'Sin registrar'].includes(value) ? 'binder-muted' : '';
    return '<td class="' + cellClass + '">' + escapeHTML(value) + '</td>';
  }).join('');
  return '<tr>' + cells + '<td><button type="button" class="binder-edit" data-binder-edit="' + id + '" aria-label="Editar ' + (binderTab === 'listas' ? 'precio de ' : '') + name + '">Editar</button></td></tr>';
}
function binderGrid(rows) {
  if (binderListOverview()) return binderListsGrid(rows);
  const columns = binderColumns();
  return '<table class="binder-grid" aria-label="' + binderSections[binderTab] + '"><thead><tr>' + columns.map(binderHeader).join('') + '<th scope="col">Editar</th></tr></thead><tbody>' + (rows.length ? rows.map(row => binderCells(row, columns)).join('') : '<tr><td class="empty" colspan="' + (columns.length + 1) + '">Sin productos que coincidan con la búsqueda y los filtros.</td></tr>') + '</tbody></table>';
}
function binderCount(rows) {
  if (binderListOverview()) return rows.length + (rows.length === 1 ? ' lista' : ' listas');
  return rows.length + (rows.length === 1 ? ' producto' : ' productos');
}
function binderListsGrid(rows) {
  const headers = binderListColumns.map(col => col.key === 'assignment' ? '<th scope="col">Asignación</th>' : binderHeader(col)).join('');
  const cells = row => {
    const id = escapeHTML(row.id), name = escapeHTML(row.name);
    const data = binderListColumns.map(({key}) => {
      const value = escapeHTML(row[key]);
      if (key === 'name') return `<td class="binder-list-name"><strong>${value}</strong>${row.active ? '' : '<small class="binder-list-inactive">Inactiva</small>'}</td>`;
      if (key === 'category' || key === 'type') return `<td><span class="binder-list-badge ${key === 'type' ? 'is-type' : row.category === 'Nutricionales' ? 'is-nutrition' : ''}">${value}</span></td>`;
      if (key === 'hospitals') return `<td class="binder-list-action"><button type="button" class="binder-list-button" data-list-hospitals="${id}" aria-label="Ver hospitales de ${name}">Ver</button></td>`;
      if (key === 'assignment') return `<td class="binder-list-action"><button type="button" class="binder-list-button" data-list-assign="${id}" aria-label="Editar asignación de ${name}">Editar asignación</button></td>`;
      return `<td class="${['Sin asignar','Sin registrar'].includes(row[key]) ? 'binder-muted' : ''}">${value}</td>`;
    }).join('');
    return `<tr>${data}<td class="binder-list-action"><button type="button" class="binder-list-button is-light" data-list-view="${id}" aria-label="Ver precios de ${name}">Ver</button></td>
      <td class="binder-list-action"><button type="button" class="binder-list-button" data-list-edit="${id}" aria-label="Editar lista ${name}">Editar</button></td></tr>`;
  };
  return `<table class="binder-grid binder-lists-grid" aria-label="Listas de precios y asignaciones"><thead><tr>${headers}<th scope="col">Ver</th><th scope="col">Editar</th></tr></thead>
    <tbody>${rows.length ? rows.map(cells).join('') : '<tr><td colspan="11" class="empty">No hay listas que coincidan con la búsqueda y los filtros.</td></tr>'}</tbody></table>`;
}
function binderListsHeading() {
  return 'Listas de precios - ' + ({all:'Todos', active:'Activas', inactive:'Inactivas'}[binderState().status] || 'Todos');
}
function binderListsPage() {
  const state = binderState(), rows = binderFilteredRows();
  return `<div class="binder-lists-heading"><div><h2 id="binder-lists-heading">${binderListsHeading()}</h2><p>Revisa las listas y sus asignaciones.</p></div>
    <button type="button" class="binder-list-create" data-list-new>${icon('plus')}Crear nueva lista de precios</button></div>
    <div class="binder-lists-search"><label class="search">${icon('search')}<input id="binder-search" type="search" placeholder="Buscar lista..." aria-label="Buscar lista" value="${escapeHTML(state.search)}"></label>
    <label class="select"><select id="binder-list-status" aria-label="Estado de la lista">${options([['all','Todos los estados'],['active','Activas'],['inactive','Inactivas']],state.status)}</select></label></div>
    <div class="binder-lists-scroll" id="binder-grid-host" role="region" aria-label="Tabla de listas de precios" tabindex="0">${binderGrid(rows)}</div>
    <div class="binder-foot"><span>Listas de precios y asignaciones</span><span id="binder-count" role="status">${binderCount(rows)}</span></div>`;
}
function binderPage() {
  const catalog = binderTab === 'catalogo';
  const tabs = Object.entries(binderSections).map(([key, name]) => {
    const selected = key === binderTab;
    return '<button class="binder-tab" type="button" role="tab" id="binder-tab-' + key + '" aria-selected="' + selected + '" tabindex="' + (selected ? 0 : -1) + '" aria-controls="binder-sheet" data-binder-tab="' + key + '">' + name + '</button>';
  }).join('');
  const shellStart = '<div class="hero"><div><p class="kicker">Operación central</p><h1>Catálogo y listas de precios<i>.</i></h1></div></div><section class="binder-module"><div class="binder-tabs" role="tablist" aria-label="Catálogo y listas de precios">' + tabs + '</div><div class="binder-sheet" role="tabpanel" id="binder-sheet" tabindex="-1" aria-labelledby="binder-tab-' + binderTab + '">';
  if (binderListOverview()) return shellStart + binderListsPage() + '</div></section>';
  const list = catalog ? null : binderPriceLists().find(item => item.id === binderListId);
  const back = catalog ? '' : '<button type="button" class="binder-list-back" data-list-back>← Volver a listas de precios</button>';
  const rows = binderFilteredRows();
  return shellStart + back + '<div class="binder-toolbar"><h2>' + (catalog ? 'Catálogo de oncológicos' : escapeHTML(list?.name || 'Lista de precios')) + '</h2><div class="binder-tools"><label class="search">' + icon('search') + '<input id="binder-search" type="search" placeholder="Buscar producto" aria-label="Buscar producto" value="' + escapeHTML(binderState().search) + '"></label>' + (catalog ? '<button class="primary" type="button" data-binder-new>' + icon('plus') + 'Nuevo producto</button>' : '') + '<button type="button" class="soft" data-binder-download>' + icon('download') + 'Descargar</button></div></div>' + '<div class="binder-scroll" id="binder-grid-host" role="region" aria-label="Tabla de productos" tabindex="0">' + binderGrid(rows) + '</div><div class="binder-foot"><span>Precios en MXN</span><span id="binder-count" role="status">' + binderCount(rows) + '</span></div></div></section>';
}
function binderRefresh() {
  if (view !== 'central' || centralSection !== 'catalogo') return;
  const grid = document.getElementById('binder-grid-host');
  if (!grid) return;
  closeRegisterFilter();
  const rows = binderFilteredRows();
  grid.innerHTML = binderGrid(rows);
  applyOncologyPermissions();
  document.getElementById('binder-count').textContent = binderCount(rows);
  if (binderListOverview()) document.getElementById('binder-lists-heading').textContent = binderListsHeading();
}
function binderDownload() {
  const columns = binderColumns();
  const lines = [columns.map(col => col.description || col.title)];
  binderFilteredRows().forEach(row => lines.push(columns.map(col => row[col.key] === '—' ? '' : row[col.key] || '')));
  const quote = value => {
    const text = String(value);
    const safe = /^[\s]*[=+@-]/.test(text) || /^[\t\r]/.test(text) ? "'" + text : text;
    return '"' + safe.replace(/"/g, '""') + '"';
  };
  const csv = lines.map(line => line.map(quote).join(',')).join('\r\n');
  const url = URL.createObjectURL(new Blob(['\uFEFF', csv], {
    type: 'text/csv;charset=utf-8'
  }));
  const link = document.createElement('a');
  link.href = url;
  link.download = (binderTab === 'catalogo' ? 'Klini-catalogo' : 'Klini-precios-' + binderListId) + '.csv';
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
function binderSelectTab(key) {
  if (!Object.hasOwn(binderSections, key)) return;
  if (key !== binderTab || key === 'listas' && binderListId !== null) {
    binderTab = key;
    if (key === 'listas') binderListId = null;
    render();
  }
  document.getElementById('binder-tab-' + key)?.focus({
    preventScroll: true
  });
}
document.addEventListener('click', event => {
  const button = event.target.closest('.binder-module button');
  if (!button) return;
  if (button.hasAttribute('data-list-new')) { binderOpenList(); return; }
  if (button.hasAttribute('data-list-view')) { binderShowList(button.dataset.listView); return; }
  if (button.hasAttribute('data-list-back')) { binderShowList(null); return; }
  if (button.hasAttribute('data-list-edit')) { binderOpenList(button.dataset.listEdit); return; }
  if (button.hasAttribute('data-list-assign')) { binderOpenList(button.dataset.listAssign, true); return; }
  if (button.hasAttribute('data-list-hospitals')) { binderOpenHospitals(button.dataset.listHospitals); return; }
  if (button.hasAttribute('data-binder-tab')) binderSelectTab(button.dataset.binderTab);else if (button.hasAttribute('data-binder-filter')) binderFilter(button.dataset.binderFilter, button);else if (button.hasAttribute('data-binder-new')) binderOpenProduct();else if (button.hasAttribute('data-binder-download')) binderDownload();else if (button.hasAttribute('data-binder-active')) binderToggleProduct(button.dataset.binderActive);else if (button.hasAttribute('data-binder-edit')) {
    if (binderTab === 'catalogo') binderOpenProduct(button.dataset.binderEdit);else binderOpenPrice(button.dataset.binderEdit, binderListId);
  }
});
document.addEventListener('keydown', event => {
  if (!event.target.closest('[data-binder-tab]')) return;
  const keys = Object.keys(binderSections);
  const key = {
    Home: keys[0],
    End: keys[1],
    ArrowLeft: keys[1 - keys.indexOf(binderTab)],
    ArrowRight: keys[1 - keys.indexOf(binderTab)]
  }[event.key];
  if (key) {
    event.preventDefault();
    binderSelectTab(key);
  }
});
document.addEventListener('input', event => {
  if (event.target.id !== 'binder-search') return;
  binderState().search = event.target.value;
  binderRefresh();
});
document.addEventListener('change', event => {
  if (event.target.id !== 'binder-list-status' || !['all','active','inactive'].includes(event.target.value) || !binderListOverview()) return;
  binderState().status = event.target.value;
  binderRefresh();
});
window.addEventListener('storage', event => {
  if (event.key?.startsWith('klini.oncologia.precio.v1.')) binderRefresh();
});
document.getElementById('infusion-close').innerHTML = icon('x');
render();
