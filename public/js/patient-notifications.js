(() => {
  const dialog = document.getElementById('patient-notifications');
  const trigger = document.querySelector('[data-patient-notifications-open]');
  if (!dialog || !trigger) return;

  const profile = document.querySelector('[data-patient-profile-panel]');
  const status = dialog.querySelector('[role="status"]');
  const retry = dialog.querySelector('[data-retry]');
  const list = dialog.querySelector('ul');
  const template = dialog.querySelector('template');
  const dateFormat = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
  let request;
  let timer;

  function render(notices) {
    const rows = new Map([...list.children].map(row => [row.dataset.id, row]));
    notices.forEach(({ id, type, title, message, occurred_at }, index) => {
      const row = rows.get(id) || template.content.firstElementChild.cloneNode(true);
      rows.delete(id);
      row.dataset.id = id;
      row.querySelector('use').setAttribute('href', '#notice-' + type);
      row.querySelector('strong').textContent = title;
      row.querySelector('p').textContent = message;
      const time = row.querySelector('time');
      time.dateTime = occurred_at;
      time.textContent = dateFormat.format(new Date(occurred_at));
      if (list.children[index] !== row) list.insertBefore(row, list.children[index] || null);
    });
    rows.forEach(row => row.remove());
    status.textContent = notices.length ? '' : 'Aún no tienes notificaciones.';
  }

  async function refresh() {
    if (!dialog.open || document.hidden || request) return;
    if (profile?.dataset.activeAccountId) {
      list.replaceChildren();
      status.textContent = 'Cambia al perfil titular para consultar sus notificaciones.';
      return;
    }
    if (!list.children.length) status.textContent = 'Cargando notificaciones…';
    retry.hidden = true;
    const controller = new AbortController();
    request = controller;
    try {
      const response = await fetch(dialog.dataset.url, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
        signal: controller.signal,
      });
      if (!response.ok) throw new Error();
      const result = await response.json();
      if (!controller.signal.aborted) render(result.data.notifications);
    } catch {
      if (controller.signal.aborted) return;
      list.replaceChildren();
      status.textContent = 'No se pudieron cargar las notificaciones.';
      retry.hidden = false;
    } finally {
      if (request === controller) request = null;
    }
  }

  trigger.addEventListener('click', () => {
    dialog.showModal();
    dialog.querySelector('.notice-content').scrollTop = 0;
    refresh();
    timer = setInterval(refresh, 60000);
  });
  retry.addEventListener('click', refresh);
  dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const box = dialog.getBoundingClientRect();
    if (event.clientY < box.top || event.clientX < box.left || event.clientX > box.right) dialog.close();
  });
  dialog.addEventListener('close', () => {
    clearInterval(timer);
    request?.abort();
    request = null;
    list.replaceChildren();
    status.textContent = '';
    retry.hidden = true;
    document.querySelector('[data-support-toggle]')?.focus({ preventScroll: true });
  });
  window.addEventListener('drsam:patient-profile', event => {
    if (event.detail?.action === 'profile:active-changed' && dialog.open) dialog.close();
  });
  document.addEventListener('visibilitychange', refresh);
})();
