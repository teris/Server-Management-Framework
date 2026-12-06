"use strict";

const certSections = document.querySelector("#cert-sections");
const certFeedback = document.querySelector("#cert-feedback");
const certRefresh = document.querySelector("#cert-refresh");
const certConfirm = document.querySelector("#cert-confirm");
const certStates = {
    online: "Online", offline: "Offline", pending: "Wartet", queued: "Wartet", running: "Läuft",
    succeeded: "Erfolgreich", failed: "Fehlgeschlagen", expired: "Abgelaufen",
    accepted: "Angenommen", unconfirmed: "Unbestätigt"
};
let certBusy = false;
let certSelection = null;

function textElement(tag, value) {
    const element = document.createElement(tag);
    element.textContent = value ?? "–";
    return element;
}

function renderCertPanel(label, headings, rows) {
    const panel = document.createElement("section");
    panel.className = "dashboard-panel";
    panel.append(textElement("h2", label));
    if (!rows.length) {
        panel.append(textElement("p", "Keine Einträge vorhanden."));
        return panel;
    }
    const wrapper = document.createElement("div");
    wrapper.className = "table-responsive";
    const table = document.createElement("table");
    table.className = "table align-middle";
    const headers = table.createTHead().insertRow();
    headings.forEach(heading => {
        const cell = textElement("th", heading);
        cell.scope = "col";
        headers.append(cell);
    });
    const body = table.createTBody();
    rows.forEach(row => {
        const line = body.insertRow();
        row.forEach(value => line.insertCell().append(value instanceof Node ? value : String(value ?? "–")));
    });
    wrapper.append(table);
    panel.append(wrapper);
    return panel;
}

async function certRequest(options = {}) {
    const response = await fetch("api/certificates.php", { cache: "no-store", ...options });
    const payload = await response.json();
    if (!response.ok) throw new Error(payload.error || "Die Anfrage ist fehlgeschlagen.");
    return payload;
}

function certActions(row) {
    const actions = document.createElement("div");
    actions.className = "d-flex flex-wrap gap-2";
    [["Testlauf", "test"], ["Erneuern", "renew"]].forEach(([label, mode]) => {
        const button = textElement("button", label);
        button.type = "button";
        button.className = "btn btn-sm btn-outline-secondary";
        button.onclick = () => {
            if (mode === "test") {
                submitCertJob(row.id, mode);
                return;
            }
            certSelection = row.id;
            document.querySelector("#cert-confirm-domain").textContent = row.domain;
            certConfirm.returnValue = "";
            certConfirm.showModal();
        };
        actions.append(button);
    });
    return actions;
}

const certDate = value => value ? new Date(value).toLocaleString(document.documentElement.lang || "de") : "–";

async function monitorCertRequest(options = {}) {
    const response = await fetch(options.method === "POST" ? "index.php" : "api/certificates.php?view=local", { cache: "no-store", ...options });
    const data = await response.json();
    if (!response.ok || data.success === false) throw new Error(data.error || "Die Anfrage ist fehlgeschlagen.");
    return data;
}

function localCertificateActions(server, certificate) {
    const actions = document.createElement("div");
    actions.className = "d-flex flex-wrap gap-2";
    for (const [label, operation] of [["Testlauf", "dry-run"], ["Erneuern", "renew"]]) {
        const button = textElement("button", label);
        button.type = "button";
        button.className = "btn btn-sm btn-outline-secondary";
        button.addEventListener("click", async () => {
            if (operation === "renew" && !confirm("Zertifikat für " + certificate.domain + " erneuern?")) return;
            button.disabled = true;
            try {
                await monitorCertRequest({
                    method: "POST",
                    body: new URLSearchParams({ plugin: 'certificates', action: operation, host: server.id,
                        target: certificate.id })
                });
                await loadCertificates();
                certFeedback.textContent = "Auftrag eingereiht.";
            } catch (error) {
                certFeedback.textContent = error.message;
            } finally {
                button.disabled = false;
            }
        });
        actions.append(button);
    }
    return actions;
}

const probeForm = document.querySelector('#cert-probe-form');
const probeHost = document.querySelector('#cert-probe-host');
const probeStatus = document.querySelector('#cert-probe-status');
const probeResult = document.querySelector('#cert-probe-result');

