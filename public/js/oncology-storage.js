"use strict";
const oncologyContext = JSON.parse(document.getElementById('oncology-context').textContent);
const oncologyStorage = (() => {
  const entries = new Map(Object.entries(oncologyContext.records));
  const saving = new Set();
  return {
    get length() { return entries.size; },
    key(index) { return [...entries.keys()][index] ?? null; },
    getItem(key) { return entries.has(key) ? JSON.stringify(entries.get(key).value) : null; },
    async setItem(key, raw) {
      if (!oncologyContext.canEdit) throw new Error('Tu acceso es de consulta. No puedes guardar cambios.');
      if (saving.has(key)) throw new Error('Espera a que termine el guardado anterior.');
      saving.add(key);
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 20000);
      try {
        const response = await fetch(oncologyContext.saveUrl, {
          method: 'POST', credentials: 'same-origin', signal: controller.signal,
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': oncologyContext.csrf },
          body: JSON.stringify({ key, value: JSON.parse(raw), version: entries.get(key)?.version ?? 0 }),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
          const message = response.status === 419 || response.status === 401 ? 'La sesión venció. Vuelve a ingresar a Klini.'
            : response.status === 403 ? 'Tu acceso cambió. Ya no puedes guardar en este módulo.'
            : Object.values(result.errors || {}).flat()[0] || result.message || 'No se pudo guardar. Intenta de nuevo.';
          throw new Error(message);
        }
        entries.set(key, { value: result.value, version: result.version });
      } catch (error) {
        if (error.name === 'AbortError' || error instanceof TypeError) throw new Error('No se confirmó el guardado. Recarga la página para consultar los datos del servidor.');
        throw error;
      } finally {
        clearTimeout(timeout);
        saving.delete(key);
      }
    },
  };
})();

function applyOncologyPermissions() {
  if (oncologyContext.canEdit) return;
  document.querySelectorAll('[data-new],[data-open-slot],[data-advance],[data-release],[data-binder-new],[data-binder-active],[data-binder-edit],[data-list-new],[data-list-edit],[data-list-assign],#hours-form [type=submit],#block-form [type=submit]').forEach(button => {
    button.disabled = true;
    button.title = 'Acceso de consulta';
  });
}
