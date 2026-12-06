<?php
require_once __DIR__ . '/sys.conf.php';
define('FRAMEWORK_LOADED', true);
$databaseMode = in_array($modus_type['modus'] ?? 'api', ['mysql','database'], true);
require_once ($databaseMode ? __DIR__ . '/core/DatabaseOnlyFramework.php' : dirname(__DIR__) . '/framework.php');
require_once __DIR__ . '/auth_handler.php';
requireLogin(); Identity::requireIdentity('backend', true);
if (($_GET['option'] ?? '') === 'system' &&
    (($_GET['tab'] ?? '') === 'plugins' || ($_POST['active_tab'] ?? '') === 'plugins')) {
    header('Location: index.php?option=modules', true, 303);
    exit;
}
if (isset($_GET['heartbeat']) || in_array($_POST['action'] ?? '', ['heartbeat','extend_session'], true)) {
    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['success'=>true,'remaining'=>SessionManager::getSessionTimeRemaining(),'timeout'=>HttpSecurity::BACKEND_TIMEOUT]); exit;
}
if (($_POST['action'] ?? '') === 'logout') { Identity::logout(); header('Location: login.php', true, 303); exit; }
if (($_GET['option'] ?? '') === 'manualupdater') { require __DIR__ . '/inc/manualupdater.php'; exit; }
require_once __DIR__ . '/core/EmailTemplateManager.php';
$emailTemplateManager = EmailTemplateManager::getInstance();
$db = DatabaseManager::getInstance();
if (isset($_POST['action']) && ($_POST['core'] ?? '') === 'admin') {
    require_once __DIR__ . '/core/AdminHandler.php';
    header('Content-Type: application/json; charset=utf-8');
    $adminHandler = new AdminHandler();
    if (in_array($_POST['action'], ['refresh_all_stats', 'get_dashboard_stats', 'get_ip_inventory'], true)) {
        session_write_close();
    }
    echo HttpSecurity::encode($adminHandler->handleRequest((string) $_POST['action'], $_POST));
    exit;
}
if (($_POST['action'] ?? '') === 'email_templates') { require __DIR__ . '/inc/email-templates.php'; exit; }
require_once __DIR__ . '/module/ModuleBase.php';
$pluginManager = ModuleLoader::getInstance();
if (isset($_POST['plugin'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo HttpSecurity::encode($pluginManager->handlePluginRequest((string) $_POST['plugin'], (string) ($_POST['action'] ?? ''), $_POST)); exit;
}
if (isset($_POST['action'])) { require __DIR__ . '/handler.php'; exit; }
$serviceManager = new ServiceManager();
$session_info = getSessionInfoForJS();
$lang = LanguageManager::getInstance();
require_once __DIR__ . '/core/AdminCore.php';
$option = is_string($_GET['option'] ?? null) ? $_GET['option'] : '';
$dashboardStats = $option === '' ? AdminCore::dashboardPreview() : [];
$navigation = require __DIR__ . '/inc/dashboard-navigation.php';
$activePage = $navigation[$option] ?? $navigation[''];
if ($option === 'modules' && is_string($_GET['mod'] ?? null)) {
    $candidate = $navigation[$_GET['mod']] ?? [];
    if (($candidate['module'] ?? null) === $_GET['mod']) $activePage = $candidate;
}
if (in_array($option, ['monitor', 'portainer', 'certificates'], true) && !isset($navigation[$option])) {
    $activePage = $navigation['modules'] + ['module' => $option];
}

if ($activePage['view'] === 'module') {
    $moduleKey = $activePage['module'] ?? $_GET['mod'] ?? '';
    if ($moduleKey !== '' && (!is_string($moduleKey) || !$pluginManager->getModule($moduleKey))) {
        http_response_code(404);
    }
}

$browserConfig = ['sessionInfo'=>$session_info, 'enabledPlugins'=>array_keys($pluginManager->getEnabledPlugins()),'dashboardStats'=>$dashboardStats,'jsTranslations'=>tMultiple([

            'js_network_error', 'js_server_error', 'js_ajax_error', 'js_session_expired',
            'js_plugin_load_error', 'js_unknown_error', 'js_form_submit_error', 'js_form_success',
            'js_vm_load_error', 'js_vm_control_success', 'js_vm_control_error', 'js_no_vms_found',
            'js_website_load_error', 'js_no_websites_found', 'js_domain_load_error', 'js_no_domains_found',
            'js_no_logs_found', 'js_stats_updating', 'js_cache_clearing', 'js_connections_testing',
            'js_settings_saved', 'js_loading', 'js_processing', 'js_confirm_delete',
            'js_confirm_vm_delete', 'js_confirm_website_delete', 'js_confirm_database_delete',
            'js_confirm_email_delete', 'js_operation_successful', 'js_operation_failed',
            'js_validation_failed', 'js_access_denied', 'js_timeout_error', 'js_connection_lost',
            'js_data_load_error', 'js_data_save_error', 'js_data_update_error', 'js_data_delete_error',
            'js_please_wait', 'js_retry_later', 'js_contact_admin', 'js_debug_info',
            'js_available_plugins', 'js_session_info', 'js_not_available', 'js_admin_dashboard_initialized',
            'name', 'domain', 'status', 'actions', 'active', 'inactive', 'edit', 'delete',
           'check_for_updates', 'start_update', 'nightly_version', 'stable_version', 'yes', 'no',
           'update_available_msg', 'no_update_available', 'update_check_error', 'select_update_type_error',
           'update_successful', 'reload_page_info', 'zip_available', 'zip_not_available',
           'creating_backup', 'backup_successfully_created', 'files_backed_up', 'database_backed_up',
           'backup_failed', 'backup_error', 'backup_list_error', 'full_backup', 'files_only',
           'confirm_delete_backup', 'delete_backup_not_implemented', 'create_backup'
        ])];
?>
<!DOCTYPE html>
<html lang="<?= getCurrentLanguage() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($system_config['site_title'] ?? Config::FRONTPANEL_SITE_NAME, ENT_QUOTES, 'UTF-8') ?> – Verwaltung</title>
    
    <!-- Bootstrap CSS -->
    <link href="../public/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="../public/assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" type="text/css" href="assets/main.css">
    <link rel="stylesheet" href="assets/dashboard-shell.css?v=<?= hash_file('sha256', __DIR__ . '/assets/dashboard-shell.css') ?>">
     <!-- jQuery -->
     <script src="../public/assets/vendor/jquery/jquery.min.js"></script>
    <!-- Bootstrap JS -->
    <script src="../public/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
    <!-- ACE Editor -->
    <?php if (in_array($activePage['view'], ['email-templates'], true) || ($_GET['mod'] ?? '') === 'file-editor'): ?>
     <script src="../public/assets/vendor/ace/ace.js"></script>
     <?php endif; ?>

<script type="application/json" id="dashboard-config"><?= json_encode($browserConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script><script src="assets/dashboard-config.js"></script>
    <script src="assets/main.js"></script>
    <script src="assets/admin-core.js?v=<?= hash_file('sha256', __DIR__ . '/assets/admin-core.js') ?>"></script>
    <script src="assets/session.js"></script>
    <!-- JavaScript-Loader für inc-js Dateien -->
    <script src="assets/inc-js/inc-js-loader.js"></script>
    
    <!-- Plugin-spezifische Styles -->
    <?php foreach ($pluginManager->getAllStyles() as $style): ?>
    <link rel="stylesheet" type="text/css" href="<?= htmlspecialchars($style) ?>">
    <?php endforeach; ?>
<meta name="csrf-token" content="<?php echo HttpSecurity::csrfToken(); ?>"><script src="assets/security.js"></script></head>
<body class="framework-dashboard" data-bs-theme="dark">
    <a class="visually-hidden-focusable dashboard-skip" href="#admin-dashboard">Zum Inhalt</a>
    <?php require __DIR__ . '/inc/dashboard-sidebar.php'; ?>
    <div class="dashboard-workspace">
        <header class="dashboard-topbar">
            <button type="button" class="btn dashboard-menu" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu"
                aria-controls="sidebarMenu" aria-label="Menü öffnen"><i class="bi bi-list" aria-hidden="true"></i></button>
            <div class="dashboard-breadcrumb"><span>Verwaltung</span><strong><?= dashboardEscape($activePage['label']) ?></strong></div>
            <div class="dashboard-top-actions">
                <span class="dashboard-session" id="sessionTimer" title="Verbleibende Sitzungszeit">
                    <i class="bi bi-clock" aria-hidden="true"></i><span id="timeRemaining">--:--</span>
                </span>
                <a class="dashboard-profile" href="?option=profile">
                    <i class="bi bi-person-circle" aria-hidden="true"></i>
                    <span><?= dashboardEscape($session_info['user']['full_name'] ?: $session_info['user']['username']) ?></span>
                </a>
            </div>
        </header>
        <main class="dashboard-content" id="admin-dashboard">
            <?php
            try {
                if (in_array($activePage['view'], ['resources', 'logs'], true)) {
                    $adminCore = new AdminCore();
                }
                require __DIR__ . '/inc/' . $activePage['view'] . '.php';
            } catch (Throwable $error) {
                error_log('Dashboard view failed: ' . $activePage['view'] . ' ' . get_class($error)
                    . ' in ' . basename($error->getFile()) . ':' . $error->getLine());
                echo '<p class="alert alert-danger" role="alert">Dieser Bereich konnte nicht geladen werden.</p>';
            }
            ?>
        </main>
    </div>

    <!-- Toast für Benachrichtigungen -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="notificationToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <strong class="me-auto" id="toastTitle"><?= t('notification') ?></strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body" id="toastBody">
                <?= t('message_here') ?>
            </div>
        </div>
    </div>

   
    <script src="assets/index.js"></script>

</body>
</html>
