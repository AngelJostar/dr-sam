(() => {
    const form = document.querySelector('[data-stock-filters]');
    if (!form) return;
    form.querySelector('[data-stock-provider]').addEventListener('change', () => {
        form.querySelector('[data-stock-branch]').value = '';
        form.requestSubmit();
    });
    form.querySelector('[data-stock-branch]').addEventListener('change', () => form.requestSubmit());
})();