async function loadPublicCertificate() {
    const button = probeForm.querySelector('button');
    if (button.disabled) return;
    button.disabled = true;
    probeResult.hidden = true;
    probeStatus.textContent = 'HTTPS-Zertifikat wird geprüft …';
    try {
        const response = await fetch('api/certificates.php?' + new URLSearchParams({ https_host: probeHost.value.trim() }),
            { cache: 'no-store' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'HTTPS-Prüfung fehlgeschlagen.');
        const row = data.probe;
        const states = { valid: 'Gültig', expired: 'Abgelaufen', future: 'Noch nicht gültig',
            unverified: 'Zertifikatskette oder Domainname konnte nicht bestätigt werden' };
        probeStatus.textContent = states[row.state];
        const fields = [['Aussteller', row.issuer], ['Gültig bis', certDate(row.expires)],
            ['Resttage', row.days], ['Zertifizierte Namen', row.domains.join(', ') || row.host]];
        const list = textElement('dl', '');
        list.className = 'dashboard-details mb-0';
        for (const [label, value] of fields) {
            const item = document.createElement('div');
            item.append(textElement('dt', label), textElement('dd', value));
            list.append(item);
        }
        probeResult.replaceChildren(list);
        probeResult.hidden = false;
    } catch (error) {
        probeStatus.textContent = error.message;
    } finally {
        button.disabled = false;
    }
}

probeHost.value = location.hostname;
probeForm.addEventListener('submit', event => {
    event.preventDefault();
    loadPublicCertificate();
});

const archiveDialog = document.querySelector('#cert-archive-confirm');
let archiveSelection = null;
let jobRefresh;
const localFilters = { search: '', state: 'all' };

function certificateRemoteAction(server, cert, targets) {
    const button = textElement('button', 'Bereinigen');
    button.type = 'button';
    button.className = 'btn btn-sm btn-outline-secondary';
    button.addEventListener('click', () => {
        archiveSelection = { host: server.id, targets, name: cert.id };
        document.querySelector('#cert-archive-target').textContent = cert.domain + ' · ' + cert.source + ' · ' + server.name;
        document.querySelector('#cert-cleanup-required-name').textContent = cert.id;
        document.querySelector('#cert-cleanup-confirmation-label').hidden = !targets.delete;
        confirmation.value = '';
        for (const action of ['check', 'archive', 'delete']) {
            archiveDialog.querySelector('[value="' + action + '"]').hidden = !targets[action];
        }
        deleteButton.disabled = true;
        archiveDialog.returnValue = '';
        archiveDialog.showModal();
    });
    return button;
}

const confirmation = document.querySelector('#cert-cleanup-confirmation');
const deleteButton = archiveDialog.querySelector('[value="delete"]');
confirmation.addEventListener('input', () => {
    deleteButton.disabled = confirmation.value !== archiveSelection?.name;
});

archiveDialog.addEventListener('close', async () => {
    const selected = archiveSelection;
    archiveSelection = null;
    const action = archiveDialog.returnValue;
    const target = selected?.targets[action];
    if (!target || (action === 'delete' && confirmation.value !== selected.name)) return;
    try {
        const response = await fetch('index.php', { method: 'POST', body: new URLSearchParams({
            plugin: 'certificates', action, host: selected.host, target, confirmed: '1',
            confirmation_name: action === 'delete' ? confirmation.value : ''
        }) });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.error || 'Auftrag konnte nicht eingeplant werden.');
        await loadCertificates();
        certFeedback.textContent = result.data.status === 'succeeded' ? 'Dieser Auftrag wurde bereits ausgeführt.'
            : 'Auftrag eingereiht. Das Ergebnis erscheint unter „Aufträge der Framework-Agenten“.';
    } catch (error) {
        certFeedback.textContent = error.message;
    }
});

function certificateState(certificate) {
    if (typeof certificate.days !== "number") return "unknown";
    if (certificate.days < 0) return "expired";
    return certificate.days <= 21 ? "soon" : "valid";
}

