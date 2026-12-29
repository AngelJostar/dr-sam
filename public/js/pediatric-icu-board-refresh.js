(() => {
    const board = document.querySelector('[data-icu-live-board]');
    if (!board) return;

    const rows = board.querySelector('[data-icu-live-rows]');
    const pager = board.querySelector('[data-icu-live-pager]');
    const total = board.querySelector('[data-icu-live-total]');
    const table = rows.closest('table');
    const interval = 4000;
    let fetching = false;
    let stopped = false;
    let lastRows;
    let lastPager;

    async function refresh() {
        if (stopped || fetching || document.hidden || document.querySelector('dialog[open]')) return;
        fetching = true;
        try {
            const response = await fetch(board.dataset.icuLiveBoard, {
                headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(10000),
            });
            if ([401, 403, 419].includes(response.status)) {
                stopped = true;
                clearInterval(timer);
                return;
            }
            if (!response.ok) return;
            const data = await response.json();
            if (document.hidden || document.querySelector('dialog[open]')) return;

            for (const counter of document.querySelectorAll('[data-icu-live-count]')) {
                const count = data.counts?.[counter.dataset.icuLiveCount];
                if (Number.isInteger(count) && counter.textContent !== String(count)) counter.textContent = String(count);
            }
            // Algunos tableros muestran un texto ("3 cotizaciones") en lugar del número solo.
            const totalText = typeof data.total_label === 'string' ? data.total_label : String(data.total);
            if (Number.isInteger(data.total) && total.textContent !== totalText) total.textContent = totalText;

            // Leave the active row or pagination link in place while the user navigates by keyboard.
            if (typeof data.rows === 'string' && data.rows !== lastRows && !rows.contains(document.activeElement)) {
                rows.innerHTML = lastRows = data.rows;
                table.dispatchEvent(new Event('icu:rows-updated'));
            }
            if (typeof data.pager === 'string' && data.pager !== lastPager && !pager.contains(document.activeElement)) {
                pager.innerHTML = lastPager = data.pager;
            }
        } catch {
            // Keep the last known statuses if the local server is temporarily unreachable.
        } finally {
            fetching = false;
        }
    }

    const timer = setInterval(refresh, interval);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
