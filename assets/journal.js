(() => {
    'use strict';

    const modal = document.getElementById('systemd-journal-modal');
    const title = document.getElementById('systemd-journal-title');
    const controls = document.getElementById('systemd-journal-controls');
    const lines = document.getElementById('systemd-journal-lines');
    const filter = document.getElementById('systemd-journal-filter');
    const live = document.getElementById('systemd-journal-live');
    const output = document.getElementById('systemd-journal-output');
    const status = document.getElementById('systemd-journal-status');
    const levels = [
        ['Emergency', 'danger'], ['Alert', 'danger'], ['Critical', 'danger'], ['Error', 'danger'],
        ['Warning', 'warning text-dark'], ['Notice', 'info text-dark'], ['Info', 'secondary'], ['Debug', 'secondary'],
    ];
    const formatTime = new Intl.DateTimeFormat('en-GB', { dateStyle: 'short', timeStyle: 'medium' });
    let unit;
    let request;
    let timer;
    let entries = [];
    let lastRender;
    let snapshot;

    function renderEntries() {
        const query = filter.value.trim().toLowerCase();
        const key = `${query}\n${snapshot}`;
        const matching = entries.filter(entry => {
            const level = levels[entry.priority]?.[0] ?? '';
            return entry.message.toLowerCase().includes(query) || level.toLowerCase().includes(query);
        });
        if (key !== lastRender) {
            const atEnd = output.scrollHeight - output.scrollTop - output.clientHeight < 16;
            const rows = document.createDocumentFragment();
            for (const entry of matching) {
                const row = document.createElement('li');
                row.className = 'systemd-log-row systemd-log-entry border-bottom px-3 py-2';
                const time = document.createElement('time');
                time.className = 'small text-muted text-nowrap';
                time.textContent = entry.timestamp === null ? '—' : formatTime.format(entry.timestamp);
                if (entry.timestamp !== null) time.dateTime = new Date(entry.timestamp).toISOString();

                const level = document.createElement('span');
                const [label, color] = levels[entry.priority] ?? ['—', 'secondary'];
                level.className = `badge bg-${color}`;
                level.style.justifySelf = 'start';
                level.textContent = label;

                const message = document.createElement('span');
                message.className = 'systemd-log-message font-monospace small';
                message.textContent = entry.message;
                row.append(time, level, message);
                rows.append(row);
            }
            if (!matching.length) {
                const empty = document.createElement('li');
                empty.className = 'px-3 py-3 text-muted';
                empty.textContent = entries.length ? 'No entries match this filter.' : 'No journal entries found for this service.';
                rows.append(empty);
            }
            output.replaceChildren(rows);
            if (atEnd && !query) output.scrollTop = output.scrollHeight;
            lastRender = key;
        }
        const count = query ? `${matching.length} of ${entries.length}` : String(entries.length);
        const description = `${count} ${entries.length === 1 ? 'entry' : 'entries'}${live.checked ? ' · Live' : ''}`;
        if (status.textContent !== description) status.textContent = description;
    }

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
        url.search = new URLSearchParams({ tab: modal.dataset.journalTab, journal: unit, lines: lines.value });
        if (snapshot === undefined) status.textContent = 'Loading logs…';

        try {
            const response = await fetch(url, { signal: pending.signal, cache: 'no-store' });
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const payload = page.getElementById('systemd-services-journal');
            if (!response.ok || !payload) throw new Error('Could not load logs. Your session may have expired.');

            const result = JSON.parse(payload.content.textContent);
            if (result.error) throw new Error(result.error);
            if (!Array.isArray(result.entries)) throw new Error('Could not read log entries. Refresh the page and try again.');
            if (pending.signal.aborted) return;

            entries = result.entries;
            snapshot = JSON.stringify(entries);
            renderEntries();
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
        output.replaceChildren();
        filter.value = '';
        entries = [];
        snapshot = undefined;
        lastRender = undefined;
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
    filter.addEventListener('input', () => {
        if (snapshot !== undefined) renderEntries();
    });
    live.addEventListener('change', () => {
        if (live.checked) {
            refresh();
        } else {
            cancelRefresh();
            if (snapshot !== undefined) renderEntries();
        }
    });
})();
