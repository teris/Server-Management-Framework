/**
 * Admin Dashboard Core JavaScript
 */

async function requestDashboardAdmin(action, data = {}) {
    const body = new URLSearchParams({ ...data, action, core: 'admin' });
    const response = await fetch('index.php', { method: 'POST', body });
    if (response.status === 401) {
        location.assign('login.php');
        throw new Error('Die Sitzung ist abgelaufen.');
    }
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Die Anfrage ist fehlgeschlagen.');
    return result;
}

// Admin Section Management
function showAdminSection(section, element) {
    // Hide all sections
    document.querySelectorAll('.admin-section').forEach(sec => {
        sec.classList.add('hidden');
    });
    
    // Deactivate all tabs
    element.parentNode.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Show selected section
    const sectionEl = document.getElementById('admin-' + section);
    if (sectionEl) {
        sectionEl.classList.remove('hidden');
        element.classList.add('active');
        
        // Load data if needed
        if (section === 'resources' && !window.resourcesLoaded) {
            loadResource('vms');
            window.resourcesLoaded = true;
        } else if (section === 'logs' && !window.logsLoaded) {
            loadLogs();
            window.logsLoaded = true;
        }
    }
}

// Resource Tab Management
function showResourceTab(resource, element) {
    // Hide all resource panels
    document.querySelectorAll('.resource-panel').forEach(panel => {
        panel.classList.add('hidden');
    });
    
    // Deactivate all resource tabs
    element.parentNode.querySelectorAll('.resource-tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Show selected resource
    const panelEl = document.getElementById('resource-' + resource);
    if (panelEl) {
        panelEl.classList.remove('hidden');
        element.classList.add('active');
        
        // Load data if not already loaded
        const contentEl = document.getElementById(resource + '-content');
        if (contentEl && contentEl.querySelector('.loading')) {
            loadResource(resource);
        }
    }
}

// Resource Loading
async function loadResource(type) {
    const contentEl = document.getElementById(type + '-content');
    if (!contentEl) return;
    
    contentEl.innerHTML = '<div class="loading">Lade ' + type + '...</div>';
    
    try {
        const result = await requestDashboardAdmin('get_resources', { type: type });
        
        if (result.success) {
            contentEl.innerHTML = result.data.html || '<div class="no-data">Keine Daten</div>';
            
            // Update count in stats
            const countEl = document.getElementById(type + '-count');
            if (countEl && result.data.data) {
                countEl.textContent = result.data.data.length;
            }
        } else {
            contentEl.innerHTML = '<div class="error">Fehler: ' + result.error + '</div>';
        }
    } catch (error) {
        contentEl.innerHTML = '<div class="error">Netzwerkfehler: ' + error.message + '</div>';
    }
}

// Filter Resources
function filterResource(type, searchValue) {
    const contentEl = document.getElementById(type + '-content');
    if (!contentEl) return;
    
    const table = contentEl.querySelector('table');
    if (!table) return;
    
    const rows = table.querySelectorAll('tbody tr');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        if (text.includes(searchValue.toLowerCase())) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

let statisticsInFlight = false;
async function refreshAllStats(quiet = false) {
    const cards = [...document.querySelectorAll('[data-stat]')].filter(card => card.dataset.stat !== 'storage');
    if (statisticsInFlight || cards.length === 0) return;
    statisticsInFlight = true;
    const update = async card => {
        const key = card.dataset.stat;
        const status = card.querySelector('.stat-status');
        try {
            const result = await requestDashboardAdmin(quiet ? 'get_dashboard_stats' : 'refresh_all_stats', { stat: key });
            const stat = result.data?.[key];
            if (!result.success || !stat) throw new Error('Daten nicht verfügbar');
            document.getElementById(key + '-count').textContent = stat.count;
            status.textContent = stat.status_text;
            status.className = 'stat-status ' + stat.status;
            return stat.status !== 'error';
        } catch {
            status.textContent = 'Abruf fehlgeschlagen';
            status.className = 'stat-status error';
            return false;
        }
    };
    const results = await Promise.all(cards.map(update));
    statisticsInFlight = false;
    if (!quiet) {
        const ok = results.every(Boolean);
        showNotification(ok ? 'Kennzahlen aktualisiert' : 'Einige Kennzahlen sind derzeit nicht verfügbar.', ok ? 'success' : 'warning');
    }
}

function openPlugin(pluginKey) {
    window.location.assign('?option=modules&mod=' + encodeURIComponent(pluginKey));
}

function closePlugin() {
    window.location.assign('index.php');
}

async function togglePlugin(pluginKey, enable) {
    const result = await requestDashboardAdmin('toggle_plugin', {
        plugin_key: pluginKey,
        enabled: enable ? '1' : '0',
    });
    if (!result.success) throw new Error(result.error || 'Modulstatus konnte nicht gespeichert werden.');
    location.reload();
}

document.addEventListener('change', async event => {
    const control = event.target;
    if (!control.matches('[data-module-toggle]')) return;
    control.disabled = true;
    try {
        await togglePlugin(control.dataset.moduleToggle, control.checked);
    } catch (error) {
        control.checked = !control.checked;
        control.disabled = false;
        showNotification(error.message, 'error');
    }
});

// Activity Logs
async function loadLogs() {
    const contentEl = document.getElementById('logs-content');
    if (!contentEl) return;
    
    contentEl.innerHTML = '<div class="loading">Lade Logs...</div>';
    
    try {
        const filters = {
            level: document.getElementById('log-level').value,
            date: document.getElementById('log-date').value
        };
        
        const result = await requestDashboardAdmin('get_activity_logs', filters);
        
        if (result.success) {
            contentEl.innerHTML = result.data.html || '<div class="no-data">Keine Logs gefunden</div>';
        } else {
            contentEl.innerHTML = '<div class="error">Fehler: ' + result.error + '</div>';
        }
    } catch (error) {
        contentEl.innerHTML = '<div class="error">Netzwerkfehler: ' + error.message + '</div>';
    }
}

function filterLogs() {
    loadLogs();
}

// Settings
async function saveSettings() {
    const settings = {};
    
    // Collect all checkbox settings
    document.querySelectorAll('.setting-group input[type="checkbox"]').forEach(checkbox => {
        settings[checkbox.id] = checkbox.checked;
    });
    
    try {
        const result = await requestDashboardAdmin('save_settings', settings);
        
        if (result.success) {
            showNotification('Einstellungen gespeichert', 'success');
            
            // Apply some settings immediately
            if (settings.debug_mode !== undefined) {
                SystemConfig.debug = settings.debug_mode;
            }
        } else {
            showNotification('Fehler: ' + result.error, 'error');
        }
    } catch (error) {
        showNotification('Netzwerkfehler', 'error');
    }
}

// Notifications
function showNotification(message, type = 'info') {
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.textContent = message;
    
    // Add to body
    document.body.appendChild(notification);
    
    // Animate in
    setTimeout(() => notification.classList.add('show'), 10);
    
    // Remove after 5 seconds
    setTimeout(() => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 300);
    }, 5000);
}

document.addEventListener('DOMContentLoaded', function() {
    if (!document.querySelector('[data-stat]')) return;
    refreshAllStats(true);
    if (window.dashboardConfig?.refresh_interval) {
        setInterval(() => {
            if (!document.hidden) refreshAllStats(true);
        }, Math.max(30, window.dashboardConfig.refresh_interval) * 1000);
    }
});

// Legacy support for old function calls
window.loadResource = loadResource;
window.loadVMData = function() { loadResource('vms'); };
window.loadWebsiteData = function() { loadResource('websites'); };
window.loadDatabaseData = function() { loadResource('databases'); };
window.loadEmailData = function() { loadResource('emails'); };
window.loadDomainData = function() { loadResource('domains'); };
window.loadVirtualMacs = function() { loadResource('virtualmacs'); }
window.loadVPSList = function() { loadResource('vps'); }
window.loadActivityLog = function() { loadLogs(); }