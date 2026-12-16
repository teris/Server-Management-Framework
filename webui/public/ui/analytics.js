/* Local, dependency-free orchestration. Chart rendering uses the bundled Chart.js. */
(() => {
  'use strict';
  const app = document.querySelector('#analytics-app');
  if (!app) return;
  const translations = JSON.parse(app.dataset.translations), sources = JSON.parse(app.dataset.sources);
  const t = key => translations[key] || key;
  const $ = selector => app.querySelector(selector);
  const make = (tag, text, cls) => {const e = document.createElement(tag); if (text !== undefined) e.textContent = text; if (cls) e.className = cls; return e;};
  const form = $('#analytics-filters'), grid = $('[data-analytics-grid]');
  let state, source, definitions, epoch = 0, loading = false, settingsId, detailId, detailStack = [''], detailIndex = 0, detailNext = null, adminState, templates = [];
  let pending = new Set(), charts = new Map(), exportTimer, detailEpoch = 0, toastDedupe = new Map();
  const notify = (text, error = false) => {const e = $('[data-analytics-notice]'); e.hidden = false; e.className = error ? 'alert error' : 'alert success'; e.textContent = text;};
  const toast = (text) => { if (window.Smf?.toast) window.Smf.toast(text); else notify(text); };
  const sourceFields = () => ({tenant_id: source.tenant_id, source_id: source.id});
  const filters = () => Object.fromEntries(['period', 'from', 'to', 'category', 'manufacturer', 'sku', 'currency'].map(k => [k, form.elements[k].value]));
  async function api(action, data = {}, signal) {
    const body = new URLSearchParams({csrf: document.body.dataset.csrf, payload: JSON.stringify({action, ...data})});
    const response = await fetch('?route=opensearch&view=analytics-api', {method: 'POST', body, signal, headers: {'Accept': 'application/json'}});
    let json; try {json = await response.json();} catch {throw new Error(t('analytics_error_provider_failed'));}
    if (!response.ok || !json.success) throw new Error(json.error || t('analytics_error_invalid'));
    return json.data;
  }
  function format(value, type = 'text', currency = source?.currency || 'EUR') {
    if (value === null || value === undefined) return '—';
    const locale = document.documentElement.lang;
    if (type === 'date') {const d = new Date(value); return Number.isNaN(d.getTime()) ? String(value) : d.toLocaleString(locale, {timeZone: source?.timezone});}
    if (type === 'money') return new Intl.NumberFormat(locale, {style: 'currency', currency}).format(value);
    if (type === 'percent') return new Intl.NumberFormat(locale, {maximumFractionDigits: 2}).format(value) + '%';
    if (type === 'integer') return new Intl.NumberFormat(locale, {maximumFractionDigits: 0}).format(value);
    return Array.isArray(value) ? value.join(', ') : String(value);
  }
  function table(result, target) {
    const wrap = make('div', undefined, 'analytics-table-wrap'), table = make('table'), head = make('thead'), tr = make('tr');
    result.columns.forEach(column => tr.append(make('th', t(column.label_key)))); head.append(tr); table.append(head);
    const body = make('tbody');
    result.rows.forEach(row => {const tr = make('tr'); result.columns.forEach(column => {const text = format(row[column.key], column.type, result.meta?.currency); const td = make('td', text); td.title = text; tr.append(td);}); body.append(tr);});
    table.append(body); wrap.append(table); target.append(wrap);
  }
  function notes(result) {
    const meta = result.meta || {}, values = [];
    if (meta.time_mode === 'current_snapshot') values.push(t('analytics_snapshot_notice'));
    if (meta.multiple_categories) values.push(t('analytics_multiple_categories'));
    if (meta.approximate) values.push(t('analytics_approximate'));
    if (meta.candidate_sample) values.push(t('analytics_candidate_sample'));
    if (meta.amount_scope === 'line_items') values.push(t('analytics_line_items'));
    if (meta.order === 'key') values.push(t('analytics_detail_order'));
    for(const warning of meta.warnings || []) values.push(t('analytics_error_' + warning));
    if (meta.amount_basis) values.push(t('analytics_basis_' + meta.amount_basis));
    if (meta.total_products !== undefined) values.push(t('analytics_total_products') + ': ' + format(meta.total_products, 'integer'));
    if (meta.duration_ms !== undefined) values.push(format(meta.duration_ms, 'integer') + ' ms');
    return values.join(' · ');
  }
  function renderResult(result, target, key, detail = false) {
    charts.get(key)?.destroy(); charts.delete(key); target.replaceChildren();
    if (result.message) {
      const box = make('div', undefined, result.rows.length || result.kpis.length ? 'muted' : 'analytics-state');
      box.append(make('strong', t('analytics_state_' + result.state)), make('span', t('analytics_error_' + result.message))); target.append(box);
    }
    if (result.kpis.length) {
      const list = make('div', undefined, 'analytics-kpis');
      const alertKeys = new Set((result.alerts || []).map(alert => alert.kpi));
      result.kpis.forEach(kpi => {
        const e = make('div', undefined, 'analytics-kpi' + (alertKeys.has(kpi.key) ? ' analytics-kpi-alert' : ''));
        e.append(make('small', t('analytics_kpi_' + kpi.key)), make('strong', format(kpi.value, kpi.format, result.meta.currency)));
        list.append(e);
      });
      target.append(list);
    }
    publishAlerts(key, result.alerts || []);
    const params = state.layout.find(item => item.id === key)?.params;
    const chartType = params?.chart || result.chart || 'table';
    if (!detail && chartType !== 'table' && (result.rows.length || result.series.length) && window.Chart) {
      const wrap = make('div', undefined, 'analytics-chart'), canvas = make('canvas'); wrap.append(canvas); target.append(wrap);
      const palette = ['#7c83fd', '#36c6b0', '#edb76b', '#e786ad', '#6bb5f1', '#b48af0'];
      let labels, datasets;
      if (result.series.length) {
        const timestamps = [...new Set(result.series.flatMap(s => s.points.map(p => p.x)))].sort((a, b) => a - b);
        labels = timestamps.map(x => format(x, 'date'));
        datasets = result.series.map((s, i) => {const points = new Map(s.points.map(p => [p.x, p.y])); const label = String(s.name).startsWith('analytics_') ? t(s.name) : (String(s.name) + ' · ' + t(s.unit === 'quantity' ? 'analytics_col_quantity' : 'analytics_col_price')); return {label, data: timestamps.map(x => points.get(x) ?? null), borderColor: palette[i % palette.length], backgroundColor: palette[i % palette.length], yAxisID: s.unit === 'quantity' ? 'quantity' : 'y', borderDash: String(s.name).includes('previous') ? [6, 4] : undefined, tension: .2};});
      } else {
        const column = result.columns.find(c => c.key === result.x_key); labels = result.rows.map(row => format(row[result.x_key], column?.type));
        datasets = (result.y_keys || []).map((key, i) => ({label: t('analytics_col_' + key), data: result.rows.map(row => row[key]), borderColor: palette[i % palette.length], backgroundColor: chartType === 'doughnut' ? palette : palette[i % palette.length], tension: .2}));
      }
      const scales = chartType === 'doughnut' ? {} : {x: {ticks: {maxTicksLimit: 7, color: '#929aaa'}, grid: {display: false}}, y: {ticks: {color: '#929aaa'}, beginAtZero: true}};
      if (datasets.some(s => s.yAxisID === 'quantity')) scales.quantity = {position: 'right', beginAtZero: true, grid: {drawOnChartArea: false}};
      charts.set(key, new Chart(canvas, {type: chartType, data: {labels, datasets}, options: {responsive: true, maintainAspectRatio: false, animation: false, plugins: {legend: {display: chartType === 'doughnut' || datasets.length > 1, labels: {color: '#929aaa', boxWidth: 10}}}, scales}}));
    } else if (result.columns.length) table(result, target);
    if (!result.rows.length && !result.kpis.length && !result.series.length && !result.message) target.append(make('p', t('analytics_error_no_data'), 'analytics-state'));
  }
  function buildGrid() {
    charts.forEach(chart => chart.destroy()); charts.clear(); grid.replaceChildren();
    for (const item of state.layout.filter(item => item.enabled)) {
      const article = make('article', undefined, 'analytics-widget'); article.dataset.widget = item.id; article.dataset.width = item.width;
      const header = make('header'), title = make('h2', t(definitions[item.id].title_key)), actions = make('div', undefined, 'actions');
      for (const [mode, glyph] of [['settings', '⚙'], ['detail', '↗']]) {
        const button = make('button', glyph, 'icon-button'); button.type = 'button'; button.title = button.ariaLabel = t('analytics_' + mode); button.dataset[mode] = item.id;
        button.addEventListener('click', () => mode === 'settings' ? openSettings(item.id) : openDetail(item.id)); actions.append(button);
      }
      header.append(title, actions); article.append(header, make('div', t('analytics_loading'), 'analytics-widget-body'), make('div', undefined, 'analytics-footnote')); grid.append(article);
    }
    if (!grid.children.length) grid.append(make('p', t('analytics_no_widgets'), 'panel analytics-empty'));
  }
  async function refresh() {
    if (!state || loading || document.hidden) return;
    loading = true; const version = epoch, queue = [...state.layout.filter(item => item.enabled)], currentFilters = filters();
    async function worker() {
      while (queue.length && version === epoch) {
        const item = queue.shift(), article = [...grid.children].find(e => e.dataset.widget === item.id); if (!article) continue;
        const abort = new AbortController(); pending.add(abort); article.dataset.loading = 'true';
        try {
          const result = await api('widget', {...sourceFields(), widget: item.id, parameters: item.params, filters: currentFilters}, abort.signal);
          if (version === epoch) {renderResult(result, article.querySelector('.analytics-widget-body'), item.id); article.querySelector('.analytics-footnote').textContent = notes(result) + alertNote(result.alerts || []);}
        } catch (error) {if (version === epoch && error.name !== 'AbortError') {charts.get(item.id)?.destroy(); charts.delete(item.id); article.querySelector('.analytics-footnote').textContent = ''; article.querySelector('.analytics-widget-body').replaceChildren(make('p', error.message, 'analytics-state analytics-error'));}}
        finally {pending.delete(abort); article.dataset.loading = 'false';}
      }
    }
    await Promise.all([worker(), worker(), worker()]); if (version === epoch) loading = false;
  }
  function cancel() {epoch++; pending.forEach(abort => abort.abort()); pending.clear(); loading = false;}
  function alertNote(alerts) {
    if (!alerts.length) return '';
    return ' · ' + t('analytics_kpi_alert_active') + ': ' + alerts.map(alert => t('analytics_kpi_' + alert.kpi)).join(', ');
  }
  function publishAlerts(widgetId, alerts) {
    const now = Date.now();
    alerts.forEach(alert => {
      const key = [source?.tenant_id, source?.id, widgetId, alert.kpi, alert.op, alert.threshold].join(':');
      const previous = toastDedupe.get(key) || 0;
      if (now - previous < 60000) return;
      toastDedupe.set(key, now);
      toast(t('analytics_kpi_alert_toast').replace('{kpi}', t('analytics_kpi_' + alert.kpi)).replace('{value}', format(alert.value, alert.format)).replace('{op}', t('analytics_option_' + alert.op)).replace('{threshold}', format(alert.threshold, alert.format)));
    });
  }
  function refreshTemplateOptions(rows) {
    templates = rows || [];
    const select = $('[data-layout-template]'); if (!select) return;
    select.replaceChildren(Object.assign(document.createElement('option'), { value: '', textContent: t('analytics_template_select') }));
    templates.forEach(row => {
      const option = document.createElement('option'); option.value = row.id; option.textContent = row.name; select.append(option);
    });
  }
  async function refreshExports() {
    const panel = $('[data-exports-panel]'); if (!panel || !source) return;
    try {
      const data = await api('export_list', sourceFields());
      panel.hidden = false;
      const worker = data.worker || {};
      $('[data-exports-worker]').textContent = t('analytics_exports_worker_hint')
        .replace('{active}', String(data.active || 0))
        .replace('{limit}', String(data.limit || 3))
        .replace('{timer}', worker.timer_unit || 'smf-analytics-export.timer')
        .replace('{cli}', worker.cli || 'php webui/bin/analytics-export.php');
      const list = $('[data-exports-list]'); list.replaceChildren();
      if (!(data.jobs || []).length) { list.append(make('p', t('analytics_exports_empty'), 'muted')); return; }
      data.jobs.forEach(job => {
        const row = make('div', undefined, 'analytics-export-row analytics-export-' + job.state);
        row.append(make('span', t('analytics_export_' + job.state), 'state'));
        row.append(make('span', (definitions?.[job.widget_id]?.title_key ? t(definitions[job.widget_id].title_key) : job.widget_id) + ' · ' + format(job.rows_written, 'integer') + ' ' + t('analytics_rows')));
        if (job.error) row.append(make('span', t('analytics_export_error_prefix') + ' ' + t('analytics_error_' + job.error), 'analytics-export-error'));
        if (job.state === 'ready') {
          const link = make('a', t('analytics_download')); link.href = '?route=opensearch&view=analytics-export&id=' + job.id; row.append(link);
        }
        list.append(row);
      });
    } catch (error) { panel.hidden = false; $('[data-exports-worker]').textContent = error.message; }
  }
  async function loadSource() {
    cancel(); detailEpoch++; app.querySelectorAll('dialog[open]').forEach(dialog => dialog.close()); state = null; grid.replaceChildren(); toastDedupe.clear();
    const [tenant_id, source_id] = form.elements.source.value.split('/'), version = epoch;
    if (!tenant_id || !source_id) { $('[data-analytics-empty]').hidden = false; $('[data-exports-panel]').hidden = true; return; }
    try {
      const data = await api('bootstrap', {tenant_id, source_id}); if (version !== epoch) return;
      source = data.source; state = data.state; definitions = data.definitions; refreshTemplateOptions(data.templates || []);
      Object.entries(state.filters).forEach(([key, value]) => {if (form.elements[key]) form.elements[key].value = value;});
      form.elements.currency.value ||= source.currency; updateDates();
      $('[data-analytics-context]').textContent = [source.name, source.timezone, t('analytics_scope_enforced')].join(' · ');
      $('[data-analytics-empty]').hidden = true; buildGrid(); refresh(); refreshExports();
    } catch (error) {notify(error.message, true);}
  }
  async function saveState(layout = state.layout) {
    const version = epoch; const saved = await api('state_save', {...sourceFields(), revision: state.revision, layout, filters: filters()});
    if(version!==epoch) throw new Error(t('analytics_error_conflict')); state = saved; notify(t('analytics_saved')); return saved;
  }
  function updateDates() {app.querySelectorAll('[data-custom-date]').forEach(e => {const custom = form.elements.period.value === 'custom'; e.hidden = !custom; e.querySelector('input').required = custom;});}
  form.elements.period.addEventListener('change', updateDates);
  form.elements.source.addEventListener('change', loadSource);
  form.addEventListener('submit', async event => {event.preventDefault(); if (!state) return; try {cancel(); await saveState(); refresh();} catch (error) {notify(error.message, true);}});
  app.querySelectorAll('[data-dialog-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));
  const manager = $('#analytics-manager'); let draft;
  function managerRows() {
    const list = $('[data-manager-items]'); list.replaceChildren();
    draft.forEach((item, index) => {
      const row = make('div', undefined, 'analytics-manager-row'); row.draggable = true; row.dataset.id = item.id;
      const label = make('label'), input = make('input'); input.type = 'checkbox'; input.checked = item.enabled; input.addEventListener('change', () => item.enabled = input.checked); label.append(input, make('span', t(definitions[item.id].title_key))); row.append(label);
      const select = make('select'); select.ariaLabel = t('analytics_width'); [4, 6, 12].forEach(width => {const option = make('option', t('analytics_width_' + width)); option.value = width; option.selected = width === item.width; select.append(option);}); select.addEventListener('change', () => item.width = Number(select.value)); row.append(select);
      [-1, 1].forEach(direction => {const button = make('button', direction < 0 ? '↑' : '↓', 'secondary'); button.type = 'button'; button.ariaLabel = t(direction < 0 ? 'analytics_move_up' : 'analytics_move_down'); button.disabled = index + direction < 0 || index + direction >= draft.length; button.addEventListener('click', () => {const [entry] = draft.splice(index, 1); draft.splice(index + direction, 0, entry); managerRows();}); row.append(button);});
      row.addEventListener('dragstart', event => event.dataTransfer.setData('text/plain', item.id)); row.addEventListener('dragover', event => event.preventDefault());
      row.addEventListener('drop', event => {event.preventDefault(); const from = draft.findIndex(entry => entry.id === event.dataTransfer.getData('text/plain')); if (from < 0) return; const [entry] = draft.splice(from, 1); draft.splice(index, 0, entry); managerRows();}); list.append(row);
    });
  }
  $('[data-analytics-customize]').addEventListener('click', () => {if (!state) return; draft = structuredClone(state.layout); managerRows(); manager.showModal();});
  $('[data-manager-save]').addEventListener('click', async () => {try {draft.forEach((item, index) => item.position = index); cancel(); await saveState(draft); manager.close(); buildGrid(); refresh();} catch (error) {notify(error.message, true);}});
  function templateConfirm() { return $('[data-layout-template-confirm]')?.checked === true; }
  $('[data-layout-template-save]')?.addEventListener('click', async () => {
    if (!state || !templateConfirm()) { notify(t('analytics_error_confirmation'), true); return; }
    try {
      draft.forEach((item, index) => item.position = index);
      const result = await api('layout_template_save', {...sourceFields(), name: $('[data-layout-template-name]').value, layout: draft, confirm: true});
      refreshTemplateOptions(result.templates); notify(t('analytics_template_saved'));
    } catch (error) { notify(error.message, true); }
  });
  $('[data-layout-template-delete]')?.addEventListener('click', async () => {
    const id = $('[data-layout-template]')?.value; if (!id) return;
    if (!templateConfirm()) { notify(t('analytics_error_confirmation'), true); return; }
    try {
      const result = await api('layout_template_delete', {...sourceFields(), id, confirm: true});
      refreshTemplateOptions(result.templates); notify(t('analytics_template_deleted'));
    } catch (error) { notify(error.message, true); }
  });
  $('[data-layout-template-apply]')?.addEventListener('click', async () => {
    const id = $('[data-layout-template]')?.value; if (!id || !state) return;
    if (!templateConfirm()) { notify(t('analytics_error_confirmation'), true); return; }
    try {
      const result = await api('layout_template_apply', {...sourceFields(), id, revision: state.revision, confirm: true});
      state = result.state; refreshTemplateOptions(result.templates); draft = structuredClone(state.layout); managerRows();
      cancel(); buildGrid(); refresh(); notify(t('analytics_template_applied'));
    } catch (error) { notify(error.message, true); }
  });
  $('[data-exports-refresh]')?.addEventListener('click', () => { refreshExports(); });
  function openSettings(id) {
    settingsId = id; const item = state.layout.find(item => item.id === id), fields = $('[data-settings-fields]'); fields.replaceChildren(); $('[data-settings-title]').textContent = t(definitions[id].title_key);
    const kpiChoices = {order_kpis: ['', 'revenue', 'order_count', 'aov'], search_kpis: ['', 'search_count', 'search_conversion']};
    for (const [key, value] of Object.entries(item.params)) {
      if (key === 'chart' && id.endsWith('_kpis')) continue;
      const label = make('label', t('analytics_param_' + key)); let input;
      let choices = {chart: ['bar', 'line', 'table', 'doughnut'], limit: [10, 25, 50, 100], interval: ['day', 'week'], sort: ['quantity', 'revenue'], group_by: ['category', 'manufacturer'], alert_op: ['gte', 'lte']}[key];
      if (key === 'alert_kpi') choices = kpiChoices[id] || [''];
      if (choices) {input = make('select'); choices.forEach(choice => {const option = make('option', choice === '' ? t('analytics_option_none') : (typeof choice === 'number' ? String(choice) : (key === 'alert_kpi' ? t('analytics_kpi_' + choice) : t('analytics_option_' + choice)))); option.value = choice; option.selected = choice === value; input.append(option);});}
      else {input = make('input'); input.type = typeof value === 'boolean' ? 'checkbox' : typeof value === 'number' ? 'number' : 'text'; if (input.type === 'checkbox') input.checked = value; else input.value = value; if (input.type === 'number') {input.min = 0; input.max = key === 'alert_value' ? 1000000000000 : 100000; input.step = key === 'alert_value' ? 'any' : '1';} else input.maxLength = 500;}
      input.name = key; label.append(input); fields.append(label);
    }
    $('#analytics-settings').showModal();
  }
  $('[data-settings-form]').addEventListener('submit', async event => {
    event.preventDefault(); const layout = structuredClone(state.layout), item = layout.find(item => item.id === settingsId);
    for (const input of $('[data-settings-fields]').querySelectorAll('input,select')) item.params[input.name] = input.type === 'checkbox' ? input.checked : typeof item.params[input.name] === 'number' ? Number(input.value) : input.value;
    try {cancel(); await saveState(layout); $('#analytics-settings').close(); buildGrid(); refresh();} catch (error) {notify(error.message, true);}
  });
  async function loadDetail() {
    const version = ++detailEpoch, id = detailId; $('[data-detail-table]').textContent = t('analytics_loading'); $('[data-detail-next]').disabled = true;
    try {
      const request = {...sourceFields(), widget: id, parameters: state.layout.find(item => item.id === id).params, filters: filters(), search: $('[data-detail-search]').value};
      let result = await api('detail', {...request, cursor: detailStack[detailIndex]});
      // Aggregate labels are resolved after grouping. Search must continue over
      // empty matching pages, rather than suggesting the first page is the dataset.
      while (request.search && !result.rows.length && result.next && version === detailEpoch) {
        result = await api('detail', {...request, cursor: result.next});
      }
      if (version !== detailEpoch) return; renderResult(result, $('[data-detail-table]'), 'detail', true); $('[data-detail-note]').textContent = notes(result); detailNext = result.next;
      $('[data-detail-next]').disabled = !detailNext; $('[data-detail-prev]').disabled = detailIndex === 0; $('[data-detail-page]').textContent = t('analytics_page') + ' ' + (detailIndex + 1);
      $('[data-export-create]').disabled = !['analyst', 'manager'].includes(source.member_role) || !result.columns.length || ['partial', 'configuration'].includes(result.state);
    } catch (error) {if (version === detailEpoch) $('[data-detail-table]').textContent = error.message;}
  }
  function resetExportStatus() {
    const panel = $('[data-export-panel]'), status = $('[data-export-status]'), error = $('[data-export-error]');
    panel.hidden = true; panel.className = 'analytics-export-status'; status.textContent = ''; error.hidden = true; error.textContent = '';
    $('[data-export-download]').hidden = true;
  }
  function showExportStatus(state, rows, reason) {
    const panel = $('[data-export-panel]'), status = $('[data-export-status]'), error = $('[data-export-error]');
    panel.hidden = false;
    panel.className = 'analytics-export-status analytics-export-' + state;
    status.textContent = t('analytics_export_' + state) + ' · ' + format(rows, 'integer') + ' ' + t('analytics_rows');
    if (reason && ['failed', 'expired'].includes(state)) {
      error.hidden = false;
      error.textContent = t('analytics_export_error_prefix') + ' ' + t('analytics_error_' + reason);
    } else {error.hidden = true; error.textContent = '';}
  }
  function openDetail(id) {clearTimeout(exportTimer); detailId = id; detailStack = ['']; detailIndex = 0; $('[data-detail-title]').textContent = t(definitions[id].title_key); $('[data-detail-search]').value = ''; resetExportStatus(); $('#analytics-detail').showModal(); loadDetail();}
  $('[data-detail-next]').addEventListener('click', () => {if (detailNext) {detailStack[++detailIndex] = detailNext; loadDetail();}});
  $('[data-detail-prev]').addEventListener('click', () => {if (detailIndex) {detailIndex--; loadDetail();}});
  let searchTimer; $('[data-detail-search]').addEventListener('input', () => {clearTimeout(searchTimer); searchTimer = setTimeout(() => {detailStack = ['']; detailIndex = 0; loadDetail();}, 350);});
  $('#analytics-detail').addEventListener('close', () => {detailEpoch++; clearTimeout(exportTimer);});
  $('[data-export-create]').addEventListener('click', async () => {
    const button = $('[data-export-create]'); button.disabled = true; resetExportStatus();
    try {
      const job = await api('export_create', {...sourceFields(), widget: detailId, parameters: state.layout.find(item => item.id === detailId).params, filters: filters(), search: $('[data-detail-search]').value});
      async function poll() {
        try {
          const status = await api('export_status', {id: job.id});
          showExportStatus(status.state, status.rows_written, status.error);
          if (status.state === 'ready') {const link = $('[data-export-download]'); link.href = '?route=opensearch&view=analytics-export&id=' + status.id; link.hidden = false; button.disabled = false;}
          else if (['queued', 'running'].includes(status.state)) {$('[data-export-download]').hidden = true; exportTimer = setTimeout(poll, 2000);}
          else {$('[data-export-download]').hidden = true; button.disabled = false;}
        } catch (error) {showExportStatus('failed', 0, 'export_failed'); $('[data-export-status]').textContent = error.message; button.disabled = false;}
      }
      poll();
    } catch (error) {showExportStatus('failed', 0, 'export_failed'); $('[data-export-status]').textContent = error.message; button.disabled = false;}
  });
  function updateAdmin(data) {
    adminState = data; const select = $('[data-source-editor-select]'); select.replaceChildren(); data.sources.forEach((source, i) => {const option = make('option', source.tenant_id + '/' + source.id); option.value = i; select.append(option);});
    const list = $('[data-member-list]'); list.replaceChildren(); data.memberships.forEach(member => list.append(make('p', [member.tenant_id, member.username, t('analytics_role_' + member.role)].join(' · '))));
  }
  function newSource() {
    const [type, system] = Object.entries(adminState.catalog)[0];
    $('[data-source-json]').value = JSON.stringify({tenant_id: 'main', tenant_name: 'SMF', id: 'shopware-main', name: 'Shopware 6', system_type: type, enabled: true, revision: 0, config: system.source_defaults}, null, 2);
  }
  app.querySelectorAll('[data-analytics-sources]').forEach(button => button.addEventListener('click', async () => {try {updateAdmin(await api('admin_state')); newSource(); $('#analytics-sources').showModal();} catch (error) {notify(error.message, true);}}));
  $('[data-source-new]')?.addEventListener('click', newSource);
  $('[data-source-load]')?.addEventListener('click', () => {const s = adminState.sources[Number($('[data-source-editor-select]').value)]; if (!s) return; $('[data-source-json]').value = JSON.stringify({tenant_id: s.tenant_id, tenant_name: adminState.tenants.find(t => t.id === s.tenant_id)?.name, id: s.id, name: s.name, system_type: s.system_type, enabled: Boolean(Number(s.enabled)), revision: Number(s.revision), config: JSON.parse(s.config_json)}, null, 2);});
  $('[data-source-editor]')?.addEventListener('submit', async event => {event.preventDefault(); try {const source = JSON.parse($('[data-source-json]').value); updateAdmin(await api('source_save', {source, confirm: event.target.elements.confirm.checked})); event.target.reset(); notify(t('analytics_saved')); location.reload();} catch (error) {notify(error.message, true);}});
  $('[data-member-editor]')?.addEventListener('submit', async event => {event.preventDefault(); try {const values = Object.fromEntries(new FormData(event.target)); updateAdmin(await api('membership_save', {...values, confirm: event.target.elements.confirm.checked})); notify(t('analytics_saved'));} catch (error) {notify(error.message, true);}});
  setInterval(() => {if (form.elements.auto.checked && !app.querySelector('dialog[open]')) refresh();}, 5000);
  if (!sources.some(s => Number(s.enabled))) $('[data-analytics-empty]').hidden = false; else loadSource();
})();
