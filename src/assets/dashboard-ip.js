'use strict';

(() => {
    const details = document.getElementById('ip-details');
    const status = document.getElementById('ip-status');
    const content = document.getElementById('ip-content');

    async function load(includeDetails = false) {
        details.disabled = true;
        status.textContent = includeDetails ? 'Reverse-DNS und MAC-Adressen werden geladen …' : 'IP-Bereiche werden geladen …';
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const response = await fetch('index.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf },
                body: new URLSearchParams({
                    core: 'admin',
                    action: 'get_ip_inventory',
                    details: includeDetails ? '1' : '0'
                })
            });
            if (response.status === 401) {
                location.assign('login.php');
                return;
            }
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.error || 'Die Anfrage ist fehlgeschlagen.');
            }
            const { rows, source } = result.data;
            status.textContent = rows.length ? source : 'Keine IP-Bereiche vorhanden.';
            if (!rows.length) return;
            const table = document.createElement('table');
            table.className = 'table align-middle';
            const headings = table.createTHead().insertRow();
            const columns = [['block', 'IP-Bereich'], ['ipReverse', 'IP-Adresse'], ['reverse', 'Reverse-DNS'],
                ['macAddress', 'MAC-Adresse'], ['type', 'Typ']];
            for (const [, label] of includeDetails ? columns : columns.slice(0, 1)) {
                const th = document.createElement('th');
                th.scope = 'col';
                th.textContent = label;
                headings.append(th);
            }
            const body = table.createTBody();
            for (const row of rows) {
                const line = body.insertRow();
                for (const [field] of includeDetails ? columns : columns.slice(0, 1)) {
                    line.insertCell().textContent = row[field] || '–';
                }
            }
            content.replaceChildren(table);
        } catch (error) {
            status.textContent = error.message || 'Die IP-Daten konnten nicht geladen werden.';
        } finally {
            details.disabled = !content.children.length;
        }
    }

    details.addEventListener('click', () => load(true));
    load();
})();
