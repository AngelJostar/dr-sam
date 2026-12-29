(() => {
  'use strict';

  const normalize = text => text.toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  function setupUnits(dialog) {
    const search = dialog.querySelector('[data-unit-search]');
    if (!search) return () => {};

    const list = dialog.querySelector('[data-unit-list]');
    const units = [...list.querySelectorAll('input[name="unit_ids[]"]')];
    const selectAll = dialog.querySelector('[data-visible-units]');
    const counter = dialog.querySelector('[data-unit-count]');
    const empty = list.querySelector('[data-no-matches]');
    const terms = dialog.querySelector('[data-apply-terms]');
    const fields = dialog.querySelector('[data-unit-terms]');

    function refresh() {
      const term = normalize(search.value.trim());
      let visible = 0;
      let marked = 0;
      for (const unit of units) {
        const row = unit.closest('label');
        row.hidden = !normalize(row.textContent).includes(term);
        if (!row.hidden) {
          visible++;
          if (unit.checked) marked++;
        }
      }
      counter.textContent = units.filter(unit => unit.checked).length;
      selectAll.disabled = !visible;
      selectAll.checked = visible > 0 && visible === marked;
      selectAll.indeterminate = marked > 0 && marked < visible;
      empty.hidden = visible > 0;
      if (terms) fields.hidden = fields.disabled = !terms.checked;
    }

    selectAll.addEventListener('change', () => {
      units.forEach(unit => {
        if (!unit.closest('label').hidden) unit.checked = selectAll.checked;
      });
      refresh();
    });
    search.addEventListener('input', refresh);
    list.addEventListener('change', refresh);
    terms?.addEventListener('change', refresh);
    return refresh;
  }

  document.querySelectorAll('.institution-service-actions [aria-controls]').forEach(button => {
    const dialog = document.getElementById(button.getAttribute('aria-controls'));
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const refresh = setupUnits(dialog);
    function open() {
      refresh();
      dialog.showModal();
      dialog.querySelector('.institution-dialog-body').scrollTop = 0;
    }
    button.addEventListener('click', open);
    dialog.querySelectorAll('[data-service-close]').forEach(close => close.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
      form.reset();
      button.focus({preventScroll: true});
    });
    if (dialog.hasAttribute('data-retry')) open();
  });
})();