function localCertificateRow(server, cert, metrics) {
    const actions = document.createElement('div');
    actions.className = 'd-flex flex-wrap gap-2';
    const names = [cert.domain, ...(Array.isArray(cert.domains) ? cert.domains : [])];
    const domain = names.find(name => typeof name === 'string' && !name.includes('*') && name.includes('.'));
    if (domain) {
        const button = textElement('button', 'HTTPS prüfen');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-secondary';
        button.addEventListener('click', () => {
            probeHost.value = domain;
            probeForm.scrollIntoView({ block: 'center' });
            loadPublicCertificate();
        });
        actions.append(button);
    }
    const online = server.status !== 'offline';
    if (online && metrics.manageable?.includes(cert.id)) actions.append(localCertificateActions(server, cert));
    const state = certificateState(cert);
    if (state === 'expired' && ['Certbot', 'acme.sh'].includes(cert.source)) {
        const targets = {
            check: online && metrics.check_candidates?.includes(cert.check_key) ? cert.check_key : null,
            archive: online && metrics.archive_candidates?.includes(cert.archive_key) ? cert.archive_key : null,
            delete: online && metrics.delete_candidates?.includes(cert.archive_key) ? cert.archive_key : null,
        };
        if (Object.values(targets).some(Boolean)) actions.append(certificateRemoteAction(server, cert, targets));
        else actions.append(textElement('small', online ? 'Keine Freigabe zur Fernbereinigung' : 'Agent offline'));
    }
    const labels = { valid:'Gültig', soon:'Bald fällig', expired:'Abgelaufen', unknown:'Unbekannt' };
    const colors = { valid:'text-success-emphasis', soon:'text-warning-emphasis', expired:'text-danger-emphasis',
        unknown:'text-body-secondary' };
    const badge = textElement('span', labels[state]);
    badge.className = colors[state];
    return { state, cells: [cert.domain, server.name, cert.source || 'Certbot', badge,
        certDate(cert.expires), cert.days, actions.childElementCount ? actions : '–'] };
}

function localCertificateInventory(inventory) {
    inventory.sort((a, b) => (a.state === 'expired') - (b.state === 'expired') ||
        String(a.cells[0]).localeCompare(String(b.cells[0])));
    const panel = renderCertPanel("Lokales Zertifikatsinventar",
        ["Domain", "Server", "Quelle", "Status", "Gültig bis", "Resttage", "Aktionen"], inventory.map(row => row.cells));
    if (!inventory.length) return panel;
    const toolbar = document.createElement('div');
    toolbar.className = 'd-flex flex-wrap gap-2 align-items-end mb-3';
    const searchLabel = textElement('label', 'Domain oder Server');
    searchLabel.className = 'form-label mb-0';
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'form-control';
    searchLabel.append(search);
    const filterLabel = textElement('label', 'Laufzeitstatus');
    filterLabel.className = 'form-label mb-0';
    const filter = document.createElement('select');
    filter.className = 'form-select';
    for (const [value, label] of [['all', 'Alle'], ['valid', 'Gültig'], ['soon', 'Bald fällig'],
        ['expired', 'Abgelaufen'], ['unknown', 'Unbekannt']]) {
        const count = value === 'all' ? inventory.length : inventory.filter(row => row.state === value).length;
        if (count === 0) continue;
        const option = textElement('option', label + ' (' + count + ')');
        option.value = value;
        filter.append(option);
    }
    filterLabel.append(filter);
    const matched = textElement('span', '');
    matched.className = 'text-body-secondary mb-2';
    toolbar.append(searchLabel, filterLabel, matched);
    const table = panel.querySelector('.table-responsive');
    table.style.maxHeight = '32rem';
    table.querySelector('thead').classList.add('sticky-top');
    panel.insertBefore(toolbar, table);
    const rows = [...table.querySelectorAll('tbody tr')];
    const update = () => {
        const term = search.value.trim().toLocaleLowerCase();
        let visible = 0;
        rows.forEach((row, index) => {
            const item = inventory[index];
            row.hidden = !(filter.value === 'all' || filter.value === item.state) ||
                !item.cells.slice(0, 3).join(' ').toLocaleLowerCase().includes(term);
            if (!row.hidden) visible++;
        });
        matched.textContent = visible + ' angezeigt';
    };
    search.value = localFilters.search;
    if ([...filter.options].some(option => option.value === localFilters.state)) filter.value = localFilters.state;
    search.addEventListener('input', () => {
        localFilters.search = search.value;
        update();
    });
    filter.addEventListener('change', () => {
        localFilters.state = filter.value;
        update();
    });
    update();
    return panel;
}

