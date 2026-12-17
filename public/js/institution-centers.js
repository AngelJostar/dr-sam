(() => {
  'use strict';
  const agents = document.getElementById('institution-agents');
  const content = agents.querySelector('[data-center-content]');
  const status = agents.querySelector('[data-center-status]');

  async function loadAgents() {
    if (content.hasAttribute('aria-busy')) return;
    content.setAttribute('aria-busy', 'true');
    content.replaceChildren();
    status.hidden = false;
    status.textContent = 'Cargando agentes…';
    try {
      const response = await fetch(agents.dataset.url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
      if (!response.ok || response.redirected) throw new Error();
      const template = document.createElement('template');
      template.innerHTML = await response.text();
      if (!template.content.querySelector('[data-agent-center-config]')) throw new Error();
      content.replaceChildren(template.content);
      document.dispatchEvent(new CustomEvent('agents:loaded'));
      status.hidden = true;
    } catch {
      status.textContent = 'No se pudo cargar el centro de agentes. Cierra la ventana e inténtalo de nuevo.';
    } finally {
      content.removeAttribute('aria-busy');
    }
  }

  document.querySelectorAll('[data-center-open]').forEach(trigger => {
    const dialog = document.getElementById(trigger.getAttribute('aria-controls'));
    trigger.addEventListener('click', event => {
      event.preventDefault();
      dialog.showModal();
      if (dialog === agents && !content.querySelector('[data-agent-center]')) loadAgents();
    });
    dialog.querySelector('[data-center-close]').addEventListener('click', () => dialog.close());
  });
  agents.addEventListener('agents:refresh', loadAgents);
  if (agents.hasAttribute('data-open-on-load')) agents.showModal();
})();
