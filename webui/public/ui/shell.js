(() => {
    'use strict';
    const { api, t, toast, savePreferences, preferences } = window.Smf;
    const body = document.body, sidebar = document.querySelector('#main-sidebar'), shell = document.querySelector('.app-shell');
    const drawerButton = document.querySelector('[data-sidebar-open]'), collapse = document.querySelector('[data-sidebar-collapse]'), backdrop = document.querySelector('[data-sidebar-close]');
    const mobile = window.matchMedia('(max-width: 700px)');
    const visible = element => element?.isConnected && !element.closest('[inert]') && element.getClientRects().length > 0;
    let drawerOpener;
    function themeLabels() {
        document.querySelectorAll('[data-theme-toggle]').forEach(button => {
            const light = document.documentElement.dataset.theme === 'light';
            button.setAttribute('aria-pressed', String(light));
            button.title = button.ariaLabel = t(light ? 'shell_theme_dark' : 'shell_theme_light');
        });
    }
    document.querySelectorAll('[data-theme-toggle]').forEach(button => button.addEventListener('click', async () => {
        const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme; themeLabels(); document.dispatchEvent(new CustomEvent('smf:theme'));
        try { await savePreferences({ theme }); } catch (error) { toast(error.message); }
    }));
    themeLabels();
    function collapseLabel() {
        if (!collapse) return;
        const collapsed = body.classList.contains('sidebar-is-collapsed');
        collapse.setAttribute('aria-expanded', String(!collapsed));
        collapse.title = collapse.ariaLabel = t(collapsed ? 'expand_sidebar' : 'collapse_sidebar');
    }
    collapse?.addEventListener('click', async () => {
        const collapsed = body.classList.toggle('sidebar-is-collapsed'); collapseLabel();
        try { await savePreferences({ sidebar_collapsed: collapsed }); } catch (error) { toast(error.message); }
    });
    collapseLabel();
    function closeSidebar(restore = true) {
        const wasOpen = body.classList.contains('sidebar-open'); body.classList.remove('sidebar-open');
        if (backdrop) backdrop.hidden = true;
        if (shell) shell.inert = false;
        if (sidebar) sidebar.inert = mobile.matches;
        sidebar?.removeAttribute('role'); sidebar?.removeAttribute('aria-modal'); drawerButton?.setAttribute('aria-expanded', 'false');
        if (restore && wasOpen && visible(drawerOpener)) drawerOpener.focus();
    }
    drawerButton?.addEventListener('click', () => {
        if (!mobile.matches || !sidebar) return;
        drawerOpener = document.activeElement; body.classList.add('sidebar-open');
        if (backdrop) backdrop.hidden = false;
        shell.inert = true; sidebar.inert = false; sidebar.setAttribute('role', 'dialog'); sidebar.setAttribute('aria-modal', 'true');
        drawerButton.setAttribute('aria-expanded', 'true'); sidebar.querySelector('[data-sidebar-dismiss]')?.focus();
    });
    backdrop?.addEventListener('click', () => closeSidebar());
    document.querySelector('[data-sidebar-dismiss]')?.addEventListener('click', () => closeSidebar());
    sidebar?.addEventListener('click', event => { if (event.target.closest('a.nav-favorite, a[data-nav-provider], nav[aria-label] > a')) closeSidebar(false); });
    mobile.addEventListener('change', () => closeSidebar(false));
    if (sidebar) sidebar.inert = mobile.matches;
    document.addEventListener('keydown', event => {
        if (!body.classList.contains('sidebar-open')) return;
        if (event.key === 'Escape') { event.preventDefault(); closeSidebar(); }
        if (event.key === 'Tab') {
            const controls = [...sidebar.querySelectorAll('a,button,input,select,[tabindex="0"]')].filter(visible);
            const first = controls[0], last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });

    function statusTooltip(row) {
        const parts = [t('shell_status_' + row.health)];
        if (row.latency_ms != null) parts.push(t('shell_status_latency', { ms: row.latency_ms }));
        if (row.error) parts.push(t(row.error) !== row.error ? t(row.error) : row.error);
        return parts.join(' · ');
    }
    function applyStatus(rows) {
        rows.forEach(row => {
            document.querySelectorAll('[data-provider-status="' + row.id + '"]').forEach(dot => {
                dot.dataset.health = row.health;
                const label = statusTooltip(row);
                dot.title = label;
                dot.setAttribute('aria-label', label);
            });
        });
    }
    let statusTimer = 0;
    async function refreshStatus() {
        if (document.hidden || !document.querySelector('[data-provider-status]')) return;
        try {
            const rows = await api('provider-status');
            if (Array.isArray(rows)) applyStatus(rows);
        } catch { /* Keep last status; cache-only endpoint. */ }
    }
    function scheduleStatus() {
        clearInterval(statusTimer);
        if (!document.querySelector('[data-provider-status]')) return;
        const seconds = Math.min(30, Math.max(5, Number(preferences.poll_interval) || 30));
        refreshStatus();
        statusTimer = setInterval(refreshStatus, seconds * 1000);
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshStatus(); });
    document.addEventListener('smf:inventory-refreshed', refreshStatus);
    scheduleStatus();

    async function saveNavOrder() {
        const order = [...document.querySelectorAll('[data-nav-row]')].map(row => row.dataset.navRow).filter(Boolean);
        try { await savePreferences({ nav_order: order }); } catch (error) { toast(error.message); }
    }
    async function saveNavCollapsed() {
        const collapsed = [...document.querySelectorAll('[data-nav-provider-group].is-collapsed')]
            .map(group => group.dataset.navProviderGroup)
            .filter(Boolean);
        try { await savePreferences({ nav_collapsed: collapsed }); } catch (error) { toast(error.message); }
    }
    document.querySelectorAll('[data-nav-fold]').forEach(button => button.addEventListener('click', async event => {
        event.preventDefault();
        event.stopPropagation();
        const group = button.closest('[data-nav-provider-group]');
        const list = group?.querySelector('.nav-provider-instances');
        if (!group || !list) return;
        const willExpand = group.classList.contains('is-collapsed');
        group.classList.toggle('is-collapsed', !willExpand);
        list.hidden = !willExpand;
        button.setAttribute('aria-expanded', willExpand ? 'true' : 'false');
        button.textContent = willExpand ? '▾' : '▸';
        const labelKey = willExpand ? 'shell_nav_collapse' : 'shell_nav_expand';
        button.title = t(labelKey);
        button.setAttribute('aria-label', t(labelKey));
        await saveNavCollapsed();
    }));
    document.querySelectorAll('[data-nav-move]').forEach(button => button.addEventListener('click', async event => {
        event.preventDefault();
        event.stopPropagation();
        const row = button.closest('[data-nav-row]');
        const list = row?.parentElement;
        if (!row || !list) return;
        if (button.dataset.navMove === 'up' && row.previousElementSibling?.hasAttribute('data-nav-row')) list.insertBefore(row, row.previousElementSibling);
        if (button.dataset.navMove === 'down' && row.nextElementSibling?.hasAttribute('data-nav-row')) list.insertBefore(row.nextElementSibling, row);
        await saveNavOrder();
    }));
    document.querySelectorAll('[data-nav-group-fold]').forEach(group => {
        const key = group.getAttribute('data-nav-group-fold');
        if (!key) return;
        group.addEventListener('toggle', async () => {
            try { await savePreferences({ [key]: group.open }); } catch (error) { toast(error.message); }
        });
    });
    document.querySelectorAll('[data-favorite-unpin]').forEach(button => button.addEventListener('click', async event => {
        event.preventDefault();
        event.stopPropagation();
        try {
            await api('ui-state', { action: 'favorite_unpin', id: button.dataset.favoriteUnpin });
            button.closest('.nav-favorite')?.remove();
        } catch (error) { toast(error.message); }
    }));

    const help = document.querySelector('#keyboard-help');
    function openHelp() {
        if (!help || help.open || document.querySelector('dialog[open]')) return;
        closeSidebar(false);
        help.showModal();
        help.querySelector('[data-help-close]')?.focus();
        document.querySelectorAll('[data-help-open]').forEach(button => button.setAttribute('aria-expanded', 'true'));
    }
    function closeHelp() {
        if (!help?.open) return;
        help.close();
        document.querySelectorAll('[data-help-open]').forEach(button => button.setAttribute('aria-expanded', 'false'));
    }
    document.querySelectorAll('[data-help-open]').forEach(button => button.addEventListener('click', openHelp));
    help?.querySelector('[data-help-close]')?.addEventListener('click', closeHelp);
    help?.addEventListener('close', () => document.querySelectorAll('[data-help-open]').forEach(button => button.setAttribute('aria-expanded', 'false')));
    document.addEventListener('keydown', event => {
        if (event.key === '?' && !event.ctrlKey && !event.metaKey && !event.altKey) {
            const tag = (event.target?.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || event.target?.isContentEditable) return;
            event.preventDefault(); openHelp();
        }
        if ((event.ctrlKey || event.metaKey) && event.key === '/') { event.preventDefault(); openHelp(); }
    });

    const dialog = document.querySelector('#command-palette'), context = JSON.parse(body.dataset.shell || '{}');
    const prefix = 'smf.recent.', storageKey = prefix + context.scope;
    let history = [];
    try {
        Object.keys(sessionStorage).filter(key => key.startsWith(prefix) && (!dialog || key !== storageKey)).forEach(key => sessionStorage.removeItem(key));
        const stored = JSON.parse(sessionStorage.getItem(storageKey) || '[]');
        if (Array.isArray(stored)) history = stored.filter(url => typeof url === 'string' && url.startsWith('?') && url.length < 900).slice(0, 8);
        if (context.recent && dialog) {
            history = [context.recent, ...history.filter(url => url !== context.recent)].slice(0, 8);
            sessionStorage.setItem(storageKey, JSON.stringify(history));
        }
    } catch { history = []; }
    document.querySelector('form[action="?route=logout"]')?.addEventListener('submit', () => {
        try { sessionStorage.removeItem(storageKey); } catch { /* Storage may be disabled. */ }
    });
    if (!dialog) return;
    const input = dialog.querySelector('input'), results = dialog.querySelector('.command-results'), announcement = dialog.querySelector('[data-command-status]');
    let sequence = 0, timeout, opener, active = -1;
    const options = () => [...results.querySelectorAll('[role="option"]')];
    function select(index) {
        const links = options(); active = links.length ? (index + links.length) % links.length : -1;
        links.forEach((link, i) => link.setAttribute('aria-selected', String(i === active)));
        if (active >= 0) { input.setAttribute('aria-activedescendant', links[active].id); links[active].scrollIntoView({ block: 'nearest' }); }
        else input.removeAttribute('aria-activedescendant');
    }
    function key(url) {
        const parsed = new URL(url, location.origin);
        if (!parsed.searchParams.get('route')) parsed.searchParams.delete('route');
        parsed.searchParams.sort(); return parsed.pathname + parsed.search + parsed.hash;
    }
    function optionLink(item, index) {
        const link = document.createElement('a'); link.href = item.url; link.id = 'command-option-' + index; link.tabIndex = -1;
        link.setAttribute('role', 'option'); link.setAttribute('aria-selected', 'false');
        const label = document.createElement('span'); label.textContent = item.title;
        const detail = document.createElement('small'); detail.textContent = item.group;
        if (item.kind === 'action') {
            // D4: actions only open the existing confirmation page; nothing is executed from the palette.
            link.dataset.kind = 'action'; link.title = t('palette_action_confirm_hint');
            const badge = document.createElement('span'); badge.className = 'command-provider command-action-badge'; badge.textContent = t('palette_action_badge');
            link.append(label, badge, detail);
        } else if (item.provider) {
            const badge = document.createElement('span'); badge.className = 'command-provider'; badge.textContent = item.provider;
            link.append(label, badge, detail);
        } else link.append(label, detail);
        return link;
    }
    function appendGroup(label, rows, seen) {
        const group = document.createElement('div'); group.setAttribute('role', 'group'); group.ariaLabel = label;
        const heading = document.createElement('p'); heading.className = 'command-section'; heading.textContent = label; heading.setAttribute('aria-hidden', 'true'); group.append(heading);
        let added = 0;
        rows.forEach(item => {
            const target = key(item.url); if (seen.has(target)) return; seen.add(target);
            group.append(optionLink(item, sequence * 100 + added)); added += 1;
        });
        if (added) results.append(group);
        return added;
    }
    async function search() {
        const current = ++sequence; results.setAttribute('aria-busy', 'true'); announcement.textContent = t('shell_searching');
        try {
            const recent = history.filter(url => url !== context.recent);
            const items = await api('navigation', undefined, { q: input.value, recent: JSON.stringify(recent) });
            if (current !== sequence || !dialog.open) return;
            results.replaceChildren(); active = -1; input.removeAttribute('aria-activedescendant');
            const seen = new Set();
            let count = 0;
            count += appendGroup(t('favorites'), items.filter(item => item.favorite), seen);
            count += appendGroup(t('shell_recently_visited'), items.filter(item => item.recent && !item.favorite), seen);
            // Actions use their own de-duplication so an action never hides a navigation entry for the same page.
            count += appendGroup(t('palette_actions'), items.filter(item => item.kind === 'action' && !item.favorite), new Set());
            count += appendGroup(t('shell_navigation_results'), items.filter(item => !item.recent && !item.favorite && item.kind !== 'action'), seen);
            if (!count) { const empty = document.createElement('p'); empty.textContent = t('command_no_results'); results.append(empty); }
            announcement.textContent = t('shell_command_count', { count });
        } catch (error) { if (current === sequence && dialog.open) { announcement.textContent = error.message; toast(error.message); } }
        finally { if (current === sequence) results.setAttribute('aria-busy', 'false'); }
    }
    function open() {
        if (dialog.open || document.querySelector('dialog[open]')) return;
        opener = document.activeElement; closeSidebar(false); closeHelp();
        if (!visible(opener) && visible(drawerButton)) opener = drawerButton;
        dialog.showModal(); input.value = ''; input.setAttribute('aria-expanded', 'true'); input.focus();
        document.querySelectorAll('[data-command-open]').forEach(button => button.setAttribute('aria-expanded', 'true')); search();
    }
    dialog.addEventListener('close', () => {
        ++sequence; clearTimeout(timeout); input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant');
        document.querySelectorAll('[data-command-open]').forEach(button => button.setAttribute('aria-expanded', 'false'));
        if (visible(opener)) opener.focus();
    });
    document.querySelectorAll('[data-command-open]').forEach(button => button.addEventListener('click', open));
    dialog.querySelector('[data-command-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', event => { if (event.key === 'Escape') { event.preventDefault(); dialog.close(); } });
    document.addEventListener('keydown', event => { if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); open(); } });
    input.addEventListener('input', () => { ++sequence; clearTimeout(timeout); results.replaceChildren(); select(-1); timeout = setTimeout(search, 120); });
    input.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') { event.preventDefault(); select(active + 1); }
        else if (event.key === 'ArrowUp') { event.preventDefault(); select(active < 0 ? options().length - 1 : active - 1); }
        else if (event.key === 'Enter') { event.preventDefault(); options()[active < 0 ? 0 : active]?.click(); }
    });
    document.querySelectorAll('[data-copy-code]').forEach(button => button.addEventListener('click', () => window.Smf.copy(button.parentElement.querySelector('code').textContent)));
})();
