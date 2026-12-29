(() => {
    const dialog = document.getElementById('unit-new-room');
    if (!dialog) return;

    const form = dialog.querySelector('form');
    const mode = form.elements.daily_hours;
    const days = [...form.querySelectorAll('[data-day]')];
    const common = form.querySelector('[data-common-hours]');
    const daily = form.querySelector('[data-daily-hours]');
    const rows = [...daily.querySelectorAll('[data-hours]')];
    const warning = form.querySelector('[data-no-day]');
    const save = form.querySelector('[type="submit"]');

    const checkHours = (group) => {
        const [start, end] = group.querySelectorAll('input[type="time"]');
        const invalid = start.value && end.value && start.value >= end.value;
        end.setCustomValidity(invalid ? 'La hora de fin debe ser posterior a la de inicio.' : '');
    };

    const syncHours = () => {
        const activeDays = days.filter(day => day.checked).map(day => day.dataset.day);
        warning.hidden = activeDays.length > 0;
        save.disabled = !activeDays.length;
        common.hidden = mode.checked || !activeDays.length;
        daily.hidden = !mode.checked;
        common.querySelectorAll('input').forEach(input => input.disabled = common.hidden);
        rows.forEach(row => {
            row.hidden = daily.hidden || !activeDays.includes(row.dataset.hours);
            row.querySelectorAll('input').forEach(input => input.disabled = row.hidden);
        });
    };

    [common, ...rows].forEach(group => {
        group.addEventListener('input', () => checkHours(group));
        checkHours(group);
    });
    days.forEach(day => day.addEventListener('change', syncHours));
    mode.addEventListener('change', syncHours);
    common.addEventListener('input', () => {
        rows.forEach(row => {
            row.querySelector('[name$="[start]"]').value = form.elements.opening.value;
            row.querySelector('[name$="[end]"]').value = form.elements.closing.value;
            checkHours(row);
        });
    });

    document.querySelectorAll('[data-room-create]').forEach(trigger => {
        trigger.addEventListener('click', event => {
            if (!dialog.showModal || event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            form.reset();
            form.querySelector('[role="alert"]:not([data-no-day])')?.remove();
            [common, ...rows].forEach(checkHours);
            syncHours();
            dialog.showModal();
            dialog.querySelector('.room-body').scrollTop = 0;
        });
    });
    dialog.querySelectorAll('[data-close-room]').forEach(button => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        const url = new URL(location.href);
        if (url.searchParams.get('create') !== 'consulting') return;
        url.searchParams.delete('create');
        url.searchParams.set('catalog', 'consulting');
        history.replaceState(history.state, '', url);
    });
    syncHours();
    if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
})();
