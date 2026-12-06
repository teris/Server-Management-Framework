'use strict';

(() => {
    const feedback = document.querySelector('#monitor-feedback');
    const configLink = document.querySelector('#monitor-config');

    const commandField = document.querySelector('#monitor-command');
    const copyButton = document.querySelector('#monitor-copy');
    let configurationUrl;

    function shellQuote(value) {
        return "'" + value.replaceAll("'", "'\\''") + "'";
    }

    function installCommand(config) {
        const endpoint = new URL('api/monitor-ingest.php?download=agent', location.href);
        return [
            '(umask 077; tmp=$(mktemp -d) || exit 1;',
            'trap \'rm -rf -- "$tmp"\' EXIT;',
            'key=' + shellQuote(config.token) + ';',
            "printf 'X-SMF-Agent-Token: %s\\n' \"$key\" | curl -fsS --proto '=https' --header @-",
            shellQuote(endpoint.href) + ' -o "$tmp/framework-agent.sh" &&',
            `printf '{"server":%s,"token":"%s","framework_gateway":true,"inspect_certificates":true}\\n' ${shellQuote(JSON.stringify(config.server))} "$key" > "$tmp/agent.json" &&`,
            'if [ "$(id -u)" -eq 0 ]; then sh "$tmp/framework-agent.sh" "$tmp/agent.json";',
            'else sudo sh "$tmp/framework-agent.sh" "$tmp/agent.json"; fi)'
        ].join(' ');
    }

    function upgradeCommand() {
        const endpoint = new URL('api/monitor-ingest.php?download=agent', location.href);
        const header = "import json; print('X-SMF-Agent-Token: ' + json.load(open('/etc/framework-monitor-agent/config.json'))['token'])";
        const script = [
            'umask 077; tmp=$(mktemp -d) || exit 1;',
            'trap \'rm -rf -- "$tmp"\' EXIT;',
            'python3 -c ' + shellQuote(header) + " | curl -fsS --proto '=https' --header @-",
            shellQuote(endpoint.href) + ' -o "$tmp/framework-agent.sh" &&',
            'sh "$tmp/framework-agent.sh" --upgrade'
        ].join(' ');
        return 'sudo sh -c ' + shellQuote(script);
    }

    async function copyCommand(field, status) {
        try {
            await navigator.clipboard.writeText(field.value);
            status.textContent = 'Befehl kopiert.';
        } catch {
            field.focus();
            field.select();
            status.textContent = 'Befehl zum Kopieren markiert.';
        }
    }

    for (const panel of document.querySelectorAll('[data-monitor-upgrade]')) {
        const field = panel.querySelector('[data-monitor-upgrade-command]');
        const status = panel.querySelector('[data-monitor-upgrade-status]');
        const releaseStatus = panel.querySelector('[data-monitor-release-status]');
        const apply = panel.querySelector('[data-monitor-release-apply]');
        const jobs = panel.querySelector('[data-monitor-release-jobs]');
        const server = panel.dataset.monitorUpgrade;
        const params = new URLSearchParams({ view: 'agent-release', server });
        let release;
        let running = false;
        let loaded = false;
        field.value = upgradeCommand();
        if (location.hash === '#' + panel.id) panel.open = true;
        panel.querySelector('[data-monitor-upgrade-copy]').addEventListener('click', () => copyCommand(field, status));

        async function refreshRelease() {
            if (!panel.open || document.hidden || running) return;
            running = true;
            try {
                const response = await fetch('api/monitor.php?' + params, { cache: 'no-store' });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || 'Agentenversion nicht abrufbar.');
                release = data;
                const messages = {
                    available: 'Signiertes Agenten-Update verfügbar.',
                    current: 'Die veröffentlichte Version ist bereits installiert oder älter.',
                    offline: 'Der Agent hat sich zuletzt nicht gemeldet.',
                    unpublished: 'Es wurde noch kein signiertes Paket veröffentlicht.',
                    bootstrap: 'Führe auf diesem Server einmal den Einrichtungsbefehl aus, um Updates aus dem AdminUI freizuschalten.',
                    untrusted: 'Der Agent vertraut einem anderen Signaturschlüssel.',
                };
                releaseStatus.textContent = [
                    'Installiert: ' + (data.installed || 'unbekannt'),
                    data.available && 'Veröffentlicht: ' + data.available,
                    messages[data.state],
                ].filter(Boolean).join(' · ');
                apply.hidden = data.state !== 'available';
                apply.disabled = data.jobs.some(job => ['queued', 'running'].includes(job.status));
                const states = {
                    queued: 'Geplant', running: 'Läuft', succeeded: 'Installiert', failed: 'Fehlgeschlagen',
                    expired: 'Abgelaufen', unconfirmed: 'Unbestätigt',
                };
                jobs.replaceChildren(...data.jobs.map(job => {
                    const item = document.createElement('li');
                    item.textContent = [job.target_label, states[job.status] || job.status, job.detail].filter(Boolean).join(' · ');
                    return item;
                }));
                jobs.hidden = !data.jobs.length;
                loaded = true;
            } catch (error) {
                releaseStatus.textContent = error.message;
                apply.disabled = true;
            } finally {
                running = false;
            }
        }

        panel.addEventListener('toggle', refreshRelease);
        if (panel.open) refreshRelease();
        setInterval(() => { if (loaded || panel.open) refreshRelease(); }, 15000);
        apply.addEventListener('click', async () => {
            if (!release?.digest || !confirm('Agent auf diesem Server auf Version ' + release.available + ' aktualisieren?')) return;
            apply.disabled = true;
            try {
                const body = new URLSearchParams({ action: 'operation', id: server, kind: 'agent', operation: 'upgrade',
                    target: release.digest, confirmed: '1' });
                const response = await fetch('api/monitor.php', { method: 'POST', body });
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'Updateauftrag fehlgeschlagen.');
                await refreshRelease();
            } catch (error) {
                releaseStatus.textContent = error.message;
                apply.disabled = false;
            }
        });
    }

    function filterRows(input) {
        const rows = input.closest('[data-monitor-detail]').querySelectorAll('tbody tr');
        const query = input.value.trim().toLocaleLowerCase();
        for (const row of rows) row.hidden = !row.textContent.toLocaleLowerCase().includes(query);
    }

    document.addEventListener('input', event => {
        if (event.target.matches?.('[data-monitor-filter]')) filterRows(event.target);
    });

    const lastReports = new WeakMap();
    let reportsLoading = false;
    async function refreshReports() {
        const summaries = document.querySelectorAll('[data-monitor-summary]');
        const detail = document.querySelector('[data-monitor-report]');
        const panels = detail ? [detail] : summaries;
        if (document.hidden || reportsLoading || !panels.length) return;
        const params = new URLSearchParams({ view: detail ? 'reports' : 'summary' });
        if (detail) params.set('server', detail.dataset.monitorReport);
        reportsLoading = true;
        const status = document.querySelector('#monitor-live-status');
        try {
            const response = await fetch('api/monitor.php?' + params, { cache: 'no-store' });
            if (response.status === 401) return;
            if (!response.ok) throw new Error('Messwerte konnten nicht aktualisiert werden.');
            const { reports } = await response.json();
            for (const panel of panels) {
                const markup = reports[panel.dataset.monitorReport || panel.dataset.monitorSummary];
                const focused = document.activeElement;
                if (typeof markup !== 'string' || lastReports.get(panel) === markup ||
                    (panel.contains(focused) && focused.matches('[data-monitor-filter]'))) continue;
                const focusedDetail = panel.contains(focused) ? focused.closest('[data-monitor-detail]')?.dataset.monitorDetail : null;
                const viewState = new Map([...panel.querySelectorAll('[data-monitor-detail]')].map(detail =>
                    [detail.dataset.monitorDetail, { open: detail.open,
                        filter: detail.querySelector('[data-monitor-filter]')?.value,
                        scroll: detail.querySelector('.table-responsive')?.scrollLeft || 0 }]));
                const template = document.createElement('template');
                template.innerHTML = markup;
                panel.replaceChildren(template.content);
                lastReports.set(panel, markup);
                for (const detail of panel.querySelectorAll('[data-monitor-detail]')) {
                    const previous = viewState.get(detail.dataset.monitorDetail);
                    if (!previous) continue;
                    detail.open = previous.open;
                    const filter = detail.querySelector('[data-monitor-filter]');
                    if (filter && previous.filter) {
                        filter.value = previous.filter;
                        filterRows(filter);
                    }
                    const table = detail.querySelector('.table-responsive');
                    if (table) table.scrollLeft = previous.scroll;
                    if (detail.dataset.monitorDetail === focusedDetail) detail.querySelector('summary').focus({ preventScroll: true });
                }
            }
            status.textContent = 'Messwerte werden automatisch aktualisiert.';
        } catch {
            status.textContent = 'Live-Abruf fehlgeschlagen. Die zuletzt geladenen Messwerte bleiben sichtbar.';
        } finally {
            reportsLoading = false;
        }
    }

    setInterval(refreshReports, 30000);
    document.addEventListener('visibilitychange', refreshReports);

    copyButton.addEventListener('click', () => copyCommand(commandField, feedback));

    document.querySelector('[data-monitor-add]')?.addEventListener('click', () => {
        document.querySelector('#monitor-controls').open = true;
        document.querySelector('#agent-name').focus({ preventScroll: true });
    });

    for (const form of document.querySelectorAll('[data-agent-action]')) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const action = form.dataset.agentAction;
            if (action === 'rotate' && !confirm('Schlüssel ersetzen? Der bisherige Agentenschlüssel wird sofort ungültig.')) return;
            if (action === 'remove' && !confirm('Agent abmelden und den letzten Messwert entfernen?')) return;
            const data = new FormData(form);
            const body = new URLSearchParams({ action });
            for (const name of ['id', 'name']) {
                if (data.has(name)) body.set(name, data.get(name));
            }
            for (const checkbox of form.querySelectorAll('[name="checks"]:not(:checked)')) {
                body.append('disabled[]', checkbox.value);
            }
            const button = form.querySelector('button');
            button.disabled = true;
            feedback.textContent = 'Wird gespeichert …';
            try {
                const response = await fetch('api/monitor.php', { method: 'POST', body });
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'Änderung fehlgeschlagen.');
                if (!result.token) {
                    if (action === 'remove') location.assign('?option=monitor');
                    else location.reload();
                    return;
                }
                if (configurationUrl) URL.revokeObjectURL(configurationUrl);
                const config = {
                    server: new URL('../', location.href).href.replace(/\/$/, ''),
                    token: result.token,
                    framework_gateway: true,
                    inspect_certificates: true
                };
                configurationUrl = URL.createObjectURL(new Blob([JSON.stringify(config, null, 2)], { type: 'application/json' }));
                configLink.href = configurationUrl;
                configLink.download = 'agent.json';
                commandField.value = installCommand(config);
                const instructions = document.querySelector('#monitor-install');
                instructions.hidden = false;
                instructions.scrollIntoView({ block: 'nearest' });
                feedback.textContent = 'Agent gespeichert. Führe den Installationsbefehl auf dem Linux-Server aus.';
                form.reset();
            } catch (error) {
                feedback.textContent = error.message;
                feedback.scrollIntoView({ block: 'nearest' });
            } finally {
                button.disabled = false;
            }
        });
    }
})();