async function loadCertificates() {
    if (certBusy) return;
    certBusy = true;
    clearTimeout(jobRefresh);
    certRefresh.disabled = true;
    try {
        const [local, external] = await Promise.allSettled([monitorCertRequest(), certRequest()]);
        const panels = [];
        const notices = [];
        if (local.status === "fulfilled") {
            const data = local.value;
            const inventory = data.servers.flatMap(server => {
                const metrics = server.checks?.certificates?.metrics;
                const certificates = Array.isArray(metrics?.certificates) ? metrics.certificates : [];
                return certificates.map(cert => localCertificateRow(server, cert, metrics));
            });
            panels.push(localCertificateInventory(inventory));
            if (data.servers.length) panels.push(renderCertPanel("Lokale Prüfung je Server", ["Server", "Meldung"],
                data.servers.map(server => [server.name, server.disabled?.includes("certificates") ? "Zertifikat-Check deaktiviert" :
                    server.checks?.certificates?.metrics?.inventory_version ? server.checks.certificates.summary :
                        (server.checks?.certificates?.summary || "Wartet auf Bericht") + " · Agent für das lokale Inventar aktualisieren"])));
            const jobs = data.jobs.filter(job => job.kind === "certificates");
            if (jobs.length) panels.push(renderCertPanel("Aufträge der Framework-Agenten", ["Zertifikat", "Server", "Aktion", "Status", "Erstellt", "Meldung"],
                jobs.map(job => [job.target_label || job.target, job.host_name,
                    { "dry-run": "Testlauf", renew: "Erneuerung", archive: "Archivierung", check: "Bereinigungsprüfung", delete: "Endgültig löschen" }[job.action] || job.action,
                    certStates[job.status] || job.status, certDate(job.created * 1000), job.detail])));
            if (jobs.some(job => ['queued', 'running'].includes(job.status))) jobRefresh = setTimeout(loadCertificates, 10000);
            if (!data.available) notices.push("Das Servermonitor-Modul ist deaktiviert. Lokale Dateien kannst du mit dem Bereinigungswerkzeug verwalten.");
        } else {
            notices.push("Framework-Agenten konnten nicht geladen werden.");
        }
        if (external.status === "fulfilled" && external.value.configured) {
            const data = external.value;
            panels.push(
                renderCertPanel("Zertifikate über CertBot-WebUI", ["Domain", "Server", "Gültig bis", "Resttage", "Aktionen"],
                    data.certificates.map(row => [row.domain, row.node, certDate(row.expires), row.days,
                        data.canRenew && row.id ? certActions(row) : "–"])),
                renderCertPanel("CertBot-Agenten", ["Server", "Version", "Status", "Letzte Meldung"],
                    data.nodes.map(row => [row.name, row.agentVersion, certStates[row.status], certDate(row.lastHeartbeatAt)])),
                renderCertPanel("CertBot-Aufträge", ["Domain", "Aktion", "Status", "Erstellt"],
                    data.jobs.map(row => [row.domain, row.dryRun ? "Testlauf" : "Erneuerung", certStates[row.status], certDate(row.createdAt)]))
            );
            if (!data.jobsAvailable) notices.push("Das CertBot-Auftragsprotokoll ist vorübergehend nicht verfügbar.");
            if (data.truncated) notices.push("Die Ansicht zeigt die ersten 1.000 CertBot-Zertifikate.");
        } else if (external.status === "rejected") {
            notices.push("Der CertBot-WebUI-Anschluss konnte nicht abgefragt werden.");
        }
        certSections.replaceChildren(...panels);
        certSections.hidden = false;
        certFeedback.textContent = notices.join(" ");
    } finally {
        certBusy = false;
        certRefresh.disabled = false;
    }
}

async function submitCertJob(id, mode) {
    if (certBusy) return;
    certBusy = true;
    try {
        await certRequest({
            method: "POST",
            body: new URLSearchParams({ certificate_id: id, mode }),
            headers: { "X-CSRF-Token": document.querySelector('meta[name="csrf-token"]').content }
        });
    } catch (error) {
        certFeedback.textContent = error.message;
        return;
    } finally {
        certBusy = false;
    }
    await loadCertificates();
    certFeedback.textContent = "Der Auftrag wurde an den CertBot-Agenten übergeben.";
}

certConfirm.addEventListener("close", () => {
    if (certConfirm.returnValue === "renew" && certSelection) submitCertJob(certSelection, "renew");
    certSelection = null;
});
certRefresh.onclick = loadCertificates;
loadCertificates();

if (location.protocol === "https:") loadPublicCertificate();
