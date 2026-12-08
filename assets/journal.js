(() => {
    'use strict';

    const modal = document.getElementById('systemd-journal-modal');
    const title = document.getElementById('systemd-journal-title');
    const controls = document.getElementById('systemd-journal-controls');
    const lines = document.getElementById('systemd-journal-lines');
    const live = document.getElementById('systemd-journal-live');
    const output = document.getElementById('systemd-journal-output');
    const status = document.getElementById('systemd-journal-status');
    let unit;
    let request;
    let timer;

    function cancelRefresh() {
        window.clearTimeout(timer);
        request?.abort();
    }

    async function refresh() {
        cancelRefresh();
        if (!unit || !lines.checkValidity()) return;

        const pending = new AbortController();
        request = pending;
        const url = new URL(modal.dataset.journalRoute, window.location.href);
        url.search = new URLSearchParams({ journal: unit, lines: lines.value });
        status.textContent = 'Loading logs…';

        try {
            const response = await fetch(url, { signal: pending.signal, cache: 'no-store' });
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const payload = page.getElementById('systemd-services-journal');
            if (!response.ok || !payload) throw new Error('Could not load logs. Your session may have expired.');

            const result = JSON.parse(payload.content.textContent);
            if (result.error) throw new Error(result.error);
            if (pending.signal.aborted) return;

            const text = result.logs || 'No journal entries found for this service.';
            if (output.textContent !== text) {
                const atEnd = output.scrollHeight - output.scrollTop - output.clientHeight < 16;
                output.textContent = text;
                if (atEnd) output.scrollTop = output.scrollHeight;
            }
            status.textContent = live.checked ? 'Live refresh every 3 seconds' : 'Logs loaded';
        } catch (error) {
            if (!pending.signal.aborted) status.textContent = error.message || 'Could not load logs.';
        } finally {
            if (!pending.signal.aborted && unit && live.checked) {
                timer = window.setTimeout(refresh, 3000);
            }
        }
    }

    modal.addEventListener('show.bs.modal', event => {
        unit = event.relatedTarget?.dataset.journalUnit;
        title.textContent = unit ? `Logs · ${unit}` : 'Service logs';
        output.textContent = '';
        live.checked = false;
        refresh();
    });
    modal.addEventListener('hide.bs.modal', () => {
        unit = undefined;
        cancelRefresh();
    });
    controls.addEventListener('submit', event => {
        event.preventDefault();
        refresh();
    });
    live.addEventListener('change', () => {
        if (live.checked) {
            refresh();
        } else {
            cancelRefresh();
            status.textContent = 'Live refresh paused';
        }
    });
})();
