(() => {
    'use strict';
    const form = document.querySelector('[data-database-form]');
    const migrationPanel = document.querySelector('[data-database-migration]');
    if (!form && !migrationPanel) return;

    const driver = form ? form.querySelector('[data-db-driver]') : null;
    const portInput = form ? form.querySelector('[data-db-port]') : null;
    let ports = { mysql: 3306, pgsql: 5432 };
    if (form) {
        try {
            ports = Object.assign(ports, JSON.parse(form.getAttribute('data-default-ports') || '{}'));
        } catch (_) {
            // keep defaults
        }
    }

    const show = (el, on) => {
        if (!el) return;
        el.hidden = !on;
        el.style.display = on ? '' : 'none';
        el.setAttribute('aria-hidden', on ? 'false' : 'true');
        el.querySelectorAll('input, select, textarea, button').forEach((field) => {
            if (field.name === 'confirm' || field.name === 'db_mode' || field.name === 'database_intent') {
                return;
            }
            field.disabled = false;
        });
    };

    const sync = () => {
        if (!form || !driver) return;
        const value = driver.value ? driver.value : 'sqlite';
        form.querySelectorAll('[data-db-panel="sqlite"]').forEach((el) => show(el, value === 'sqlite'));
        form.querySelectorAll('[data-db-panel="server"]').forEach((el) => show(el, value !== 'sqlite'));
        form.querySelectorAll('[data-db-panel="mysql"]').forEach((el) => show(el, value === 'mysql'));
        form.querySelectorAll('[data-db-keep-password]').forEach((el) => show(el, value !== 'sqlite'));
        if (portInput && (value === 'mysql' || value === 'pgsql')) {
            const current = Number(portInput.value || 0);
            const otherDefault = value === 'mysql' ? ports.pgsql : ports.mysql;
            if (!current || current === otherDefault) {
                portInput.value = String(ports[value] || (value === 'pgsql' ? 5432 : 3306));
            }
        }
    };

    if (driver) {
        driver.addEventListener('change', sync);
        driver.addEventListener('input', sync);
    }
    sync();

    if (!migrationPanel) return;

    let i18n = {};
    try {
        i18n = JSON.parse(migrationPanel.getAttribute('data-i18n') || '{}') || {};
    } catch (_) {
        i18n = {};
    }

    const bar = migrationPanel.querySelector('[data-migration-bar]');
    const label = migrationPanel.querySelector('[data-migration-label]');
    const detail = migrationPanel.querySelector('[data-migration-detail]');
    const errorEl = migrationPanel.querySelector('[data-migration-error]');
    const cancelBtn = migrationPanel.querySelector('[data-migration-cancel]');
    const csrfInput = form ? form.querySelector('input[name="csrf"]') : document.querySelector('input[name="csrf"]');
    let busy = false;
    let stopped = false;

    const csrf = () => (csrfInput && csrfInput.value) ? csrfInput.value : (document.body.dataset.csrf || '');

    const showPanel = (on) => {
        migrationPanel.hidden = !on;
        if (form) {
            form.hidden = !!on;
        }
    };

    const render = (migration) => {
        if (!migration || typeof migration !== 'object') return;
        const status = String(migration.status || '');
        const percent = Math.max(0, Math.min(100, Number(migration.percent) || 0));
        if (bar) {
            bar.value = percent;
            bar.max = 100;
        }
        if (label) {
            const table = migration.current_table ? String(migration.current_table) : '';
            label.textContent = table
                ? ((i18n.table || '{table}').replace('{table}', table) + ' — ' + percent + '%')
                : ((i18n.running || '') + ' — ' + percent + '%');
        }
        if (detail) {
            const rowsDone = Number(migration.rows_done) || 0;
            const rowsTotal = Number(migration.rows_total) || 0;
            const tablesDone = Number(migration.tables_done) || 0;
            const tablesTotal = Number(migration.tables_total) || 0;
            detail.textContent = (i18n.rows || '{done}/{total}')
                .replace('{done}', String(rowsDone))
                .replace('{total}', String(rowsTotal))
                + (tablesTotal ? ` · ${tablesDone}/${tablesTotal}` : '');
        }
        if (status === 'running') {
            showPanel(true);
            if (errorEl) {
                errorEl.hidden = true;
                errorEl.textContent = '';
            }
            if (cancelBtn) cancelBtn.hidden = false;
            return;
        }
        if (status === 'done') {
            showPanel(false);
            window.location = '?route=settings&tab=database';
            return;
        }
        if (status === 'error' || status === 'cancelled') {
            showPanel(true);
            if (cancelBtn) cancelBtn.hidden = true;
            if (label) {
                label.textContent = status === 'cancelled'
                    ? (i18n.cancelled || 'cancelled')
                    : (i18n.error || 'error');
            }
            if (errorEl) {
                errorEl.hidden = false;
                errorEl.textContent = status === 'cancelled'
                    ? (i18n.cancelled || 'cancelled')
                    : (String(migration.message || migration.error || i18n.error || 'error'));
            }
            if (form) form.hidden = false;
            stopped = true;
        }
    };

    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    const postIntent = async (intent, extra, timeoutMs) => {
        const body = new URLSearchParams(extra || {});
        body.set('csrf', csrf());
        body.set('action', 'database_save');
        body.set('database_intent', intent);
        if (intent === 'migrate_cancel' || intent === 'save') {
            body.set('confirm', '1');
        }
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), timeoutMs || 120000);
        try {
            const response = await fetch('?route=settings&tab=database', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body,
                signal: controller.signal,
                cache: 'no-store',
            });
            let json = null;
            try {
                json = await response.json();
            } catch (_) {
                json = null;
            }
            if (!response.ok || !json || json.success === false) {
                const err = new Error((json && (json.error || json.message)) || ('HTTP ' + response.status));
                err.status = response.status;
                err.retry = !!(json && (json.retry || (json.code === 'database_migration_retry')));
                err.migration = json && (json.migration || (json.data && json.data.migration))
                    ? (json.migration || json.data.migration)
                    : null;
                throw err;
            }
            return json.data || json;
        } finally {
            clearTimeout(timer);
        }
    };

    const stepWithRetry = async () => {
        let attempt = 0;
        while (!stopped) {
            try {
                return await postIntent('migrate_step');
            } catch (error) {
                attempt += 1;
                const transient = error.name === 'AbortError'
                    || error.retry
                    || (error.status >= 500 && error.status < 600)
                    || !error.status;
                if (!transient || attempt > 10) {
                    throw error;
                }
                if (label) {
                    label.textContent = (i18n.retry || 'Retry {n}').replace('{n}', String(attempt));
                }
                // Job stays running on the server — wait and continue from the last cursor.
                try {
                    const statusData = await postIntent('migrate_status', {}, 30000);
                    const migration = statusData.migration || statusData;
                    if (migration && migration.status && migration.status !== 'running') {
                        return { migration };
                    }
                    render(migration);
                } catch (_) {
                    // status probe failed; still retry step
                }
                await sleep(Math.min(8000, 400 * attempt * attempt));
            }
        }
        return null;
    };

    const runSteps = async () => {
        if (busy || stopped) return;
        busy = true;
        showPanel(true);
        if (errorEl) {
            errorEl.hidden = true;
            errorEl.textContent = '';
        }
        try {
            while (!stopped) {
                const data = await stepWithRetry();
                if (!data) break;
                const migration = data.migration || data;
                render(migration);
                if (!migration || migration.status !== 'running') {
                    break;
                }
                await sleep(120);
            }
        } catch (error) {
            stopped = true;
            if (error && error.migration) {
                render(error.migration);
            } else if (errorEl) {
                showPanel(true);
                errorEl.hidden = false;
                errorEl.textContent = (error && error.name === 'AbortError')
                    ? (i18n.error || 'timeout')
                    : String((error && error.message) || i18n.error || 'error');
                if (form) form.hidden = false;
            }
        } finally {
            busy = false;
        }
    };

    if (cancelBtn) {
        cancelBtn.addEventListener('click', async () => {
            cancelBtn.disabled = true;
            try {
                const data = await postIntent('migrate_cancel', { confirm: '1' });
                stopped = true;
                render(data.migration || data);
            } catch (error) {
                if (errorEl) {
                    errorEl.hidden = false;
                    errorEl.textContent = String((error && error.message) || i18n.error || 'error');
                }
            } finally {
                cancelBtn.disabled = false;
                if (form) form.hidden = false;
            }
        });
    }

    let initial = null;
    try {
        initial = JSON.parse(migrationPanel.getAttribute('data-migration-status') || 'null');
    } catch (_) {
        initial = null;
    }
    if (initial && initial.status === 'running') {
        render(initial);
        runSteps();
    } else if (initial && (initial.status === 'error' || initial.status === 'cancelled')) {
        render(initial);
    }

    if (!form) return;

    form.addEventListener('submit', async (event) => {
        const submitter = event.submitter;
        const intent = (submitter && submitter.name === 'database_intent')
            ? String(submitter.value || 'save')
            : 'save';
        if (intent === 'test') {
            return;
        }
        const modeInput = form.querySelector('input[name="db_mode"]:checked');
        const mode = modeInput ? modeInput.value : 'migrate';
        if (mode !== 'migrate') {
            return;
        }
        event.preventDefault();
        const confirmBox = form.querySelector('input[name="confirm"]');
        if (confirmBox && !confirmBox.checked) {
            confirmBox.reportValidity();
            return;
        }
        stopped = false;
        busy = true;
        showPanel(true);
        if (errorEl) {
            errorEl.hidden = true;
            errorEl.textContent = '';
        }
        try {
            const body = new FormData(form);
            body.set('database_intent', 'save');
            body.set('confirm', '1');
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 120000);
            let json = null;
            try {
                const response = await fetch('?route=settings&tab=database', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body,
                    signal: controller.signal,
                    cache: 'no-store',
                });
                try {
                    json = await response.json();
                } catch (_) {
                    json = null;
                }
                if (!response.ok || !json || json.success === false) {
                    const err = new Error((json && (json.error || json.message)) || ('HTTP ' + response.status));
                    err.migration = json && (json.migration || (json.data && json.data.migration));
                    throw err;
                }
            } finally {
                clearTimeout(timer);
            }
            const migration = (json.data && json.data.migration) || json.migration || null;
            render(migration);
            busy = false;
            if (migration && migration.status === 'running') {
                await runSteps();
            } else if (migration && migration.status === 'done') {
                window.location = '?route=settings&tab=database';
            }
        } catch (error) {
            stopped = true;
            busy = false;
            if (error && error.migration) {
                render(error.migration);
            } else if (errorEl) {
                errorEl.hidden = false;
                errorEl.textContent = (error && error.name === 'AbortError')
                    ? (i18n.error || 'timeout')
                    : String((error && error.message) || i18n.error || 'error');
                if (form) form.hidden = false;
            }
        }
    });
})();
