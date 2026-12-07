(() => {
  const open = id => { const dialog = document.getElementById(id); if (dialog && !dialog.open) dialog.showModal(); };
  document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-office-open]');
    if (trigger) open(trigger.dataset.officeOpen);
    if (event.target.closest('[data-office-close]')) event.target.closest('dialog')?.close();
    if (event.target.closest('[data-office-dismiss]')) event.target.closest('.office-notice')?.remove();
    const arrow = event.target.closest('[data-office-carousel]');
    if (arrow) document.querySelector('.office-carousel-track')?.scrollBy({left: Number(arrow.dataset.officeCarousel)*280,behavior:'smooth'});
    const add = event.target.closest('[data-office-add-rx]');
    if (add) {
      const list = add.parentElement.querySelector('[data-office-rx-items]');
      const row = list.firstElementChild.cloneNode(true);
      row.querySelectorAll('input').forEach(input => input.value = input.name.includes('[quantity]') ? '1' : '');
      list.appendChild(row); renumber(list);
    }
    const remove = event.target.closest('[data-office-remove-rx]');
    if (remove) { const row = remove.closest('[data-office-rx-item]'); const list = row.parentElement; if(list.children.length>1){row.remove();renumber(list);} }
  });
  function renumber(list) { [...list.children].forEach((row,index) => row.querySelectorAll('[name]').forEach(input => input.name=input.name.replace(/\[items\]\[\d+\]/,`[items][${index}]`))); }
  document.querySelectorAll('[data-office-search]').forEach(input => input.addEventListener('input', () => {
    const query = input.value.toLocaleLowerCase();
    input.closest('.office-card').querySelectorAll('tbody tr').forEach(row => {row.hidden=!row.textContent.toLocaleLowerCase().includes(query);});
  }));
  const profiles = JSON.parse(document.getElementById('office-profile-templates')?.textContent || '{}');
  document.querySelectorAll('[data-office-profile]').forEach(select => select.addEventListener('change', () => {
    const form = select.closest('form');
    form.querySelectorAll('[name="permissions[]"]').forEach(input => input.checked=(profiles[select.value]?.permissions||[]).includes(input.value));
    form.querySelector('[name="confirmed"]').checked=false;
  }));
  document.querySelectorAll('[data-office-draft]').forEach(form => {
    const service=form.querySelector('[data-office-service]'); const format=form.querySelector('[data-office-format]');
    const saved=JSON.parse(form.querySelector('[data-office-saved-content]')?.textContent||'{}');
    form.querySelectorAll('[data-office-specialized] [name]').forEach(input => {
      if(['patient_id','service','diagnosis'].includes(input.name)){input.closest('label')?.remove();return;}
      const path=input.name.replace(/\]/g,'').split('[');let value=saved;for(const key of path)value=value?.[key];
      if(value!=null && typeof value!=='object') {if(input.type==='checkbox')input.checked=Boolean(value);else input.value=value;}
    });
    const refresh = () => {
      if(!format)return;
      [...format.options].forEach(option=>{option.hidden=Boolean(option.dataset.service && option.dataset.service!==service.value);option.disabled=option.hidden;});
      if(format.selectedOptions[0]?.disabled)format.value='';
      const type=format.selectedOptions[0]?.dataset.type;
      form.querySelectorAll('[data-office-specialized]').forEach(panel=>{panel.hidden=panel.dataset.officeSpecialized!==type;panel.disabled=panel.hidden;});
      form.querySelectorAll('[data-provider-type]').forEach(option=>{option.hidden=option.dataset.providerType!==type;option.disabled=option.hidden;});
      const providers=form.querySelector('[name="content[provider_id]"]');if(providers?.selectedOptions[0]?.disabled)providers.value='';
    };
    service?.addEventListener('change',refresh);format?.addEventListener('change',refresh);refresh();
    // Existing specialized widgets retain their names and behavior; nest their payload at submission.
    form.addEventListener('formdata',event=>{
      const data=event.formData;
      for(const [key,value] of [...data.entries()]) {
        if(/^(npt|oncology|integration_items)\[|^integration_catalog_version$/.test(key)) {
          data.delete(key); const bracket=key.indexOf('['); const nested=bracket<0?`content[${key}]`:`content[${key.slice(0,bracket)}]${key.slice(bracket)}`;
          data.append(nested,value);
        }
      }
    });
  });
})();
