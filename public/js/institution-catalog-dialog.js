(() => {
  'use strict';

  const dialog = document.querySelector('.institution-catalog-dialog');
  if (!dialog) return;

  const form = dialog.querySelector('form');
  const title = dialog.querySelector('[data-create-title]');
  const body = dialog.querySelector('.institution-dialog-body');
  const createButton = document.querySelector(`.institution-heading [aria-controls="${dialog.id}"]`);
  const field = name => form.elements.namedItem(name);
  const address = form.querySelector('[data-unit-address]');
  const password = field('unit_password');
  const passwordToggle = form.querySelector('[data-unit-password-toggle]');
  let trigger = createButton;

  function updateCount() {
    if (address) form.querySelector('[data-unit-address-count]').textContent = address.value.length;
  }

  function showPassword(visible) {
    password.type = visible ? 'text' : 'password';
    const label = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
    passwordToggle.setAttribute('aria-pressed', String(visible));
    passwordToggle.setAttribute('aria-label', label);
    passwordToggle.title = label;
  }

  function open(button) {
    trigger = button;
    updateCount();
    dialog.showModal();
    body.scrollTop = 0;
    const first = body.querySelector('[role="alert"], input:not([type="hidden"])');
    first?.focus({ preventScroll: true });
  }

  function reset() {
    form.reset();
    body.querySelector('[role="alert"]')?.remove();
    // Los valores iniciales de Laravel pueden corresponder a un intento fallido.
    if (dialog.hasAttribute('data-retry')) {
      body.querySelectorAll('input:not([type="hidden"],[type="checkbox"]), textarea').forEach(input => {
        input.value = { beds: '0', reception_hours: '24/7' }[input.name] ?? '';
      });
      body.querySelectorAll('select').forEach(select => select.selectedIndex = 0);
    }
    if (password) {
      showPassword(false);
      resetUnitOptions();
    }
    if (form.hasAttribute('data-medication-form')) {
      title.textContent = title.dataset.createTitle;
      form.action = form.dataset.storeAction;
      field('_method').disabled = true;
      field('form_mode').value = 'create';
      field('medication_id').value = '';
    }
  }

  address?.addEventListener('input', updateCount);
  passwordToggle?.addEventListener('click', () => {
    showPassword(password.type === 'password');
    password.focus({ preventScroll: true });
  });

  const copyTax = field('use_institution_tax_data');
  const taxFields = [...form.querySelectorAll('[data-institution-value]')];
  function updateTaxFields() {
    taxFields.forEach(input => {
      if (copyTax.checked) {
        input.dataset.manual = input.value;
        input.value = input.dataset.institutionValue;
      } else {
        input.value = input.dataset.manual ?? '';
      }
      input.readOnly = copyTax.checked;
    });
  }
  copyTax?.addEventListener('change', updateTaxFields);
  if (copyTax?.checked) updateTaxFields();

  form.querySelector('[data-propose-access]')?.addEventListener('click', () => {
    const base = field('code').value || field('clues').value || field('name').value;
    const slug = base.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
      .replace(/[^a-z0-9]+/g, '.').replace(/^\.|\.$/g, '').slice(0, 60);
    const random = crypto.getRandomValues(new Uint8Array(18));
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%+-_';
    field('unit_username').value = 'unidad.' + (slug || random[0].toString(16) + random[1].toString(16));
    password.value = [...random.slice(2)].map(n => alphabet[n % alphabet.length]).join('');
    showPassword(false);
  });

  const picker = document.getElementById('institution-unit-services-dialog');
  const choices = picker ? [...picker.querySelectorAll('input[name="service_ids[]"]')] : [];
  function summarizeServices() {
    const selected = choices.filter(input => input.checked);
    form.querySelector('[data-services-count]').textContent = selected.length === 1
      ? '1 servicio seleccionado' : selected.length + ' servicios seleccionados';
    form.querySelector('[data-services-summary]').replaceChildren(...selected.map(input => {
      const chip = document.createElement('span');
      chip.textContent = input.labels[0].textContent.trim();
      return chip;
    }));
  }

  function resetUnitOptions() {
    copyTax.checked = false;
    taxFields.forEach(input => { input.readOnly = false; });
    form.querySelectorAll('[name="operating_days[]"]').forEach(input => { input.checked = true; });
    choices.forEach(input => { input.checked = false; });
    if (picker) summarizeServices();
  }

  if (picker) {
    const all = picker.querySelector('[data-select-services]');
    let previous;
    function updateCount() {
      const count = choices.filter(input => input.checked).length;
      picker.querySelector('[data-picker-count]').textContent = count + ' de ' + choices.length + ' seleccionados';
      all.textContent = count && count === choices.length ? 'Deseleccionar todo' : 'Seleccionar todo';
    }
    form.querySelector('[data-choose-services]').addEventListener('click', () => {
      previous = choices.map(input => input.checked);
      picker.returnValue = '';
      updateCount();
      picker.showModal();
    });
    picker.addEventListener('change', updateCount);
    all.addEventListener('click', () => {
      const check = choices.some(input => !input.checked);
      choices.forEach(input => { input.checked = check; });
      updateCount();
    });
    picker.querySelector('[data-close-picker]').addEventListener('click', () => picker.close());
    picker.addEventListener('close', () => {
      if (picker.returnValue !== 'apply') choices.forEach((input, i) => { input.checked = previous[i]; });
      summarizeServices();
    });
    summarizeServices();
  }
  createButton.addEventListener('click', () => open(createButton));
  document.querySelectorAll('[data-edit-medication]').forEach(button => {
    button.addEventListener('click', () => {
      const data = button.dataset;
      title.textContent = 'Editar medicamento';
      form.action = data.updateUrl;
      field('_method').disabled = false;
      field('form_mode').value = 'edit';
      field('medication_id').value = data.editMedication;
      field('cnis').value = data.cnis;
      field('therapeutic_group').value = data.group;
      field('name').value = data.name;
      field('description').value = data.description;
      field('mobile_units').value = data.mobileUnits;
      field('basic_units').value = data.basicUnits;
      field('cessa').value = data.cessa;
      field('status').value = data.status;
      open(button);
    });
  });
  dialog.querySelectorAll('[data-catalog-close]').forEach(button => {
    button.addEventListener('click', () => dialog.close());
  });
  dialog.addEventListener('close', () => {
    reset();
    trigger.focus({ preventScroll: true });
  });

  if (dialog.matches('[data-retry], [data-open-on-load]')) {
    open(createButton);
  }
})();
