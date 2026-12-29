function initializeAgentCenter() {
  'use strict';
  const root = document.querySelector('[data-agent-center]');
  if (!root || root.dataset.initialized) return;
  const config = JSON.parse(document.querySelector('[data-agent-center-config]').textContent);
  root.dataset.initialized = 'true';
  const agents = new Map(config.agents.map(agent => [agent.id, agent]));
  const dialog = document.querySelector('[data-agent-dialog]');
  const form = dialog.querySelector('form');
  const success = document.querySelector('[data-agent-success]');
  const fields = ['name', 'objective', 'instructions', 'response_format', 'report_columns'];
  const sourceInputs = [...form.querySelectorAll('input[name="sources"]')];
  const sourceToggle = form.querySelector('[data-agent-source-toggle]');
  const errorBox = form.querySelector('[data-agent-errors]');
  const saveState = form.querySelector('[data-agent-save-state]');
  let editing = null;
  let trigger = null;
  let saving = false;
  let reloadAfterSuccess = false;
  let selected = 'all';
  let configuration = 'all';
  const normalize = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');

  const filter = () => {
    const search = normalize(root.querySelector('[data-agent-search]').value.trim());
    const status = root.querySelector('[data-agent-state]').value;
    let visible = 0;
    root.querySelectorAll('[data-agent-row]').forEach(row => {
      const agent = agents.get(row.dataset.agentRow);
      row.hidden = (selected !== 'all' && selected !== agent.id)
        || (status !== 'all' && status !== agent.status)
        || (configuration === 'configured' && !agent.updated_at)
        || (configuration === 'default' && !!agent.updated_at)
        || !normalize(`${agent.name} ${agent.objective} ${agent.instructions}`).includes(search);
      if (!row.hidden) visible++;
    });
    root.querySelector('[data-agent-count]').textContent = `${visible} de ${agents.size} agentes`;
    root.querySelector('[data-agent-empty]').hidden = visible !== 0;
  };
  root.querySelectorAll('[data-agent-filter]').forEach(button => button.addEventListener('click', () => {
    selected = button.dataset.agentFilter;
    root.querySelectorAll('[data-agent-filter]').forEach(item => {
      item.classList.toggle('is-active', item === button);
      item.setAttribute('aria-pressed', String(item === button));
    });
    filter();
  }));
  root.querySelectorAll('[data-agent-configuration]').forEach(button => button.addEventListener('click', () => {
    configuration = button.dataset.agentConfiguration;
    root.querySelectorAll('[data-agent-configuration]').forEach(item => {
      item.classList.toggle('is-active', item === button);
      item.setAttribute('aria-pressed', String(item === button));
    });
    filter();
  }));
  root.querySelector('[data-agent-search]').addEventListener('input', filter);
  root.querySelector('[data-agent-state]').addEventListener('change', filter);
  const agentUrl = (id, suffix = '') => `${config.updateBase}/${encodeURIComponent(id)}${suffix}?${new URLSearchParams(config.context)}`;
  const headers = {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf};
  root.querySelectorAll('[data-agent-toggle]').forEach(button => button.addEventListener('click', async () => {
    if (button.hasAttribute('aria-busy')) return;
    const agent = agents.get(button.dataset.agentToggle);
    const row = button.closest('[data-agent-row]');
    const edit = row.querySelector('[data-agent-edit]');
    const error = row.querySelector('[data-agent-toggle-error]');
    button.setAttribute('aria-busy', 'true');
    edit.disabled = true;
    error.hidden = true;
    try {
      const response = await fetch(agentUrl(agent.id, '/status'), {
        method: 'PATCH', headers,
        body: JSON.stringify({status: agent.status === 'active' ? 'inactive' : 'active', version: agent.version}),
      });
      if (!response.ok) {
        if (response.status === 409) {
          error.textContent = 'Otra sesión modificó el agente. Actualiza la página para ver los cambios.';
          error.hidden = false;
          return;
        }
        throw new Error();
      }
      const {agent: saved} = await response.json();
      const active = saved.status === 'active';
      agents.set(saved.id, saved);
      button.setAttribute('aria-checked', String(active));
      button.textContent = active ? 'ON' : 'OFF';
      filter();
      if (row.hidden) root.querySelector('[data-agent-state]').focus({preventScroll: true});
    } catch {
      error.textContent = 'No se pudo confirmar el cambio de estado. Vuelve a intentarlo.';
      error.hidden = false;
    } finally {
      button.removeAttribute('aria-busy');
      edit.disabled = false;
    }
  }));
  const track = root.querySelector('[data-agent-track]');
  const scroll = direction => track.scrollBy({left: direction * 320, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
  root.querySelector('[data-agent-prev]').addEventListener('click', () => scroll(-1));
  root.querySelector('[data-agent-next]').addEventListener('click', () => scroll(1));

  const showSources = expanded => {
    sourceToggle.setAttribute('aria-expanded', String(expanded));
    sourceToggle.textContent = expanded ? 'Mostrar solo seleccionadas' : 'Cambiar fuentes';
    sourceInputs.forEach(input => { input.closest('label').hidden = !expanded && !input.checked; });
  };
  sourceToggle.addEventListener('click', () => showSources(sourceToggle.getAttribute('aria-expanded') !== 'true'));
  const open = (agent, button) => {
    editing = agent;
    trigger = button;
    form.reset();
    fields.forEach(name => { form.elements[name].value = agent?.[name] || ''; });
    form.querySelector('[data-agent-name-field]').hidden = !!agent;
    sourceInputs.forEach(input => { input.checked = (agent?.sources || []).includes(input.value); });
    showSources(!agent);
    errorBox.hidden = true;
    form.querySelector('[data-agent-preview]').hidden = true;
    saveState.textContent = agent?.updated_at ? 'Instrucciones guardadas' : 'Instrucciones iniciales';
    if (!agent) saveState.textContent = 'Sin guardar';
    dialog.querySelector('h2').textContent = agent ? 'Editar instrucciones' : 'Crear agente';
    dialog.querySelector('[data-agent-editor-name]').textContent = agent ? `Agente: ${agent.name}` : config.createLabel;
    const badge = dialog.querySelector('[data-agent-editor-status]');
    badge.dataset.status = agent?.status || 'inactive';
    badge.textContent = agent?.status === 'active' ? 'Activo' : 'Inactivo';
    dialog.showModal();
    form.elements[agent ? 'objective' : 'name'].focus({preventScroll: true});
  };
  root.querySelectorAll('[data-agent-edit]').forEach(button => button.addEventListener('click', () => open(agents.get(button.dataset.agentEdit), button)));
  root.querySelector('[data-agent-create]').addEventListener('click', event => open(null, event.currentTarget));
  form.addEventListener('input', () => { saveState.textContent = 'Cambios sin guardar'; form.querySelector('[data-agent-preview]').hidden = true; });
  form.querySelectorAll('[data-agent-close]').forEach(button => button.addEventListener('click', () => { if (!saving) dialog.close(); }));
  dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
  dialog.addEventListener('close', () => trigger?.focus({preventScroll: true}));
  form.querySelector('[data-agent-preview-button]').addEventListener('click', () => {
    const columns = form.elements.report_columns.value.split(/[·,\n|]/).map(value => value.trim()).filter(Boolean);
    const headings = form.querySelector('[data-agent-preview-columns]');
    const row = form.querySelector('[data-agent-preview-row]');
    headings.replaceChildren();
    row.replaceChildren();
    (columns.length ? columns : ['Pendiente', 'Responsable', 'Estado']).forEach(column => {
      const th = document.createElement('th'); th.textContent = column; headings.append(th);
      const td = document.createElement('td'); td.textContent = '—'; row.append(td);
    });
    const preview = form.querySelector('[data-agent-preview]');
    preview.hidden = false;
    preview.scrollIntoView({block: 'nearest'});
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (saving || !form.reportValidity()) return;
    const payload = Object.fromEntries(fields.map(name => [name, form.elements[name].value.trim()]));
    payload.sources = sourceInputs.filter(input => input.checked).map(input => input.value);
    if (editing) payload.version = editing.version;
    if (!payload.sources.length) {
      errorBox.textContent = 'Selecciona al menos una fuente de información.';
      errorBox.hidden = false;
      showSources(true);
      errorBox.scrollIntoView({block: 'nearest'});
      return;
    }
    saving = true;
    errorBox.hidden = true;
    form.querySelectorAll('button').forEach(button => { button.disabled = true; });
    saveState.textContent = 'Guardando…';
    try {
      const url = editing ? agentUrl(editing.id) : config.storeUrl;
      const response = await fetch(url, {method: editing ? 'PATCH' : 'POST', headers, body: JSON.stringify(payload)});
      const result = await response.json();
      if (!response.ok) throw new Error(result.errors ? Object.values(result.errors).flat().join('\n') : result.message || 'No se pudo guardar. Intenta de nuevo.');
      reloadAfterSuccess = !editing;
      if (editing) {
        agents.set(result.agent.id, result.agent);
        const row = [...root.querySelectorAll('[data-agent-row]')].find(item => item.dataset.agentRow === result.agent.id);
        row.querySelector('[data-agent-name]').textContent = result.agent.name;
        row.querySelector('[data-agent-objective]').textContent = result.agent.objective;
        row.querySelector('[data-agent-updated]').textContent = 'Instrucciones personalizadas';
        row.querySelector('[data-agent-toggle]').setAttribute('aria-label', `Estado de ${result.agent.name}`);
        row.querySelector('[data-agent-edit]').setAttribute('aria-label', `Editar instrucciones de ${result.agent.name}`);
        const tile = [...root.querySelectorAll('[data-agent-filter]')].find(item => item.dataset.agentFilter === result.agent.id);
        tile.querySelector('strong').textContent = result.agent.name;
        const index = [...track.children].indexOf(tile);
        root.querySelectorAll('.workspace-carousel-indicator')[index]?.setAttribute('aria-label', `Mostrar ${result.agent.name}`);
        filter();
      }
      dialog.close();
      success.showModal();
    } catch (error) {
      errorBox.textContent = error instanceof SyntaxError ? 'No se pudo guardar. Verifica tu sesión y vuelve a intentarlo.' : error.message;
      errorBox.hidden = false;
      saveState.textContent = 'Cambios sin guardar';
      errorBox.scrollIntoView({block: 'nearest'});
    } finally {
      saving = false;
      form.querySelectorAll('button').forEach(button => { button.disabled = false; });
    }
  });
  success.querySelector('[data-agent-success-close]').addEventListener('click', () => success.close());
  success.addEventListener('close', () => {
    if (!reloadAfterSuccess) trigger?.focus({preventScroll: true});
    else if (root.closest('#institution-agents, #unit-agents')) root.dispatchEvent(new CustomEvent('agents:refresh', {bubbles: true}));
    else window.location.reload();
  });
  filter();
}
document.addEventListener('agents:loaded', initializeAgentCenter);
initializeAgentCenter();

(() => {
  'use strict';
  const dialog = document.getElementById('unit-agents');
  if (!dialog) return;

  const trigger = document.querySelector('[aria-controls="unit-agents"]');
  const content = dialog.querySelector('[data-agents-content]');
  const status = dialog.querySelector('[data-agents-status]');
  const message = status.querySelector('[role="status"]');
  const retry = status.querySelector('[data-agents-retry]');
  const close = dialog.querySelector('[data-agents-close]');

  async function loadAgents() {
    if (content.hasAttribute('aria-busy')) return;
    content.setAttribute('aria-busy', 'true');
    if (dialog.open) close.focus({preventScroll: true});
    content.replaceChildren();
    status.hidden = false;
    retry.hidden = true;
    message.textContent = 'Cargando agentes…';
    try {
      const response = await fetch(dialog.dataset.url, {
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        cache: 'no-store',
      });
      if (!response.ok || response.redirected) throw new Error();
      const fragment = document.createElement('template');
      fragment.innerHTML = await response.text();
      if (!fragment.content.querySelector('[data-agent-center-config]')) throw new Error();
      content.replaceChildren(fragment.content);
      content.dispatchEvent(new CustomEvent('agents:loaded', {bubbles: true}));
      status.hidden = true;
    } catch {
      message.textContent = 'No se pudieron cargar los agentes de esta unidad.';
      retry.hidden = false;
    } finally {
      content.removeAttribute('aria-busy');
    }
  }

  function openCenter() {
    if (dialog.open) return;
    dialog.showModal();
    if (!content.querySelector('[data-agent-center]')) loadAgents();
  }

  trigger.addEventListener('click', openCenter);
  retry.addEventListener('click', loadAgents);
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('agents:refresh', loadAgents);
  dialog.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  });
  dialog.addEventListener('close', () => {
    trigger.focus({preventScroll: true});
    const url = new URL(window.location.href);
    if (url.searchParams.get('section') === 'agents') {
      url.searchParams.delete('section');
      history.replaceState(history.state, '', url);
    }
  });
  if (dialog.hasAttribute('data-open-on-load')) openCenter();
})();
