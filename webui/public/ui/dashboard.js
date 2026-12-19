(() => {
    'use strict';
    const root = document.querySelector('#dashboard-root'); if (!root) return;
    const { api, t, toast, preferences, savePreferences, times } = window.Smf;
    const ids = JSON.parse(root.dataset.providerIds); const state = new Map(); const charts = new Map();
    const status = document.querySelector('[data-inventory-status]');
    const defaults = JSON.parse(root.dataset.defaultLayout); const grid = GridStack.init({ column: 12, cellHeight: 64, margin: 8, handle: '.widget-handle', staticGrid: true, nonce: document.querySelector('meta[name="csp-nonce"]').content, columnOpts: { breakpointForWindow: true, breakpoints: [{ w: 700, c: 1 }, { w: 1050, c: 6 }] } }, '#dashboard-grid');
    let editing = false; let original; let busy = false; let interval; let timeframe = preferences.timeframe || '1h'; let metricResult; let problemsOnly = !!preferences.problems_only; let metricsFailed = false; let metricsLoading = true; let metricsSequence = 0; let manualRefresh = false; let layoutRevision = Number(root.dataset.layoutRevision || 0); let comparePrevious = !!preferences.compare_previous; const failures = new Set(); const timeouts = new Set(); const pending = new Set(); let lastCacheStatus = null;
    const inventoryTimeoutMs = Math.min(60000, Math.max(8000, (Number(preferences.poll_interval) || 15) * 1000));
    const groups = { cpu: ['cpu_percent'], memory: ['memory_percent'], storage: ['storage_percent'], io: ['disk_read_bps', 'disk_write_bps'], network: ['network_in_bps', 'network_out_bps'], latency: ['latency_ms'] };
    const compareToggle = document.querySelector('[data-compare-previous]');
    if (compareToggle) compareToggle.checked = comparePrevious;
    const colors = ['#7aa7ff', '#43d6b7', '#b795fa', '#f4b65b', '#ef839b', '#7bd5ee'];
    const lightColors = ['#2359b5', '#087d66', '#7550af', '#976200', '#b9405e', '#13758f'];
    function activeNodes(selector) { return [...document.querySelectorAll(selector)].filter(element => !element.closest('template')); }
    function effectiveHealth(id) {
        if (failures.has(id)) return 'danger';
        const health = state.get(id)?.healthState || document.querySelector('[data-provider-id="' + id + '"]')?.dataset.health || 'pending';
        return health === 'healthy' && (metricResult?.alerts || []).some(alert => alert.provider === id) ? 'warning' : health;
    }
    function filterProblems() {
        document.querySelectorAll('[data-problems-only]').forEach(input => { input.checked = problemsOnly; });
        ids.forEach(id => {
            const problem = effectiveHealth(id) !== 'healthy';
            document.querySelectorAll('[data-provider-id="' + id + '"],[data-provider-issues="' + id + '"]').forEach(element => { element.hidden = problemsOnly && !problem; });
        });
        document.querySelectorAll('[data-providers-empty]').forEach(element => {
            element.hidden = ids.length > 0 && (!problemsOnly || ids.some(id => effectiveHealth(id) !== 'healthy'));
            element.textContent = t(ids.length ? 'dashboard_no_problems_filter' : 'dashboard_no_providers');
        });
    }
    document.addEventListener('change', async event => {
        if (!event.target.matches('[data-problems-only]')) return;
        problemsOnly = event.target.checked;
        filterProblems();
        try { await savePreferences({ problems_only: problemsOnly }); } catch (error) { toast(error.message); }
    });
    filterProblems();
    function renderState() {
        state.forEach((result, id) => {
            const old = document.querySelector('[data-provider-id="' + id + '"]'); if (old) { const template = document.createElement('template'); template.innerHTML = result.card; old.replaceWith(template.content); }
            for (const [part, selector] of [['issues', 'data-provider-issues'], ['capacity', 'data-provider-capacity'], ['health', 'data-provider-health']]) { const target = document.querySelector('[' + selector + '="' + id + '"]'); if (target) target.innerHTML = result[part] || ''; }
            Object.entries(result.metrics).forEach(([key, value]) => { document.querySelectorAll('[data-inventory-value="' + key + '"]').forEach(element => { element.textContent = value === null ? '—' : new Intl.NumberFormat(document.documentElement.lang).format(value); }); });
        });
        ['healthy', 'warning', 'danger', 'pending'].forEach(health => { const count = ids.filter(id => effectiveHealth(id) === health).length; document.querySelectorAll('[data-health-count="' + health + '"]').forEach(element => { element.textContent = count; }); });
        ids.forEach(id => {
            const card = document.querySelector('[data-provider-id="' + id + '"]');
            if (card) {
                const readError = card.querySelector('[data-provider-read-error]');
                const cacheBadge = card.querySelector('[data-provider-cache]');
                const result = state.get(id);
                if (timeouts.has(id)) {
                    if (window.Smf?.uiState) window.Smf.uiState(readError, 'timeout', t('dashboard_provider_timeout'));
                    else { readError.hidden = false; readError.textContent = t('dashboard_provider_timeout'); }
                } else if (failures.has(id)) {
                    const age = result?.cache?.age_seconds;
                    const staleMsg = age != null && age > 0
                        ? t('dashboard_provider_stale_age', { seconds: String(age) })
                        : t('dashboard_provider_stale');
                    if (window.Smf?.uiState) window.Smf.uiState(readError, 'stale', staleMsg);
                    else { readError.hidden = false; readError.textContent = staleMsg; }
                } else if (window.Smf?.clearUiState) {
                    window.Smf.clearUiState(readError);
                } else {
                    readError.hidden = true;
                }
                if (cacheBadge) {
                    if (result?.cache && !failures.has(id) && !timeouts.has(id)) {
                        cacheBadge.hidden = false;
                        cacheBadge.textContent = result.cache.hit
                            ? t('dashboard_cache_hit', { seconds: String(result.cache.age_seconds || 0) })
                            : t('dashboard_cache_fresh');
                        cacheBadge.classList.toggle('is-stale', !!result.cache.stale);
                    } else {
                        cacheBadge.hidden = true;
                    }
                }
                card.querySelector('[data-provider-threshold-note]').hidden = !(metricResult?.alerts || []).some(alert => alert.provider === id);
            }
            const target = document.querySelector('[data-provider-issues="' + id + '"]');
            if (target && (failures.has(id) || timeouts.has(id))) {
                const issue = document.createElement('p');
                issue.className = 'overview-issue critical';
                issue.textContent = t(timeouts.has(id) ? 'dashboard_provider_timeout' : 'metrics_stale');
                target.replaceChildren(issue);
            }
        });
        const issues = activeNodes('.overview-issue').length; document.querySelectorAll('[data-issue-count]').forEach(element => { element.textContent = issues; });
        document.querySelectorAll('[data-no-issues]').forEach(element => { element.hidden = issues > 0; element.textContent = t(!ids.length ? 'dashboard_no_providers' : failures.size ? 'dashboard_issues_unavailable' : ids.some(id => effectiveHealth(id) === 'pending') ? 'dashboard_issues_pending' : 'overview_no_issues'); }); filterProblems(); document.querySelectorAll('[data-no-capacity]').forEach(element => { element.hidden = !document.querySelector('[data-capacity-row]'); }); times(root);
    }
    function chartOptions(group) {
        const fg = getComputedStyle(document.documentElement).getPropertyValue('--muted').trim(); const border = getComputedStyle(document.documentElement).getPropertyValue('--border').trim();
        return { responsive: true, maintainAspectRatio: false, animation: false, parsing: false, interaction: { intersect: false, mode: 'nearest' }, plugins: { legend: { position: 'bottom', labels: { color: fg, boxWidth: 7, boxHeight: 7, font: { size: 10 } } }, tooltip: { callbacks: { title: items => items.length ? new Intl.DateTimeFormat(document.documentElement.lang, { dateStyle: 'short', timeStyle: 'short', timeZone: document.documentElement.dataset.timezone }).format(items[0].parsed.x) : '' } } }, scales: { x: { type: 'linear', min: metricResult.from * 1000, max: metricResult.to * 1000, grid: { display: false }, ticks: { color: fg, maxTicksLimit: 5, font: { size: 9 }, callback: value => new Intl.DateTimeFormat(document.documentElement.lang, { hour: '2-digit', minute: '2-digit', ...(timeframe === '7d' ? { day: '2-digit', month: '2-digit' } : {}), timeZone: document.documentElement.dataset.timezone }).format(value) } }, y: { beginAtZero: true, suggestedMax: ['cpu','memory','storage'].includes(group) ? 100 : undefined, grid: { color: border }, ticks: { color: fg, maxTicksLimit: 4, font: { size: 9 }, callback: value => ['cpu','memory','storage'].includes(group) ? value + '%' : group === 'latency' ? value + ' ms' : value >= 1048576 ? (value / 1048576).toFixed(1) + ' MiB/s' : value >= 1024 ? (value / 1024).toFixed(1) + ' KiB/s' : value + ' B/s' } } } };
    }
    function setChartEmpty(wrap, empty, state, message) {
        if (!wrap || !empty) return;
        wrap.dataset.chartState = state;
        empty.hidden = state === 'ready';
        const text = empty.querySelector('.chart-empty-text');
        const spinner = empty.querySelector('.chart-spinner');
        if (spinner) spinner.hidden = state !== 'loading';
        if (text) {
            text.textContent = message || (state === 'loading' ? t('metrics_loading') : '');
            text.classList.toggle('sr-only', state === 'loading');
        } else if (state === 'empty') {
            empty.textContent = message;
        }
    }
    function renderCharts() {
        const activity = document.querySelector('.grid-stack-item[gs-id="activity"] .widget-body');
        if (activity && metricResult?.activity_html) activity.innerHTML = metricResult.activity_html;
        const palette = document.documentElement.dataset.theme === 'light' ? lightColors : colors;
        document.querySelectorAll('canvas[data-metric-chart]').forEach(canvas => {
            const group = canvas.dataset.metricChart;
            const wrap = canvas.parentElement;
            const empty = wrap?.querySelector('[data-chart-empty]');
            const current = (metricResult?.series || []).filter(item => groups[group].includes(item.metric));
            const previous = (metricResult?.series_previous || []).filter(item => groups[group].includes(item.metric));
            const datasets = current.map((item, index) => ({ label: t('provider_' + item.provider) + ' · ' + t('metric_' + item.metric), data: item.points, borderColor: palette[index % palette.length], backgroundColor: palette[index % palette.length] + '18', pointRadius: item.points.length < 3 ? 2 : 0, borderWidth: 1.5, tension: 0.2, fill: false, spanGaps: false }));
            previous.forEach((item, index) => {
                datasets.push({ label: t('provider_' + item.provider) + ' · ' + t('metric_' + item.metric) + ' · ' + t('metrics_compare_series'), data: item.points, borderColor: palette[index % palette.length], backgroundColor: 'transparent', borderDash: [6, 4], pointRadius: 0, borderWidth: 1.25, tension: 0.2, fill: false, spanGaps: false });
            });
            const coverage = Object.entries(metricResult?.coverage || {}).filter(([id]) => group !== 'latency' && (group !== 'storage' || id === 'proxmox'));
            const partial = coverage.some(([, item]) => item.partial);
            const hasPoints = datasets.some(item => item.data.length);
            const compareEmpty = comparePrevious && hasPoints && current.some(item => item.points.length) && !previous.some(item => item.points.length);
            if (metricsLoading && !hasPoints) {
                setChartEmpty(wrap, empty, 'loading', t('metrics_loading'));
            } else if (hasPoints) {
                setChartEmpty(wrap, empty, 'ready', '');
            } else {
                const message = t(!ids.length ? 'dashboard_no_providers' : metricsFailed ? 'metrics_load_failed' : partial ? 'metrics_empty_partial' : metricResult && !coverage.length && group !== 'latency' ? 'metrics_unsupported' : 'metrics_empty');
                setChartEmpty(wrap, empty, 'empty', message);
            }
            const note = canvas.closest('.widget-body')?.querySelector('[data-metric-coverage]');
            if (note) {
                note.textContent = metricsLoading && !hasPoints
                    ? ''
                    : metricsFailed && hasPoints ? t('metrics_stale') : compareEmpty ? t('metrics_compare_empty') : partial ? t('metrics_partial') : t('metrics_retention');
            }
            if (!metricResult) return;
            let chart = charts.get(canvas);
            if (!chart) { chart = new Chart(canvas, { type: 'line', data: { datasets }, options: chartOptions(group) }); charts.set(canvas, chart); }
            else { chart.data.datasets = datasets; chart.options = chartOptions(group); chart.update('none'); }
        });
        const alertContainer = document.querySelector('[data-threshold-alerts]');
        if (alertContainer) {
            alertContainer.replaceChildren();
            (metricResult?.alerts || []).forEach(alert => {
                const item = document.createElement('div'); item.className = 'overview-issue threshold-alert';
                const text = document.createElement('p'); text.textContent = t('metric_threshold_alert', { provider: t('provider_' + alert.provider), metric: t('metric_' + alert.metric), value: alert.value.toFixed(1), threshold: alert.threshold });
                const link = document.createElement('a'); link.className = 'text-link'; link.href = alert.url; link.textContent = t('dashboard_open_provider', { provider: t('provider_' + alert.provider) });
                item.append(text, link); alertContainer.append(item);
            });
        }
        renderState(); times(root);
    }
    async function loadMetrics() {
        const sequence = ++metricsSequence;
        metricsLoading = true;
        renderCharts();
        try {
            const result = await api('metrics', undefined, { timeframe, compare_previous: comparePrevious ? '1' : '0' });
            if (sequence !== metricsSequence) return true;
            metricResult = result; metricsFailed = false; metricsLoading = false; renderCharts(); return true;
        }
        catch (error) {
            if (sequence !== metricsSequence) return true;
            metricsFailed = true; metricsLoading = false; renderCharts(); toast(error.message); return false;
        }
    }
    compareToggle?.addEventListener('change', async () => {
        comparePrevious = compareToggle.checked;
        try { await savePreferences({ compare_previous: comparePrevious }); await loadMetrics(); } catch (error) { toast(error.message); }
    });
    function updateInventoryStatus() {
        if (!status) return;
        const loaded = state.size;
        const timedOut = timeouts.size;
        const failedCount = failures.size;
        if (pending.size) {
            status.hidden = !ids.length;
            status.textContent = t('background_loading_partial', { loaded: String(loaded), total: String(ids.length) });
            return;
        }
        if (!timedOut && !failedCount) {
            if (lastCacheStatus && lastCacheStatus.hit_ratio != null && loaded > 0) {
                status.hidden = false;
                status.textContent = t('dashboard_cache_ratio', {
                    ratio: String(Math.round(Number(lastCacheStatus.hit_ratio) * 100)),
                    hits: String(lastCacheStatus.hits || 0),
                    misses: String(lastCacheStatus.misses || 0),
                });
                return;
            }
            status.hidden = true;
            return;
        }
        status.hidden = false;
        if (loaded > 0 && (timedOut || failedCount)) status.textContent = t(timedOut ? 'background_timeout' : 'background_partial');
        else if (timedOut) status.textContent = t('background_timeout');
        else status.textContent = t('background_failed');
    }
    async function reload(force = false) {
        if (busy || !grid.engine.nodes.length) return; busy = true; manualRefresh = force; updateRefreshStatus();
        timeouts.clear(); pending.clear();
        if (force || !state.size) { status.hidden = !ids.length; status.textContent = t('background_loading'); }
        let failed = false;
        const metricsPromise = loadMetrics();
        await Promise.all(ids.map(async id => {
            pending.add(id);
            updateInventoryStatus();
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), inventoryTimeoutMs);
            try {
                const url = new URL('/', location.origin);
                url.searchParams.set('route', 'inventory');
                url.searchParams.set('provider', id);
                if (force) url.searchParams.set('refresh', '1');
                const response = await fetch(url, { signal: controller.signal });
                if (response.status === 401) { location.assign('/'); return; }
                if (!response.ok) throw new Error(t('request_failed'));
                const result = await response.json();
                state.set(id, result);
                if (result.cache_status) lastCacheStatus = result.cache_status;
                failures.delete(id);
                timeouts.delete(id);
                renderState();
            } catch (error) {
                failed = true;
                if (error && error.name === 'AbortError') {
                    timeouts.add(id);
                    failures.delete(id);
                } else {
                    failures.add(id);
                    timeouts.delete(id);
                }
                renderState();
            } finally {
                clearTimeout(timer);
                pending.delete(id);
                updateInventoryStatus();
            }
        }));
        failed = !await metricsPromise || failed || metricsFailed || timeouts.size > 0;
        updateInventoryStatus();
        if (!status.hidden && !timeouts.size && !failures.size && failed) status.textContent = t('background_failed');
        busy = false; manualRefresh = false; updateRefreshStatus();
        document.dispatchEvent(new CustomEvent('smf:inventory-refreshed'));
    }
    const auto = document.querySelector('[data-dashboard-auto]');
    function updateRefreshStatus() {
        const key = busy && manualRefresh ? 'loading' : !preferences.auto_refresh ? 'off' : document.hidden ? 'hidden' : editing ? 'editing' : !grid.engine.nodes.length ? 'empty' : 'active';
        const indicator = document.querySelector('[data-dashboard-refresh-status]');
        indicator.dataset.refreshState = key; indicator.textContent = t('dashboard_refresh_' + key, { seconds: preferences.poll_interval });
        document.querySelector('[data-dashboard-refresh]').disabled = busy || !grid.engine.nodes.length;
    }
    function autoRefresh() {
        clearInterval(interval); const enabled = preferences.auto_refresh;
        auto.setAttribute('aria-pressed', String(enabled)); auto.ariaLabel = t(enabled ? 'dashboard_pause_refresh' : 'dashboard_enable_refresh');
        auto.textContent = enabled ? t('auto_refresh_on', { seconds: preferences.poll_interval }) : t('auto_refresh');
        if (enabled) interval = setInterval(() => { if (!document.hidden && !editing) reload(); }, preferences.poll_interval * 1000);
        updateRefreshStatus();
    }
    document.addEventListener('visibilitychange', () => { updateRefreshStatus(); if (!document.hidden && preferences.auto_refresh && !editing) reload(); });
    auto.addEventListener('click',async () => { try { await savePreferences({ auto_refresh: !preferences.auto_refresh }); autoRefresh(); } catch (error) { toast(error.message); } });
    document.querySelector('[data-dashboard-refresh]').addEventListener('click',() => reload(true));
    document.querySelectorAll('[data-range]').forEach(button => button.addEventListener('click',async () => { timeframe = button.dataset.range; document.querySelectorAll('[data-range]').forEach(item => { item.classList.toggle('selected',item === button); item.setAttribute('aria-pressed', String(item === button)); }); try { await savePreferences({timeframe}); await loadMetrics(); } catch (error) { toast(error.message); } }));
    function updateLibrary() { const select = document.querySelector('[data-widget-library]'); const used = new Set(grid.engine.nodes.map(node => node.id)); [...select.options].forEach(option => { option.disabled = used.has(option.value); }); if (used.has(select.value)) select.value = [...select.options].find(option => !option.disabled)?.value || ''; document.querySelector('[data-widget-add]').disabled = !select.value; }
    function setEditing(value) { updateLibrary(); editing = value; grid.setStatic(!value); document.querySelector('[data-widget-toolbar]').hidden = !value; document.querySelectorAll('#dashboard-grid [data-widget-remove]').forEach(button => { button.hidden = !value; }); root.classList.toggle('is-editing',value); document.querySelector('[data-widget-edit]').setAttribute('aria-pressed', String(value)); updateRefreshStatus(); }
    function layout() { return grid.save(false,false,undefined,12).map(({id,x,y,w,h}) => ({id,x,y,w,h})); }
    function add(id, position = {}) { if (grid.engine.nodes.some(node => node.id === id)) return; const template = document.querySelector('template[data-widget-template="' + id + '"]'); const element = template.content.firstElementChild.cloneNode(true); grid.el.append(element); grid.makeWidget(element,{ id,w:6,h:4,...position }); setEditing(editing); renderState(); renderCharts(); }
    function apply(items) { charts.forEach(chart => chart.destroy()); charts.clear(); grid.removeAll(); items.forEach(item => add(item.id,item)); renderState(); renderCharts(); }
    document.querySelector('[data-widget-edit]').addEventListener('click',() => { if (editing) { apply(original); setEditing(false); } else { original = layout(); setEditing(true); } });
    document.querySelector('[data-widget-add]').addEventListener('click',() => add(document.querySelector('[data-widget-library]').value));
    document.querySelector('[data-widget-reset]').addEventListener('click',() => apply(defaults));
    document.querySelector('[data-widget-cancel]').addEventListener('click',() => { apply(original); setEditing(false); });
    function confirmed() { return document.querySelector('[data-layout-confirm]')?.checked === true; }
    function refreshTemplateOptions(templates) {
        const select = document.querySelector('[data-layout-template]'); if (!select) return;
        const current = select.value;
        select.replaceChildren(Object.assign(document.createElement('option'), { value: '', textContent: t('layout_template_select') }));
        (templates || []).forEach(row => {
            const option = document.createElement('option'); option.value = row.id; option.textContent = row.name; select.append(option);
        });
        if ([...select.options].some(option => option.value === current)) select.value = current;
    }
    document.querySelector('[data-widget-save]').addEventListener('click',async () => {
        try {
            const result = await api('ui-state',{action:'layout',layout:JSON.stringify(layout()),revision:String(layoutRevision)});
            layoutRevision = result.layout_revision ?? layoutRevision + 1;
            setEditing(false); toast(t('layout_saved'));
        } catch (error) { toast(error.message); }
    });
    document.querySelector('[data-layout-template-apply]')?.addEventListener('click', async () => {
        const id = document.querySelector('[data-layout-template]')?.value;
        if (!id) return;
        if (!confirmed()) { toast(t('confirmation_required')); return; }
        try {
            const result = await api('ui-state', { action: 'layout_template_apply', id, revision: String(layoutRevision), confirm: '1' });
            layoutRevision = result.layout_revision ?? layoutRevision + 1;
            apply(result.layout || []); setEditing(false); toast(t('layout_template_applied'));
        } catch (error) { toast(error.message); }
    });
    document.querySelector('[data-layout-template-save]')?.addEventListener('click', async () => {
        const name = document.querySelector('[data-layout-template-name]')?.value?.trim() || '';
        if (!confirmed()) { toast(t('confirmation_required')); return; }
        try {
            const result = await api('ui-state', { action: 'layout_template_save', name, layout: JSON.stringify(layout()), confirm: '1' });
            refreshTemplateOptions(result.templates); toast(t('layout_template_saved'));
        } catch (error) { toast(error.message); }
    });
    document.querySelector('[data-layout-template-delete]')?.addEventListener('click', async () => {
        const id = document.querySelector('[data-layout-template]')?.value;
        if (!id) return;
        if (!confirmed()) { toast(t('confirmation_required')); return; }
        try {
            const result = await api('ui-state', { action: 'layout_template_delete', id, confirm: '1' });
            refreshTemplateOptions(result.templates); toast(t('layout_template_deleted'));
        } catch (error) { toast(error.message); }
    });
    root.addEventListener('click',event => { const button = event.target.closest('[data-widget-remove]'); if (!button || !editing) return; const element = button.closest('.grid-stack-item'); element.querySelectorAll('canvas').forEach(canvas => { charts.get(canvas)?.destroy(); charts.delete(canvas); }); grid.removeWidget(element); updateLibrary(); });
    grid.on('resizestop',() => charts.forEach(chart => chart.resize())); document.addEventListener('smf:theme',renderCharts);
    refreshTemplateOptions(JSON.parse(root.dataset.templates || '[]'));
    renderState(); autoRefresh(); reload(root.dataset.refresh === '1');
})();
