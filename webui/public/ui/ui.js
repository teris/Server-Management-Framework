(() => {
    'use strict';
    const translations = JSON.parse(document.body.dataset.translations || '{}');
    const preferences = JSON.parse(document.body.dataset.preferences || '{}');
    const t = (key, values = {}) => Object.entries(values).reduce((text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), translations[key] || key);
    async function api(route, fields, parameters = {}) {
        const url = new URL('/', location.origin); url.searchParams.set('route', route);
        Object.entries(parameters).forEach(([key, value]) => url.searchParams.set(key, value));
        const response = await fetch(url, fields ? { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: document.body.dataset.csrf, ...fields }) } : {});
        if (response.status === 401) { location.assign('/'); throw new Error(t('login_required')); }
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.error || t('request_failed'));
        return result.data;
    }
    let toastTimer;
    function toast(message) { const element = document.querySelector('#ui-toast'); element.textContent = message; element.hidden = false; clearTimeout(toastTimer); toastTimer = setTimeout(() => { element.hidden = true; }, 5000); }
    async function savePreferences(values) { const result = await api('ui-state', { action: 'preferences', preferences: JSON.stringify(values) }); Object.assign(preferences, result.preferences); return result; }
    function times(root = document) {
        root.querySelectorAll('time[data-timestamp]').forEach(element => {
            const raw = String(element.dataset.timestamp || '').trim();
            if (!raw) return;
            let date;
            if (/^\d{9,13}$/.test(raw)) {
                const n = Number(raw);
                date = new Date(raw.length <= 10 ? n * 1000 : n);
            } else if (/[Tt]|Z$|[+-]\d{2}:?\d{2}$/.test(raw)) {
                date = new Date(raw);
            } else {
                date = new Date(raw.replace(' ', 'T') + 'Z');
            }
            if (!Number.isNaN(date.getTime())) {
                element.textContent = new Intl.DateTimeFormat(document.documentElement.lang, {
                    dateStyle: 'short', timeStyle: 'short',
                    timeZone: document.documentElement.dataset.timezone || 'Europe/Berlin',
                }).format(date);
            }
        });
    }
    function highlight(root = document) {
        root.querySelectorAll('code[data-highlight]').forEach(code => {
            if (code.dataset.highlighted) return;
            const source = code.textContent; code.textContent = '';
            const pattern = /("(?:\\.|[^"\\])*"\s*:?)|(-?\b\d+(?:\.\d+)?\b)|(\btrue\b|\bfalse\b|\bnull\b)/g;
            let start = 0;
            for (const match of source.matchAll(pattern)) { code.append(document.createTextNode(source.slice(start, match.index))); const span = document.createElement('span'); span.className = match[1] ? (match[1].trim().endsWith(':') ? 'syntax-key' : 'syntax-string') : match[2] ? 'syntax-number' : 'syntax-literal'; span.textContent = match[0]; code.append(span); start = match.index + match[0].length; }
            code.append(document.createTextNode(source.slice(start))); code.dataset.highlighted = '1';
        });
    }
    async function copy(text) { if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(text); else { const area = document.createElement('textarea'); area.value = text; document.body.append(area); area.select(); document.execCommand('copy'); area.remove(); } toast(t('copied')); }
    const UI_STATE_KINDS = ['loading', 'stale', 'offline', 'permission', 'timeout'];
    function uiState(target, kind, message) {
        const el = typeof target === 'string' ? document.querySelector(target) : target;
        if (!el) return null;
        const next = UI_STATE_KINDS.includes(kind) ? kind : 'offline';
        el.hidden = false;
        el.className = 'ui-state ui-state-' + next;
        el.dataset.uiState = next;
        el.setAttribute('role', next === 'loading' ? 'status' : 'alert');
        const titleKey = 'ui_state_' + next;
        const title = t(titleKey);
        const detail = message || t(titleKey + '_help');
        el.innerHTML = '<span class="ui-state-icon" aria-hidden="true"></span><span class="ui-state-body"><span class="ui-state-title"></span><span class="ui-state-message"></span></span>';
        el.querySelector('.ui-state-title').textContent = title;
        el.querySelector('.ui-state-message').textContent = detail;
        return el;
    }
    function clearUiState(target) {
        const el = typeof target === 'string' ? document.querySelector(target) : target;
        if (!el) return;
        el.hidden = true;
        el.removeAttribute('data-ui-state');
        el.textContent = '';
    }
    window.Smf = Object.freeze({ api, t, toast, preferences, savePreferences, times, highlight, copy, uiState, clearUiState });
    times(); highlight();
})();
