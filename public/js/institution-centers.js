(() => {
  'use strict';
  const dialog = document.getElementById('institution-agents');
  if (!dialog) return;

  const find = selector => dialog.querySelector(selector);
  const dashboard = find('[data-reports]');
  const overview = find('[data-overview]');
  const detail = find('[data-detail]');
  const templates = find('[data-templates]');
  const track = find('[data-report-track]');
  const cards = [...overview.querySelectorAll('[data-report]')];
  const search = find('[data-report-search]');
  const run = find('[data-run]');
  const output = find('[data-output]');
  const message = find('[data-message]');
  const time = find('.ia-result time');
  const content = find('[data-center-content]');
  const status = find('[data-center-status]');
  let current = null;
  let execution = null;

  // The dashboard comes with the page. Only the editable templates load on demand.
  async function loadTemplates() {
    if (content.hasAttribute('aria-busy')) return;
    content.setAttribute('aria-busy', 'true');
    content.replaceChildren();
    status.hidden = false;
    status.textContent = 'Cargando plantillas…';
    try {
      const response = await fetch(dialog.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!response.ok || response.redirected) throw new Error();
      const fragment = document.createElement('template');
      fragment.innerHTML = await response.text();
      if (!fragment.content.querySelector('[data-agent-center-config]')) throw new Error();
      content.replaceChildren(fragment.content);
      document.dispatchEvent(new CustomEvent('agents:loaded'));
      status.hidden = true;
    } catch {
      status.textContent = 'No se pudieron cargar las plantillas. Vuelve al inicio e inténtalo de nuevo.';
    } finally {
      content.removeAttribute('aria-busy');
    }
  }

  function updateArrows() {
    find('[data-slide="-1"]').disabled = track.scrollLeft <= 1;
    find('[data-slide="1"]').disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 1;
  }

  dialog.querySelectorAll('[data-slide]').forEach(button => {
    button.addEventListener('click', () => {
      const step = track.firstElementChild.offsetWidth + parseFloat(getComputedStyle(track).columnGap);
      track.scrollBy({
        left: Number(button.dataset.slide) * step * Math.max(1, Math.floor(track.clientWidth / step)),
        behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
      });
    });
  });
  track.addEventListener('scroll', updateArrows, { passive: true });
  new ResizeObserver(updateArrows).observe(track);

  function filterCards() {
    const normalize = text => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const query = normalize(search.value.trim());
    let count = 0;
    cards.forEach(card => {
      card.hidden = !normalize(card.textContent + ' ' + card.dataset.scope).includes(query);
      if (!card.hidden) count++;
    });
    find('[data-total]').textContent = count === 1 ? '1 agente' : count + ' agentes';
    find('[data-no-match]').hidden = count > 0;
  }
  search.addEventListener('input', filterCards);

  function busy(value) {
    run.disabled = value;
    run.querySelector('span').textContent = value ? 'Ejecutando…' : 'Correr agente';
    output.setAttribute('aria-busy', String(value));
  }

  function show(view, card = null, focus = true) {
    execution?.abort();
    execution = null;
    current = card;
    busy(false);
    message.textContent = 'Pulsa «Correr agente» para consultar los datos actuales de la institución.';
    output.replaceChildren();
    time.hidden = true;
    dashboard.hidden = view === templates;
    templates.hidden = view !== templates;
    detail.hidden = view !== detail;
    overview.hidden = view !== overview;
    if (view === templates) {
      if (!content.querySelector('[data-agent-center]')) loadTemplates();
    } else {
      if (card) {
        find('#ia-report-title').textContent = card.querySelector('strong').textContent;
        find('[data-purpose]').textContent = card.dataset.scope;
        find('[data-detail-icon]').replaceChildren(card.querySelector('svg').cloneNode(true));
      } else {
        search.value = '';
        filterCards();
        track.scrollLeft = 0;
      }
      for (const tile of track.children) {
        const selected = tile.dataset.report === card?.dataset.report;
        tile.setAttribute('aria-pressed', String(selected));
        if (selected && card) tile.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      }
      updateArrows();
    }
    find('.ia-scroll').scrollTop = 0;
    if (focus) view.querySelector('h3').focus({ preventScroll: true });
  }

  dialog.querySelectorAll('[data-home]').forEach(button => button.addEventListener('click', () => show(overview)));
  dashboard.querySelectorAll('[data-report]').forEach(button => button.addEventListener('click', () => {
    show(detail, cards.find(card => card.dataset.report === button.dataset.report));
  }));
  find('[data-show-templates]').addEventListener('click', () => show(templates));

  function add(parent, tag, text) {
    const element = document.createElement(tag);
    if (text != null) element.textContent = text;
    parent.append(element);
    return element;
  }

  function display(report) {
    time.dateTime = report.ran_at;
    time.textContent = new Date(report.ran_at).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
    time.hidden = false;
    message.textContent = report.summary;
    const metrics = add(output, 'dl');
    for (const [name, value] of Object.entries(report.metrics)) {
      const item = add(metrics, 'div');
      add(item, 'dt', name);
      add(item, 'dd', value);
    }
    const next = add(output, 'div');
    next.className = 'ia-recommendation';
    add(next, 'strong', 'Recomendación');
    add(next, 'p', report.recommendation);
    if (!report.rows.length) return;
    const container = add(output, 'div');
    container.className = 'ia-table';
    container.tabIndex = 0;
    const table = add(container, 'table');
    table.setAttribute('aria-label', find('#ia-report-title').textContent);
    table.setAttribute('data-drsam-table-filter-skip', '');
    const header = table.createTHead().insertRow();
    report.columns.forEach(label => { add(header, 'th', label).scope = 'col'; });
    const body = table.createTBody();
    for (const row of report.rows) {
      const tr = body.insertRow();
      row.forEach(cell => add(tr, 'td', cell ?? '—'));
    }
  }

  run.addEventListener('click', async () => {
    if (!current || execution) return;
    const request = new AbortController();
    execution = request;
    busy(true);
    output.replaceChildren();
    time.hidden = true;
    message.textContent = 'Consultando los datos de la institución…';
    try {
      const response = await fetch(current.dataset.url, {
        method: 'POST', signal: request.signal,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': dashboard.dataset.csrf },
      });
      if (request.signal.aborted) return;
      if (response.redirected || response.status === 401 || response.status === 419) {
        message.textContent = 'Tu sesión venció. Actualiza la página e inicia sesión de nuevo.';
        return;
      }
      if (response.status === 403) {
        message.textContent = 'No tienes permiso para ejecutar agentes en esta institución.';
        return;
      }
      if (!response.ok) throw new Error();
      const report = await response.json();
      if (request.signal.aborted) return;
      if (report.agent !== current.dataset.report) throw new Error();
      display(report);
      message.scrollIntoView({ block: 'nearest' });
    } catch {
      if (!request.signal.aborted) message.textContent = 'No se pudo ejecutar el agente. Pulsa «Correr agente» para volver a intentarlo.';
    } finally {
      if (execution === request) {
        execution = null;
        busy(false);
      }
    }
  });

  document.querySelectorAll('[data-center-open]').forEach(trigger => {
    const center = document.getElementById(trigger.getAttribute('aria-controls'));
    trigger.addEventListener('click', event => {
      event.preventDefault();
      center.showModal();
      if (center === dialog) show(overview, null, false);
    });
    center.querySelector('[data-center-close]').addEventListener('click', () => center.close());
  });
  dialog.addEventListener('close', () => show(overview, null, false));
  dialog.addEventListener('agents:refresh', loadTemplates);
  if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
})();
