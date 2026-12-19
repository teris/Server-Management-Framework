(() => {
    'use strict';
    const root = document.querySelector('[data-notifications]');
    if (!root || !window.Smf) return;
    const { api, t, toast, preferences } = window.Smf;
    const openBtn = root.querySelector('[data-notifications-open]');
    const panel = root.querySelector('#notification-panel');
    const list = root.querySelector('[data-notifications-list]');
    const empty = root.querySelector('[data-notifications-empty]');
    const quiet = root.querySelector('[data-notifications-quiet]');
    const badge = root.querySelector('[data-notifications-badge]');
    const markAll = root.querySelector('[data-notifications-mark-all]');
    let seen = new Set();
    let open = false;
    let timer;

    function render(feed) {
        const items = Array.isArray(feed?.items) ? feed.items : [];
        const unread = Number(feed?.unread) || 0;
        if (badge) {
            badge.hidden = unread < 1;
            badge.textContent = unread > 99 ? '99+' : String(unread);
        }
        if (quiet) quiet.hidden = feed?.quiet !== true;
        if (!list) return;
        list.replaceChildren();
        if (empty) empty.hidden = items.length > 0;
        items.forEach(item => {
            const row = document.createElement(item.link ? 'a' : 'div');
            row.className = 'notification-item' + (item.read ? '' : ' is-unread') + ' severity-' + (item.severity || 'info');
            if (item.link) row.href = item.link;
            const title = document.createElement('strong');
            title.textContent = item.title || t(item.title_key || 'notifications_title');
            const meta = document.createElement('span');
            meta.className = 'muted';
            const when = document.createElement('time');
            when.dataset.timestamp = String(item.created_at || '');
            when.textContent = String(item.created_at || '');
            meta.append(when);
            row.append(title, meta);
            row.addEventListener('click', async () => {
                if (item.read || !item.id) return;
                try {
                    await api('notifications', { action: 'mark_read', id: item.id });
                    item.read = true;
                    row.classList.remove('is-unread');
                    if (badge && !badge.hidden) {
                        const next = Math.max(0, (Number(badge.textContent) || 1) - 1);
                        badge.hidden = next < 1;
                        badge.textContent = String(next);
                    }
                } catch (error) { toast(error.message); }
            });
            list.append(row);
        });
        window.Smf.times(list);
        if (feed?.toastable) {
            items.filter(item => !item.read && item.id && !seen.has(item.id)).slice(0, 3).forEach(item => {
                seen.add(item.id);
                toast(item.title || t(item.title_key || 'notifications_title'));
            });
        }
        // Only remember read items when toasts are off, so enabling toasts can still show unread ones.
        items.forEach(item => {
            if (!item.id) return;
            if (item.read || feed?.toastable) seen.add(item.id);
            else seen.delete(item.id);
        });
    }

    async function refresh() {
        try {
            const feed = await api('notifications', null, { limit: '30' });
            render(feed);
        } catch (error) {
            if (open) toast(error.message);
        }
    }

    function setOpen(next) {
        open = next;
        if (!panel || !openBtn) return;
        panel.hidden = !open;
        openBtn.setAttribute('aria-expanded', String(open));
        if (open) refresh();
    }

    openBtn?.addEventListener('click', event => {
        event.stopPropagation();
        setOpen(!open);
    });
    markAll?.addEventListener('click', async event => {
        event.preventDefault();
        try {
            const feed = await api('notifications', { action: 'mark_all_read' });
            render(feed);
        } catch (error) { toast(error.message); }
    });
    document.addEventListener('click', event => {
        if (open && !root.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && open) setOpen(false);
    });

    const seconds = Math.min(60, Math.max(10, Number(preferences.poll_interval) || 30));
    refresh();
    timer = setInterval(() => {
        if (document.hidden) return;
        refresh();
    }, seconds * 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    window.addEventListener('beforeunload', () => clearInterval(timer));
})();
