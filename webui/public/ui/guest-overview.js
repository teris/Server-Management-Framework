(() => {
    'use strict';
    const root = document.querySelector('[data-guest-overview]');
    if (!root || !window.Smf) return;
    const messages = JSON.parse(root.dataset.guestTranslations || '{}');
    const t = (key, values = {}) => Object.entries(values).reduce((text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), messages[key] || key);
    const interval = Math.max(5, Math.min(300, Number(root.dataset.pollInterval) || 5));
    const auto = root.querySelector('[data-guest-auto]');
    const refresh = root.querySelector('[data-guest-refresh]');
    const indicator = root.querySelector('[data-guest-refresh-status]');
    const last = root.querySelector('[data-guest-last]');
    const error = root.querySelector('[data-guest-error]');
    let enabled = root.dataset.autoRefresh === '1';
    let timer = null, inFlight = null, disposed = false, failures = 0;
    const delay = () => Math.min(300, interval * 2 ** Math.min(failures, 5));

    function showTime(timestamp) {
        const date = new Date(timestamp || '');
        if (Number.isNaN(date.getTime())) { last.textContent = t('pve_guest_never'); return; }
        last.dateTime = date.toISOString();
        try {
            last.textContent = new Intl.DateTimeFormat(document.documentElement.lang, { dateStyle: 'short', timeStyle: 'medium', timeZone: document.documentElement.dataset.timezone || 'Europe/Berlin' }).format(date);
        } catch { last.textContent = date.toLocaleString(); }
    }
    function status() {
        const state = document.hidden ? 'hidden' : !enabled ? 'off' : inFlight ? 'loading' : failures ? 'error' : 'active';
        const key = { hidden: 'pve_guest_paused', off: 'pve_guest_off', loading: 'pve_guest_loading', error: 'pve_guest_retry', active: 'pve_guest_polling' }[state];
        indicator.dataset.refreshState = state;
        indicator.textContent = t(key, { seconds: failures ? delay() : interval });
        auto.disabled = disposed;
        auto.setAttribute('aria-pressed', String(enabled));
        auto.setAttribute('aria-label', t(enabled ? 'pve_guest_disable' : 'pve_guest_enable'));
        auto.textContent = t(enabled ? 'pve_guest_auto_on' : 'pve_guest_auto_off');
        refresh.disabled = disposed || document.hidden || Boolean(inFlight);
        root.setAttribute('aria-busy', String(Boolean(inFlight)));
    }
    function cancel() {
        clearTimeout(timer); timer = null;
        const pending = inFlight; inFlight = null;
        pending?.controller.abort();
    }
    function schedule() {
        clearTimeout(timer); timer = null;
        if (!disposed && enabled && !document.hidden && !inFlight) timer = setTimeout(update, delay() * 1000);
    }
    async function update() {
        if (disposed || document.hidden || inFlight) return;
        clearTimeout(timer); timer = null;
        const pending = { controller: new AbortController(), timedOut: false };
        inFlight = pending; status();
        const timeout = setTimeout(() => { pending.timedOut = true; pending.controller.abort(); }, 15000);
        try {
            const response = await fetch(root.dataset.endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: pending.controller.signal });
            if ([401, 403, 404].includes(response.status)) enabled = false;
            if (response.status === 401) throw new Error(t('pve_guest_session_expired'));
            const result = await response.json();
            if (!response.ok || !result.success || !result.data?.fields || typeof result.data.fetched_at !== 'string' || Number.isNaN(new Date(result.data.fetched_at).getTime())) throw new Error(result.error || t('pve_guest_refresh_failed'));
            if (inFlight !== pending || document.hidden || disposed) return;
            root.querySelectorAll('[data-guest-metric]').forEach(element => {
                const field = result.data.fields[element.dataset.guestMetric];
                element.textContent = typeof field?.text === 'string' ? field.text : t('detail_unknown');
            });
            const cpu = result.data.fields.cpu?.value;
            const mem = result.data.fields.mem?.value;
            const maxmem = result.data.fields.maxmem?.value;
            const bars = {
                cpu: typeof cpu === 'number' ? Math.max(0, Math.min(1, cpu)) : null,
                mem: typeof mem === 'number' && typeof maxmem === 'number' && maxmem > 0 ? Math.max(0, Math.min(1, mem / maxmem)) : null,
            };
            Object.entries(bars).forEach(([name, ratio]) => {
                const bar = root.querySelector(`[data-guest-progress="${name}"]`);
                if (!bar) return;
                if (ratio === null) { bar.value = 0; bar.setAttribute('data-empty', '1'); return; }
                bar.value = ratio; bar.removeAttribute('data-empty');
            });
            showTime(result.data.fetched_at);
            document.querySelectorAll('[data-guest-source-warning="status"]').forEach(element => { element.hidden = true; });
            failures = 0; error.hidden = true; root.dataset.stale = 'false';
        } catch (failure) {
            if (inFlight !== pending || document.hidden || disposed || pending.controller.signal.aborted && !pending.timedOut) return;
            const message = failure.name === 'AbortError' || failure instanceof TypeError || failure instanceof SyntaxError ? t('pve_guest_refresh_failed') : failure.message;
            if (!failures) window.Smf.toast(message);
            failures++; root.dataset.stale = 'true'; error.textContent = message; error.hidden = false;
        } finally {
            clearTimeout(timeout);
            if (inFlight === pending) { inFlight = null; status(); schedule(); }
        }
    }
    auto.addEventListener('click', () => {
        enabled = !enabled; cancel(); status();
        if (enabled && !document.hidden) update();
    });
    refresh.addEventListener('click', update);
    document.addEventListener('visibilitychange', () => {
        cancel(); status();
        if (!document.hidden && enabled && !disposed) update();
    });
    window.addEventListener('pagehide', () => { disposed = true; cancel(); status(); });
    window.addEventListener('pageshow', event => { if (event.persisted) { disposed = false; status(); if (enabled && !document.hidden) update(); } });
    showTime(last.getAttribute('datetime')); status(); schedule();
})();// Guest controls affect this page; global dashboard layout/preferences are unchanged.
