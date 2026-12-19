<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Throwable;
use function Smf\WebUi\Core\t;

/**
 * HTTP front controller extracted from webui/public/index.php.
 * Behavior must match the previous monolithic entrypoint.
 */
final class FrontController
{
    public static function run(string $project): void
    {
        $webui = $project . '/webui';
        $public = $webui . '/public';
        umask(0077);
        ini_set('display_errors', '0');
        RequestContext::bindHeader();
        header('Content-Type: text/html; charset=UTF-8');
        $cspNonce = base64_encode(random_bytes(18));
        SecurityHeaders::apply($cspNonce);
        Session::start();
        $language = LanguageManager::getInstance();
        $language->setLanguage($_SESSION['language'] ?? (getenv('SMF_WEBUI_LANGUAGE') ?: 'de'));
        $state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
        try {
            $database = DatabaseManager::fromEnvironment($state);
            $database->ping();
            $database->migrate($project);
            ActionPolicy::bind($database);
        } catch (Throwable) {
            http_response_code(500);
            echo View::t('database_unavailable');
            exit;
        }
        $usersPath = getenv('SMF_WEBUI_USERS_FILE') ?: $project . '/config/webui-users.json';
        $auth = Auth::fromFile($usersPath, $state);
        $apiToken = null;
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (is_string($authorization) && preg_match('/^Bearer\s+(\S+)/i', $authorization, $bearerMatch) === 1) {
            $apiToken = (new ApiTokenStore($database))->authenticate(
                $bearerMatch[1],
                is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null
            );
            if ($apiToken !== null && !$auth->bindApiUser($apiToken['username'])) {
                $apiToken = null;
            }
        }
        $sessions = new SessionStore($database);
        try {
            if (!$auth->isApiTokenAuth() && $auth->role() !== null && !$sessions->resume($auth)) {
                $auth->logout();
                $_SESSION['notice'] = 'session_ended_notice';
            }
        } catch (Throwable) {
            http_response_code(500); echo View::t('database_unavailable'); exit;
        }
        $userStore = new UserStore($usersPath);
        $account = $auth->role() === null ? null : $userStore->get($auth->username());
        $uiPreferences=$auth->role()===null?['theme'=>'dark','sidebar_collapsed'=>false,'nav_collapsed'=>[],'instance_labels'=>[]]:UiState::preferences($database,$auth->username());
        InstanceLabel::bindPreferences($uiPreferences);
        if ($auth->role() !== null && !isset($_SESSION['language'])) {
            $language->setLanguage($database->setting('language:' . $auth->username(), 'de'));
        }
        $config = new ConfigManager(getenv('SMF_PROVIDERS_CONFIG') ?: $project . '/config/providers.json', $project . '/config/providers.example.json');
        $routeId = $_GET['route'] ?? '';
        if (!is_string($routeId)) {
            $routeId = '';
        }
        if (UiAssets::dispatchBundle($routeId, $public)) {
            return;
        }
        if (PublicApi::isApiRoute($routeId)) {
            if (is_string($authorization) && str_starts_with(strtolower($authorization), 'bearer ') && $apiToken === null) {
                JsonApi::fail('login_required', 401);
            }
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if ($method === 'OPTIONS' && str_contains(PublicApi::path($routeId), 'status/public')) {
                header('Access-Control-Allow-Origin: *');
                header('Access-Control-Allow-Methods: GET, OPTIONS');
                header('Access-Control-Allow-Headers: Content-Type');
                header('Access-Control-Max-Age: 600');
                http_response_code(204);
                exit;
            }
            $csrfOk = $method === 'GET' || Csrf::valid($_POST['csrf'] ?? null)
                || Csrf::valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
            PublicApi::dispatch(
                PublicApi::path($routeId),
                $method,
                $auth,
                $apiToken,
                $database,
                $config,
                $project,
                $state,
                $csrfOk
            );
        }
        if (in_array($routeId, ['status', 'status-embed'], true)) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                http_response_code(405);
                header('Allow: GET');
                echo 'method_unavailable';
                exit;
            }
            StatusPublicController::render($routeId, $database);
        }
        if (in_array($routeId, ['ticket-public', 'ticket-access'], true)) {
            require_once $webui . '/src/Modules/tickets/TicketsStore.php';
            require_once $webui . '/src/Modules/tickets/TicketsPublicController.php';
            $ticketSubmitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
            \Smf\WebUi\Modules\Tickets\TicketsPublicController::render($routeId, $database, $ticketSubmitted);
        }
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $problem = null;
        $oidcErrorPage = false;
        $notice = $_SESSION['notice'] ?? null;
        unset($_SESSION['notice']);
        if (!is_string($routeId)) {
            $routeId = '';
            http_response_code(400);
            $problem = t('request_failed');
        } elseif (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)) {
            http_response_code(405);
            header('Allow: GET, POST');
            $problem = t('method_unavailable');
        } elseif ($submitted && !Csrf::valid($_POST['csrf'] ?? null)) {
            http_response_code(403);
            $problem = t('csrf_failed');
        }
        if ($problem === null && $submitted && in_array($routeId, ['language', 'settings'], true) && ($_POST['action'] ?? '') === 'language') {
            $selected = $_POST['language'] ?? '';
            if (is_string($selected) && $language->setLanguage($selected)) {
                $_SESSION['language'] = $selected;
                if ($auth->role() !== null) {
                    $database->saveSetting('language:' . $auth->username(), $selected);
                }
                header('Location: ' . ($routeId === 'settings' ? '?route=settings&tab=general' : '/'), true, 303);
                exit;
            }
            http_response_code(400);
            $problem = t('validation_failed');
        }
        if ($problem === null) {
            $authFlow = AuthHttpFlow::handle($routeId, $submitted, $auth, $database, $sessions, $userStore, $language, $usersPath, $state);
            if ($authFlow !== null) {
                $problem = $authFlow['problem'];
                $oidcErrorPage = $authFlow['oidcErrorPage'];
            }
        }
        if ($routeId === 'health' || $routeId === 'metrics-prom') {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                http_response_code(405);
                header('Allow: GET');
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => t('method_unavailable')], JSON_THROW_ON_ERROR);
                exit;
            }
            if (!WebUiHealth::isLocalRequest()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => t($routeId === 'metrics-prom' ? 'metrics_prom_local_only' : 'health_local_only')], JSON_THROW_ON_ERROR);
                exit;
            }
            // Configure read-cache metadata only; do not load provider SDKs or UI state.
            ReadCache::configure($state, hash('sha256', $config->contents()));
            if ($routeId === 'metrics-prom') {
                header('Content-Type: text/plain; version=0.0.4; charset=UTF-8');
                header('Cache-Control: no-store');
                echo PrometheusMetrics::render($database, $project);
                RequestContext::log('metrics_prom', ['route' => 'metrics-prom']);
                exit;
            }
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            $health = WebUiHealth::local($database, $project);
            if (!$health['success']) {
                http_response_code(503);
            }
            RequestContext::log('health', [
                'ok' => ($health['success'] ?? false) === true,
                'database' => $health['data']['database'] ?? null,
            ]);
            echo json_encode($health, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        if ($routeId === 'config' && ($_GET['download'] ?? '') === '1') {
            if ($auth->role() !== 'admin') { http_response_code(403); echo View::t('action_forbidden'); exit; }
            if (!$submitted) { http_response_code(405); header('Allow: POST'); echo View::t('method_unavailable'); exit; }
            if ($problem !== null) { echo View::escape($problem); exit; }
            try { ActionPolicy::confirmation(); $download=$config->redacted(); }
            catch (Throwable $exception) { http_response_code(400); echo View::escape(View::error($exception)); exit; }
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="smf-providers-redacted.json"');
            echo $download; exit;
        }
        $modules = $providers = $configErrors = [];
        $useClassicDashboard = false;
        $catalog = json_decode(file_get_contents($project . '/sdk/spec/operations.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($auth->role() !== null) {
            ['registry' => $registry, 'modules' => $modules, 'providers' => $providers, 'configErrors' => $configErrors,
                'inventory' => $inventory, 'overview' => $overview, 'revision' => $revision] =
                RuntimeProviders::load($config, $webui . '/src/Modules', $auth, $database, $state);
            if ($problem === null && $submitted && isset($modules[$routeId])) {
                $apiInput=json_decode(is_string($_POST['payload']??null)?$_POST['payload']:'',true);
                $readActions=$routeId==='opensearch'&&($_GET['view']??'')==='analytics-api'?\Smf\WebUi\Modules\OpenSearch\Analytics\AnalyticsController::READ_ACTIONS:($routeId==='proxmox'&&($_GET['view']??'')==='community-api'?\Smf\WebUi\Core\CommunityScripts::READ_ACTIONS:[]);
                if(!($routeId==='playbooks'&&($_POST['action']??'')==='poll')&&!($routeId==='proxmox'&&($_GET['view']??'')==='guest-api')&&(!is_array($apiInput)||!in_array($apiInput['action']??'',$readActions,true))) ReadCache::clear();
            }
        }
        if($auth->role()==='analytics'&&$routeId===''){header('Location: ?route=opensearch',true,303);exit;}
        $jsonApiRoute = ($routeId === 'opensearch' && ($_GET['view'] ?? '') === 'analytics-api')
            || ($routeId === 'proxmox' && in_array($_GET['view'] ?? '', ['community-api', 'task-api', 'guest-api'], true))
            || in_array($routeId, ['ui-state', 'metrics', 'navigation', 'provider-status', 'notifications'], true);
        if ($jsonApiRoute && ($problem !== null || $auth->role() === null || (in_array($routeId, ['opensearch', 'proxmox'], true) && !isset($modules[$routeId])))) {
            if ($auth->role() === null) {
                JsonApi::fail('login_required', 401);
            }
            if ($problem !== null) {
                $code = ($submitted && !Csrf::valid($_POST['csrf'] ?? null)) ? 'csrf_failed'
                    : (http_response_code() === 429 ? 'login_throttled' : 'request_failed');
                JsonApi::fail($code, http_response_code() >= 400 ? http_response_code() : 403, (string) $problem);
            }
            JsonApi::fail('provider_not_found', 404);
        }
        if (in_array($routeId,['ui-state','metrics','navigation','provider-status','notifications'],true)) UiApi::dispatch($routeId,$auth,$database,$registry??null,$inventory??null);
        // Keep navigation independent of provider latency and PHP's session file lock.
        $dashboardProviders = isset($registry) ? InstanceContext::dashboardCards($providers, $registry) : [];
        $providerInstanceCounts = [];
        foreach ($dashboardProviders as $runtimeKey => $card) {
            $type = is_string($card['provider_type'] ?? null) ? $card['provider_type'] : \Smf\Sdk\Config\ConfigLoader::providerType($runtimeKey);
            $providerInstanceCounts[$type] = ($providerInstanceCounts[$type] ?? 0) + 1;
        }
        $providersForDashboard = $dashboardProviders;
        if ($routeId === 'inventory') {
            $id = $_GET['provider'] ?? '';
            if ($auth->role() === null || !$auth->allows('view')) {
                JsonApi::fail('login_required', 401);
            }
            if ($submitted || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                JsonApi::fail('method_unavailable', 405);
            }
            if (!is_string($id) || $id === '') {
                JsonApi::fail('provider_not_found', 404);
            }
            if (!isset($dashboardProviders[$id])) {
                foreach ($dashboardProviders as $cardKey => $card) {
                    if (($card['runtime_key'] ?? '') === $id || ($card['provider_type'] ?? '') === $id) {
                        $id = $cardKey;
                        break;
                    }
                }
            }
            if (!isset($dashboardProviders[$id])) {
                JsonApi::fail('provider_not_found', 404);
            }
            $runtimeKey = is_string($dashboardProviders[$id]['runtime_key'] ?? null)
                ? $dashboardProviders[$id]['runtime_key']
                : $id;
            header('Content-Type: application/json; charset=UTF-8');
            session_write_close();
            $snapshot = $overview->snapshot($runtimeKey, ($_GET['refresh'] ?? '') === '1');
            MetricStore::snapshot($database, $id, $snapshot);
            $cacheMeta = ReadCache::lastAccess() ?? ['hit' => false, 'age_seconds' => 0, 'ttl' => ReadCache::ttl()];
            $cacheStatus = ReadCache::status();
            echo json_encode([
                'provider' => $id,
                'card' => View::providerCard($id, $dashboardProviders[$id], $snapshot),
                'metrics' => (object) ($snapshot['totals'] ?? []),
                'issues' => DashboardOverview::fragment('issues', $id, $dashboardProviders[$id], $snapshot),
                'capacity' => DashboardOverview::fragment('capacity', $id, $dashboardProviders[$id], $snapshot),
                'health' => DashboardOverview::fragment('health', $id, $dashboardProviders[$id], $snapshot),
                'healthState' => $snapshot['health'] ?? 'pending',
                'cache' => [
                    'hit' => (bool) ($cacheMeta['hit'] ?? false),
                    'age_seconds' => (int) ($cacheMeta['age_seconds'] ?? 0),
                    'ttl' => (int) ($cacheMeta['ttl'] ?? ReadCache::ttl()),
                    'stale' => (bool) ($cacheMeta['hit'] ?? false) && (int) ($cacheMeta['age_seconds'] ?? 0) >= (int) ($cacheMeta['ttl'] ?? ReadCache::ttl()),
                ],
                'cache_status' => [
                    'hit_ratio' => $cacheStatus['hit_ratio'] ?? null,
                    'hits' => (int) ($cacheStatus['hits'] ?? 0),
                    'misses' => (int) ($cacheStatus['misses'] ?? 0),
                ],
                'checked_at' => $snapshot['checked_at'] ?? null,
            ], JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        $wizardSuccess = null;
        if (!$submitted && $problem === null && isset($providers[$routeId]) && in_array($_GET['view'] ?? '', ['', 'overview'], true)) {
            $wizardSuccess = \Smf\WebUi\Core\WizardExperience::consume($routeId,$auth,$registry,$inventory);
        }
        if (!$submitted && isset($providers[$routeId]) && !in_array($_GET['view'] ?? '', ['wizard', 'create', 'action'], true)) {
            Csrf::field();
            session_write_close();
        }
        $escape = View::escape(...);
        $tr = View::t(...);
        ob_start();
        try {
            if ($auth->role() === null && $routeId === 'password-setup') {
                AccountController::passwordSetup($auth, $userStore, $database, $state, $submitted);
            } elseif ($auth->role() === null && ($auth->pending2faUsername() !== null || $routeId === 'login-2fa')) {
                if ($auth->pending2faUsername() === null) {
                    header('Location: /', true, 303);
                    exit;
                }
                ?>
                <div class="login-heading"><span class="login-mark">SMF</span><p class="eyebrow"><?= $tr('infrastructure') ?></p><h1><?= $tr('totp_login_title') ?></h1><p class="muted"><?= $tr('totp_login_description') ?></p></div>
                <section class="panel login-panel"><form method="post" action="?route=login-2fa">
                    <?= Csrf::field() ?>
                    <label><?= $tr('totp_code') ?><input name="totp_code" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="16"></label>
                    <button><?= $tr('totp_verify') ?> →</button>
                </form>
                <form method="post" action="?route=logout" class="logout"><?= Csrf::field() ?><button class="secondary"><?= $tr('cancel') ?></button></form>
                </section>
                <?php
            } elseif ($auth->role() === null && !empty($oidcErrorPage)) {
                ?>
                <div class="login-heading"><span class="login-mark">SMF</span><p class="eyebrow"><?= $tr('infrastructure') ?></p><h1><?= $tr('oidc_error_title') ?></h1><p class="muted"><?= $tr('oidc_error_description') ?></p></div>
                <section class="panel login-panel" role="alert">
                    <p class="alert error"><?= $escape((string) $problem) ?></p>
                    <p><a class="button" href="?route=login"><?= $tr('oidc_back_to_login') ?></a></p>
                    <?php if (OidcClient::available($database)): ?><p><a class="button secondary" href="?route=login-oidc"><?= $tr('oidc_retry') ?></a></p><?php endif ?>
                </section>
                <?php
            } elseif ($auth->role() === null) {
                $oidcAvailable = OidcClient::available($database);
                ?>
                <div class="login-heading"><span class="login-mark">SMF</span><p class="eyebrow"><?= $tr('infrastructure') ?></p><h1><?= $tr('login_title') ?></h1><p class="muted"><?= $tr('login_description') ?></p></div>
                <section class="panel login-panel"><form method="post" action="?route=login">
                    <?= Csrf::field() ?>
                    <label><?= $tr('username') ?><input name="username" autocomplete="username" required autofocus></label>
                    <label><?= $tr('password') ?><input type="password" name="password" autocomplete="current-password" required></label>
                    <button><?= $tr('login') ?> →</button>
                </form>
                <?php if ($oidcAvailable): ?><p class="muted"><?= $tr('oidc_or') ?></p><p><a class="button secondary" href="?route=login-oidc"><?= $tr('oidc_login') ?></a></p><?php endif ?>
                </section>
                <?php
            } elseif ($problem !== null) {
                echo '<h1>' . $tr('request_failed_title') . '</h1>';
            } elseif ($routeId === '' && !$submitted) {
                $snapshots = [];
                foreach ($providersForDashboard as $id => $module) {
                    $runtimeKey = is_string($module['runtime_key'] ?? null) ? $module['runtime_key'] : $id;
                    $snapshots[$id] = $overview->cached($runtimeKey);
                }
                $certificateSummary = CertificateWatch::dashboardSummary($providersForDashboard);
                if ($auth->allows('operate') || $auth->role() === 'admin') {
                    try {
                        CertificateWatch::publishAlerts($database, $auth, $providersForDashboard);
                    } catch (\Throwable) {
                        // Never block dashboard on alert fan-out.
                    }
                }
                $activity = $auth->allows('configure') ? $database->activity(15) : $database->ownActivity($auth->username());
                $useClassicDashboard = !empty($uiPreferences['classic_dashboard']) || (($_GET['classic'] ?? '') === '1');
                require $webui . '/views/' . ($useClassicDashboard ? 'dashboard.php' : 'status-dashboard.php');
            } elseif (isset($modules[$routeId])) {
                $module = $modules[$routeId];
                $instanceContext = InstanceContext::resolve($routeId, $registry);
                $module['instance_context'] = $instanceContext;
                $module['active_instance'] = $instanceContext['instance'];
                $module['controller']($module, $auth, $catalog, $submitted, $providers, $registry, $inventory, $database);
            } elseif ($routeId === 'setup' && $auth->allows('configure')) {
                $example = json_decode(file_get_contents($project . '/config/providers.example.json'), true, flags: JSON_THROW_ON_ERROR);
                ConnectionWizard::show($config, $catalog, $example['providers'], $submitted, $auth, $database);
            } elseif ($routeId === 'fleet' && $auth->allows('view')) {
                if (!ExtensionRegistry::isIdEnabled($database, $webui . '/src/Modules', 'fleet')) {
                    http_response_code(403);
                    echo '<h1>' . $tr('action_forbidden') . '</h1>';
                } else {
                    FleetController::show($config, $auth, $database, $registry, $submitted);
                }
            } elseif ($routeId === 'connections' && $auth->allows('configure')) {
                Connections::show($config,$catalog,$providers,$auth,$database,$submitted);
            } elseif ($routeId === 'status-config' && $auth->role() === 'admin') {
                if (!ExtensionRegistry::isIdEnabled($database, $webui . '/src/Modules', 'status_monitor')) {
                    http_response_code(403);
                    echo '<h1>' . $tr('action_forbidden') . '</h1>';
                } else {
                    StatusConfigController::show($auth, $database, $config, $submitted);
                }
            } elseif ($routeId === 'audit' && $auth->role() === 'admin') {
                if (!ExtensionRegistry::isIdEnabled($database, $webui . '/src/Modules', 'audit')) {
                    http_response_code(403);
                    echo '<h1>' . $tr('action_forbidden') . '</h1>';
                } else {
                    AuditController::show($auth, $database, $submitted);
                }
            } elseif (in_array($routeId, ['users', 'profile'], true)) {
                AccountController::show($routeId, $auth, $userStore, $database, $submitted, $state);
            } elseif ($routeId === 'state-backup') {
                if ($auth->role() !== 'admin' || !ExtensionRegistry::isIdEnabled($database, $webui . '/src/Modules', 'state_backup')) {
                    http_response_code(403);
                    echo '<h1>' . $tr('action_forbidden') . '</h1>';
                } else {
                    StateBackupController::show($auth, $database, $project, $submitted);
                }
            } elseif ($routeId === 'settings') {
                if($submitted && View::text('action')==='module_toggle') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    $moduleId = View::text('module');
                    $allowed = ExtensionRegistry::toggleableIds($webui . '/src/Modules');
                    if(!in_array($moduleId, $allowed, true))throw new RuntimeException('action_forbidden');
                    if(!in_array(View::text('enabled'),['0','1'],true))throw new RuntimeException('validation_failed');
                    $database->saveSetting('module:'.$moduleId,View::text('enabled')==='1');
                    $database->record($auth->username(),'','module_changed',$moduleId,true);
                    header('Location: ?route=settings&tab=modules',true,303);return;
                }
                if($submitted && View::text('action')==='auth_toggle') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    $feature=View::text('feature');
                    if(!in_array($feature,['totp','oidc'],true))throw new RuntimeException('action_forbidden');
                    if(!in_array(View::text('enabled'),['0','1'],true))throw new RuntimeException('validation_failed');
                    if($feature==='oidc' && View::text('enabled')==='1' && !OidcClient::isConfigured()){
                        throw new RuntimeException('oidc_not_configured');
                    }
                    $key=$feature==='totp'?Totp::SETTING_KEY:OidcClient::SETTING_KEY;
                    $database->saveSetting($key,View::text('enabled')==='1');
                    $database->record($auth->username(),'','auth_feature_changed',$feature,true);
                    header('Location: ?route=settings&tab=security',true,303);return;
                }
                if($submitted && View::text('action')==='write_lock') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    if(!in_array(View::text('enabled'),['0','1'],true))throw new RuntimeException('validation_failed');
                    $lock = View::text('enabled')==='1';
                    ActionPolicy::setWriteLock($database, $lock);
                    $database->record($auth->username(),'','write_lock_changed',$lock?'on':'off',true);
                    if (View::text('also_status_maintenance') === '1') {
                        StatusMonitor::applyMaintenanceWindow($database, $lock, $lock ? t('write_lock_status_banner') : '');
                    }
                    header('Location: ?route=settings&tab=security',true,303);return;
                }
                if($submitted && View::text('action')==='fleet_dual_approval') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    if(!in_array(View::text('enabled'),['0','1'],true))throw new RuntimeException('validation_failed');
                    DualApproval::setEnabled($database, View::text('enabled')==='1');
                    $database->record($auth->username(),'','fleet_dual_approval_changed',View::text('enabled'),true);
                    header('Location: ?route=settings&tab=security',true,303);return;
                }
                if($submitted && View::text('action')==='scheduled_reports') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    ScheduledReports::save($database, $_POST);
                    $database->record($auth->username(),'','scheduled_reports_saved','scheduled_reports',true);
                    header('Location: ?route=settings&tab=notifications',true,303);return;
                }
                if($submitted && View::text('action')==='inventory_export') {
                    if(!($auth->allows('operate') || $auth->role()==='admin')){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    $format = View::text('format') === 'csv' ? 'csv' : 'json';
                    $exportSnapshots = [];
                    foreach ($dashboardProviders as $key => $card) {
                        $rk = is_string($card['runtime_key'] ?? null) ? $card['runtime_key'] : (string) $key;
                        $exportSnapshots[$key] = isset($overview) ? $overview->cached($rk) : [];
                    }
                    $rows = InventoryExport::rows($dashboardProviders, $exportSnapshots, $database);
                    InventoryExport::download($format, $rows, $database, $auth);
                    return;
                }
                if($submitted && View::text('action')==='cache_clear') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    // Cache rebuild is safe/idempotent — CSRF only, no confirm checkbox.
                    $target = View::text('provider');
                    if ($target === 'all') {
                        ReadCache::clear();
                        $status = ReadCache::status() + ['provider' => 'all', 'removed' => null];
                    } elseif (isset($providers[$target])) {
                        $status = ReadCache::clearProvider($target);
                    } else {
                        throw new RuntimeException('provider_not_found');
                    }
                    $database->record($auth->username(), $target === 'all' ? '' : $target, 'cache_cleared', $target, true);
                    $_SESSION['notice'] = 'cache_cleared';
                    $_SESSION['cache_clear_status'] = $status;
                    header('Location: ?route=settings&tab=data', true, 303);
                    return;
                }
                if($submitted && View::text('action')==='data_retention') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::write($auth);
                    $days = [];
                    foreach (array_keys(DataRetention::WINDOWS) as $window) {
                        $days[$window] = View::text('retention_' . $window);
                    }
                    DataRetention::saveDays($database, $days);
                    $database->record($auth->username(), '', 'data_retention_saved', implode(',', DataRetention::days($database)), true);
                    $_SESSION['notice'] = 'data_retention_saved';
                    header('Location: ?route=settings&tab=data', true, 303);
                    return;
                }
                $databaseProbeResult = null;
                $databaseMigrationStatus = $auth->role() === 'admin' ? DatabaseMigrationJob::publicStatus($state) : null;
                if ($submitted && View::text('action') === 'database_save') {
                    $intent = View::text('database_intent');
                    if (!in_array($intent, ['test', 'save', 'migrate_step', 'migrate_status', 'migrate_cancel'], true)) {
                        $intent = 'save';
                    }
                    $wantsJson = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
                        || in_array($intent, ['migrate_step', 'migrate_status', 'migrate_cancel'], true);
                    try {
                        if ($auth->role() !== 'admin') {
                            http_response_code(403);
                            throw new RuntimeException('action_forbidden');
                        }
                        if ($intent === 'migrate_status') {
                            $databaseMigrationStatus = DatabaseMigrationJob::publicStatus($state);
                            if ($wantsJson) {
                                JsonApi::ok(['migration' => $databaseMigrationStatus]);
                            }
                        } elseif ($intent === 'migrate_cancel') {
                            ActionPolicy::confirmation();
                            $databaseMigrationStatus = DatabaseMigrationJob::cancel($state);
                            if ($wantsJson) {
                                JsonApi::ok(['migration' => $databaseMigrationStatus]);
                            }
                            $databaseProbeResult = [
                                'ok' => false,
                                'message' => t('database_migration_cancelled'),
                            ];
                        } elseif ($intent === 'migrate_step') {
                            @set_time_limit(90);
                            try {
                                $databaseMigrationStatus = DatabaseMigrationJob::step($state, $project, $database);
                            } catch (Throwable $stepError) {
                                $databaseMigrationStatus = DatabaseMigrationJob::publicStatus($state)
                                    ?? DatabaseMigrationJob::fail($state, 'database_migration_failed', View::error($stepError));
                                if (($databaseMigrationStatus['status'] ?? '') === DatabaseMigrationJob::STATUS_RUNNING) {
                                    // Transient worker/SQLite fault: keep job running so the UI can retry the same cursor.
                                    if ($wantsJson) {
                                        JsonApi::fail('database_migration_retry', 503, View::error($stepError), [
                                            'migration' => $databaseMigrationStatus,
                                            'retry' => true,
                                        ]);
                                    }
                                }
                            }
                            if ($wantsJson) {
                                JsonApi::ok(['migration' => $databaseMigrationStatus]);
                            }
                            if (($databaseMigrationStatus['status'] ?? '') === DatabaseMigrationJob::STATUS_DONE) {
                                $_SESSION['notice'] = 'database_settings_migrated';
                                header('Location: ?route=settings&tab=database', true, 303);
                                return;
                            }
                            if (($databaseMigrationStatus['status'] ?? '') === DatabaseMigrationJob::STATUS_ERROR) {
                                $databaseProbeResult = [
                                    'ok' => false,
                                    'message' => t((string) ($databaseMigrationStatus['error'] ?? 'database_migration_failed')),
                                ];
                            }
                        } else {
                            if ($intent === 'save') {
                                ActionPolicy::write($auth);
                            } else {
                                ActionPolicy::confirmation();
                            }
                            $existingFile = null;
                            $configPath = DatabaseConfig::path();
                            if ($configPath !== '' && is_file($configPath)) {
                                $existingFile = json_decode((string) file_get_contents($configPath), true);
                                $existingFile = is_array($existingFile) ? $existingFile : null;
                            }
                            $built = DatabaseConfig::build([
                                'driver' => View::text('db_driver'),
                                'host' => View::text('db_host'),
                                'port' => View::text('db_port'),
                                'dbname' => View::text('db_name'),
                                'charset' => View::text('db_charset'),
                                'path' => View::text('db_path'),
                                'user' => View::text('db_user'),
                                'password' => (string) ($_POST['db_password'] ?? ''),
                                'keep_password' => (($_POST['db_keep_password'] ?? '') === '1'),
                            ], $state, $existingFile);
                            $mode = View::text('db_mode') === DatabaseMigrator::MODE_MIGRATE
                                ? DatabaseMigrator::MODE_MIGRATE
                                : DatabaseMigrator::MODE_FRESH;
                            @set_time_limit($intent === 'save' ? 120 : 30);
                            @ini_set('max_execution_time', $intent === 'save' ? '120' : '30');
                            DatabaseMigrator::ensureDatabase($built);
                            $probeDb = DatabaseConfig::probe($built);
                            $probeDb->getConnection()->query('SELECT 1');
                            if ($intent === 'test') {
                                $databaseProbeResult = [
                                    'ok' => true,
                                    'message' => t('database_settings_test_ok', ['driver' => $built['driver']]),
                                ];
                                if ($wantsJson) {
                                    JsonApi::ok(['ok' => true, 'message' => $databaseProbeResult['message']]);
                                }
                            } else {
                                $current = DatabaseConfig::resolve($state);
                                $sameTarget = $current['dsn'] === $built['dsn']
                                    && (string) ($current['user'] ?? '') === (string) ($built['user'] ?? '');
                                if ($sameTarget) {
                                    $probeDb->migrate($project);
                                    DatabaseConfig::save($built);
                                    DatabaseConfig::syncEnvFile($built);
                                    try {
                                        $probeDb->record($auth->username(), '', 'database_config_saved', $built['driver'], true, [
                                            'mode' => $mode,
                                            'tables' => 0,
                                            'rows' => 0,
                                        ]);
                                    } catch (\Throwable) {
                                        // Non-fatal.
                                    }
                                    $_SESSION['notice'] = $mode === DatabaseMigrator::MODE_MIGRATE
                                        ? 'database_settings_migrated'
                                        : 'database_settings_fresh';
                                    if ($wantsJson) {
                                        JsonApi::ok([
                                            'migration' => [
                                                'status' => DatabaseMigrationJob::STATUS_DONE,
                                                'mode' => $mode,
                                                'driver' => $built['driver'],
                                                'percent' => 100,
                                                'message' => 'same_target',
                                            ],
                                        ]);
                                    }
                                    header('Location: ?route=settings&tab=database', true, 303);
                                    return;
                                }
                                // Chunked migrate: live WebUI stays on $database until job finish writes database.json.
                                $databaseMigrationStatus = DatabaseMigrationJob::start(
                                    $state,
                                    $project,
                                    $built,
                                    $mode,
                                    $database,
                                    $auth->username()
                                );
                                if ($wantsJson) {
                                    JsonApi::ok(['migration' => $databaseMigrationStatus]);
                                }
                                if (($databaseMigrationStatus['status'] ?? '') === DatabaseMigrationJob::STATUS_DONE) {
                                    $_SESSION['notice'] = $mode === DatabaseMigrator::MODE_MIGRATE
                                        ? 'database_settings_migrated'
                                        : 'database_settings_fresh';
                                    header('Location: ?route=settings&tab=database', true, 303);
                                    return;
                                }
                                $databaseProbeResult = [
                                    'ok' => true,
                                    'message' => t('database_migration_started'),
                                ];
                            }
                        }
                    } catch (Throwable $databaseError) {
                        if ($intent === 'migrate_step' || $intent === 'save') {
                            try {
                                $databaseMigrationStatus = DatabaseMigrationJob::fail(
                                    $state,
                                    'database_migration_failed',
                                    View::error($databaseError)
                                );
                            } catch (\Throwable) {
                                // ignore secondary write failures
                            }
                        }
                        if ($wantsJson) {
                            $code = $databaseError instanceof RuntimeException ? $databaseError->getMessage() : 'database_migration_failed';
                            $status = http_response_code() >= 400 ? http_response_code() : 400;
                            JsonApi::fail($code, $status, View::error($databaseError), [
                                'migration' => $databaseMigrationStatus ?? null,
                            ]);
                        }
                        if (http_response_code() < 400) {
                            http_response_code(400);
                        }
                        $problem = View::error($databaseError);
                        $databaseProbeResult = [
                            'ok' => false,
                            'message' => $problem,
                        ];
                    }
                }
                if ($auth->role() === 'admin' && $databaseMigrationStatus === null) {
                    $databaseMigrationStatus = DatabaseMigrationJob::publicStatus($state);
                }
                $mailProbeResult = null;
                $mailFormDraft = null;
                if($submitted && in_array(View::text('action'), ['mail_save', 'mail_test', 'mail_probe'], true)) {
                    try {
                        if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                        $mailInput = [
                            'mode' => View::text('mail_mode'),
                            'from' => View::text('mail_from'),
                            'from_name' => View::text('mail_from_name'),
                            'reply_to' => View::text('mail_reply_to'),
                            'subject_prefix' => View::text('mail_subject_prefix'),
                            'smtp_host' => View::text('mail_smtp_host'),
                            'smtp_port' => View::text('mail_smtp_port'),
                            'smtp_encryption' => View::text('mail_smtp_encryption'),
                            'smtp_username' => View::text('mail_smtp_username'),
                            'smtp_password' => (string) ($_POST['mail_smtp_password'] ?? ''),
                            'clear_smtp_password' => (($_POST['mail_clear_smtp_password'] ?? '') === '1') ? '1' : '0',
                        ];
                        $mailAction = View::text('action');
                        if ($mailAction === 'mail_probe' || $mailAction === 'mail_test') {
                            // Diagnostics / test mail: form values only, never persist, no change-confirm.
                            $mailFormDraft = $mailInput;
                            if ($mailAction === 'mail_probe') {
                                $mailProbeResult = MailDelivery::probe($database, $mailInput);
                                if (!($mailProbeResult['ok'] ?? false)) {
                                    http_response_code(400);
                                    $problem = t((string) (($mailProbeResult['error'] ?? '') !== '' ? $mailProbeResult['error'] : 'mail_smtp_probe_failed'));
                                } else {
                                    $notice = 'mail_probe_ok';
                                }
                            } else {
                                $testTo = View::text('mail_test_to');
                                if ($testTo === '') {
                                    $profile = $userStore->get($auth->username());
                                    $testTo = is_array($profile) ? (string) ($profile['email'] ?? '') : '';
                                }
                                $mailProbeResult = MailDelivery::probe($database, $mailInput);
                                if (!($mailProbeResult['ok'] ?? false)) {
                                    http_response_code(400);
                                    $problem = t((string) (($mailProbeResult['error'] ?? '') !== '' ? $mailProbeResult['error'] : 'mail_smtp_probe_failed'));
                                } else {
                                    MailDelivery::sendTest($database, $mailInput, $testTo, true);
                                    $database->record($auth->username(), '', 'mail_test_sent', $testTo, true);
                                    $_SESSION['notice'] = 'mail_test_sent';
                                    header('Location: ?route=settings&tab=mail', true, 303);
                                    return;
                                }
                            }
                        } else {
                            ActionPolicy::write($auth);
                            MailDelivery::saveSettings($database, $mailInput);
                            $database->record($auth->username(), '', 'mail_settings_saved', View::text('mail_mode'), true);
                            $_SESSION['notice'] = 'mail_settings_saved';
                            header('Location: ?route=settings&tab=mail', true, 303);
                            return;
                        }
                    } catch (Throwable $mailError) {
                        if (http_response_code() < 400) {
                            http_response_code(400);
                        }
                        $problem = View::error($mailError);
                        $mailFormDraft = $mailInput ?? null;
                        // Fall through to render settings with the alert (do not blank the page).
                    }
                }
                if($submitted && View::text('action')==='ui_preferences') {
                    try {
                        $preferences=['theme'=>View::text('theme'),'timeframe'=>View::text('timeframe')];
                        foreach(['poll_interval','cpu_alert','memory_alert','storage_alert'] as $key)$preferences[$key]=(int)View::text($key);
                        if($auth->allows('view')){
                            $preferences['threshold_activity']=(($_POST['threshold_activity']??'')==='1');
                            $preferences['compare_previous']=(($_POST['compare_previous']??'')==='1');
                            $preferences['classic_dashboard']=(($_POST['classic_dashboard']??'')==='1');
                        }
                        $preferences['notifications_toasts']=(($_POST['notifications_toasts']??'')==='1');
                        foreach(UiState::CHANNEL_FLAGS as $channelFlag)$preferences[$channelFlag]=(($_POST[$channelFlag]??'')==='1');
                        $preferences['notifications_digest_time']=View::text('notifications_digest_time');
                        $muted=$_POST['notifications_muted']??[];
                        $preferences['notifications_muted']=is_array($muted)?array_values(array_filter($muted,static fn($v)=>is_string($v))):[];
                        $preferences['quiet_hours_start']=View::text('quiet_hours_start');
                        $preferences['quiet_hours_end']=View::text('quiet_hours_end');
                        $preferences['quiet_hours_tz']=View::text('quiet_hours_tz');
                        UiState::savePreferences($database,$auth->username(),$preferences);
                        $returnTab = View::text('return_tab');
                        if (!in_array($returnTab, ['interface', 'notifications'], true)) {
                            $returnTab = 'interface';
                        }
                        $_SESSION['notice'] = $returnTab === 'notifications' ? 'notifications_prefs_saved' : 'ui_preferences_saved';
                        header('Location: ?route=settings&tab=' . rawurlencode($returnTab), true, 303);
                        return;
                    } catch (Throwable $prefsError) {
                        if (http_response_code() < 400) {
                            http_response_code(400);
                        }
                        $problem = View::error($prefsError);
                    }
                }
                $cacheStatus = $auth->role() === 'admin' ? ReadCache::status() : null;
                $cacheClearStatus = $_SESSION['cache_clear_status'] ?? null;
                unset($_SESSION['cache_clear_status']);
                $metricsRetention = MetricStore::retentionStatus($database);
                $dataRetention = $auth->role() === 'admin' ? DataRetention::status($database) : null;
                $mailSettings = $auth->role() === 'admin' ? MailDelivery::settings($database) : null;
                if ($auth->role() === 'admin' && is_array($mailFormDraft ?? null) && is_array($mailSettings)) {
                    foreach (['mode', 'from', 'from_name', 'reply_to', 'subject_prefix', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username'] as $mailDraftKey) {
                        if (array_key_exists($mailDraftKey, $mailFormDraft)) {
                            $mailSettings[$mailDraftKey] = $mailDraftKey === 'smtp_port'
                                ? max(1, min(65535, (int) $mailFormDraft[$mailDraftKey]))
                                : (string) $mailFormDraft[$mailDraftKey];
                        }
                    }
                }
                $scheduledReportSettings = $auth->role() === 'admin' ? ScheduledReports::settings($database) : null;
                $databaseConfig = $auth->role() === 'admin' ? DatabaseConfig::current($state) : null;
                if ($auth->role() === 'admin' && $submitted && View::text('action') === 'database_save' && is_array($databaseConfig)) {
                    $databaseConfig['driver'] = View::text('db_driver') !== '' ? View::text('db_driver') : $databaseConfig['driver'];
                    $databaseConfig['host'] = View::text('db_host');
                    $databaseConfig['port'] = (int) View::text('db_port');
                    $databaseConfig['dbname'] = View::text('db_name');
                    $databaseConfig['charset'] = View::text('db_charset') !== '' ? View::text('db_charset') : 'utf8mb4';
                    $databaseConfig['path'] = View::text('db_path');
                    $databaseConfig['user'] = View::text('db_user');
                }
                $mailTestTo = is_string($_POST['mail_test_to'] ?? null) && trim((string) $_POST['mail_test_to']) !== ''
                    ? trim((string) $_POST['mail_test_to'])
                    : '';
                if ($auth->role() === 'admin' && $mailTestTo === '') {
                    try {
                        $self = $userStore->get($auth->username());
                        $mailTestTo = is_array($self) ? (string) ($self['email'] ?? '') : '';
                    } catch (\Throwable) {
                        $mailTestTo = '';
                    }
                }
                require $webui . '/views/settings.php';
            } elseif ($routeId === 'config' && $auth->allows('configure')) {
                $revision = hash('sha256', $config->contents());
                $source = $config->redacted();
                $configDiff = null;
                $draftConfiguration = $source;
                if ($submitted) {
                    try {
                        ActionPolicy::write($auth);
                        $draftConfiguration = View::text('configuration');
                        if (!hash_equals($revision, View::text('revision'))) {
                            throw new RuntimeException('configuration_changed');
                        }
                        $proposed = ConfigManager::redactDocument($draftConfiguration);
                        $configDiff = ConfigManager::redactedDiff($source, $proposed);
                        if (View::text('diff_ack') !== '1') {
                            $draftConfiguration = $proposed;
                            // Stay on page with redacted diff preview; secrets never shown.
                        } else {
                            $config->save($draftConfiguration, View::text('revision'));
                            ReadCache::clear();
                            $database->record($auth->username(), '', 'provider_saved', 'configuration', true);
                            unset($_SESSION['inventory']);
                            $_SESSION['notice'] = 'configuration_saved';
                            header('Location: ?route=config', true, 303);
                            ob_end_clean();
                            exit;
                        }
                    } catch (Throwable $exception) {
                        $problem = View::error($exception);
                        $configDiff = null;
                        $draftConfiguration = $source;
                    }
                }
                ?>
                <div class="page-heading"><div><p class="eyebrow"><?= $tr('developer_tools') ?></p><h1><?= $tr('configuration') ?></h1></div></div>
                <p class="alert"><?= $tr('configuration_warning') ?></p>
                <?php if ($configDiff !== null): ?>
                <section class="panel"><h2><?= $tr('configuration_diff_title') ?></h2>
                <p class="muted"><?= $tr('configuration_diff_help') ?></p>
                <pre class="terminal-output config-diff" tabindex="0"><?php foreach ($configDiff as $row):
                    $mark = $row['type'] === 'add' ? '+' : ($row['type'] === 'remove' ? '-' : ' ');
                    echo $escape($mark . $row['text']) . "\n";
                endforeach ?></pre>
                <form method="post"><?= Csrf::field() ?>
                    <input type="hidden" name="revision" value="<?= $escape($revision) ?>">
                    <input type="hidden" name="diff_ack" value="1">
                    <textarea name="configuration" class="sr-only" required><?= $escape($draftConfiguration) ?></textarea>
                    <label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $tr('configuration_diff_confirm') ?></label>
                    <div class="form-actions"><a class="button secondary" href="?route=config"><?= $tr('cancel') ?></a><button><?= $tr('save') ?></button></div>
                </form></section>
                <?php else: ?>
                <section class="panel"><form method="post"><?= Csrf::field() ?>
                    <input type="hidden" name="revision" value="<?= $escape($revision) ?>">
                    <label><?= $tr('configuration_json') ?><textarea name="configuration" rows="22" spellcheck="false" required><?= $escape($draftConfiguration) ?></textarea></label>
                    <p class="muted"><?= $tr('configuration_diff_preview_hint') ?></p>
                    <label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $tr('confirmed_change') ?></label>
                    <button><?= $tr('configuration_review') ?></button>
                </form></section>
                <?php endif ?>
                <?php
            } elseif (!$submitted && in_array($routeId,['ispconfig','nextcloud','opensearch','portainer','proxmox','docker','ovh','opengamepanel','letsencrypt','audit'],true)) {
                if($routeId==='audit'){http_response_code(403);echo '<h1>'.$tr('action_forbidden').'</h1>';}
                else{
                    if(!in_array($_GET['view']??'',['','overview'],true))http_response_code(404);
                    require $webui . '/views/disabled-provider.php';
                }
            } else {
                http_response_code(404);
                echo '<h1>' . $tr('not_found') . '</h1>';
            }
        } catch (Throwable $exception) {
            ob_clean();
            if (http_response_code() < 400) http_response_code($exception instanceof RuntimeException ? 400 : 500);
            $problem = View::error($exception);
        }
        $content = ob_get_clean();
        if (http_response_code() >= 300 && http_response_code() < 400) {
            exit;
        }
        if ($wizardSuccess !== null) {
            $known = ReadCache::peek('snapshot:'.$routeId);
            if ($routeId==='ispconfig') $known=ReadCache::peek('ispconfig:details-v1:websites:'.hash('sha256','[]'))??$known;
            if ($routeId==='nextcloud') $known=ReadCache::peek('hosting:nextcloud:0:')??$known;
            if ($problem!==null || http_response_code()>=400 || ($known!==null && ($known['ok']??false)!==true)) $wizardSuccess['links']=[];
        }
        $shellContext=ShellNavigation::context($routeId,$_GET,$providers,$auth);
        $shellData=['scope'=>hash('sha256',session_id().':'.$auth->username().':'.$auth->role()),'recent'=>(!$submitted&&http_response_code()<400)?$shellContext['recent']:null];
        $nonceAttr=' nonce="'.$escape($cspNonce).'"';
        $css=static function (string $href) use ($nonceAttr, $escape): string {
            return UiAssets::css($href, $nonceAttr, $escape);
        };
        $js=static function (string $src) use ($nonceAttr, $escape): string {
            return UiAssets::js($src, $nonceAttr, $escape);
        };
        ?>
        <!doctype html>
        <html lang="<?= $escape($language->getCurrentLanguage()) ?>" data-theme="<?= $escape($uiPreferences['theme']) ?>" data-timezone="<?= $escape($account['timezone'] ?? 'Europe/Berlin') ?>">
        <head><meta charset="utf-8"><meta name="csp-nonce" content="<?= $escape($cspNonce) ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $escape($shellContext['title']) ?><?= $auth->role()!==null?' · '.$tr('app_name'):'' ?></title>
        <?= $css('/app.css') ?>
        <?= $js('/app.js') ?>
        <?= UiAssets::shellCritical($nonceAttr, $escape) ?>
        <?php if($auth->role()!==null && $routeId==='' && !empty($useClassicDashboard)):?><?= $css('/vendor/gridstack.min.css') ?><?= $js('/vendor/gridstack.min.js') ?><?= $js('/vendor/chart.min.js') ?><?php endif ?>
        <?php if($auth->role()!==null):?><?= $js('/ui/notifications.js') ?><?php endif ?>
        <?php if($auth->role()!==null && $routeId==='profile'):?><?= $js('/ui/profile.js') ?><?php endif ?>
        <?php if($auth->role()==='admin' && $routeId==='settings'):?><?= $js('/ui/settings-database.js') ?><?php endif ?>
        <?php if($auth->role()!==null && $routeId==='' && !empty($useClassicDashboard)):?><?= $js('/ui/dashboard.js') ?><?php endif ?>
        <?php if($auth->role()!==null&&$routeId==='opensearch'&&in_array($_GET['view']??'',['','analytics'],true)):?><?= $css('/ui/analytics.css') ?><?= $js('/vendor/chart.min.js') ?><?= $js('/ui/analytics.js') ?><?php endif ?>
        <?php if(in_array($routeId,['proxmox','ispconfig'],true)&&$auth->role()!==null):?><?= $js('/ui/management.js') ?><?php endif ?>
        <?php if($routeId==='proxmox'&&($_GET['view']??'')==='detail'&&($_GET['tab']??'overview')==='overview'&&$auth->role()!==null):?><?= $js('/ui/guest-overview.js') ?><?php endif ?>
        <?php if($routeId==='proxmox'&&($_GET['view']??'')==='community'&&$auth->role()!==null):?><?= $js('/ui/community.js') ?><?php endif ?>
        <?php if($routeId==='raw'):?><?= $js('/ui/workbench.js') ?><?php endif ?>
        <?php if($routeId==='setup'&&$auth->role()!==null):?><?= $js('/ui/connection-wizard.js') ?><?php endif ?>
        <?php if($routeId==='connections'&&$auth->role()!==null):?><?= $js('/ui/connections.js') ?><?php endif ?>
        <?php if($auth->role()!==null&&(isset($modules[$routeId])||$routeId==='fleet')):?><?= $js('/ui/instance-switcher.js') ?><?php endif ?>
        </head>
        <body class="<?= $auth->role() === null ? 'is-anonymous' : trim(($uiPreferences['sidebar_collapsed']?'sidebar-is-collapsed':'').($auth->role()==='analytics'?' role-analytics':'')) ?>" data-route="<?= $escape($routeId) ?>" data-shell="<?= $escape(json_encode($shellData,JSON_THROW_ON_ERROR)) ?>" data-preferences="<?= $escape(json_encode($uiPreferences,JSON_THROW_ON_ERROR)) ?>" data-csrf="<?= $escape(Csrf::token()) ?>" data-translations="<?= $escape(json_encode(\Smf\WebUi\Core\tMultiple(['ui_state_loading','ui_state_loading_help','ui_state_stale','ui_state_stale_help','ui_state_offline','ui_state_offline_help','ui_state_permission','ui_state_permission_help','ui_state_timeout','ui_state_timeout_help','shell_recently_visited','shell_navigation_results','palette_actions','palette_action_badge','palette_action_confirm_hint','shell_command_count','shell_searching','collapse_sidebar','expand_sidebar','shell_nav_collapse','shell_nav_expand','instance_label_save','instance_label_saved','shell_theme_dark','shell_theme_light','shell_status_healthy','shell_status_warning','shell_status_danger','shell_status_offline','shell_status_pending','shell_status_latency','favorites','favorites_unpin','overview_no_issues','dashboard_problem_only','dashboard_problems_hint','dashboard_no_providers','dashboard_no_problems_filter','dashboard_issues_pending','dashboard_issues_unavailable','dashboard_provider_stale','dashboard_cache_ratio','dashboard_cache_fresh','dashboard_cache_hit','dashboard_provider_stale_age','dashboard_provider_timeout','dashboard_provider_threshold','dashboard_refresh_active','dashboard_refresh_off','dashboard_refresh_hidden','dashboard_refresh_editing','dashboard_refresh_loading','dashboard_refresh_empty','dashboard_enable_refresh','dashboard_pause_refresh','dashboard_open_provider','metrics_empty_partial','metrics_unsupported','metrics_load_failed','metrics_stale','close','login_required','request_failed','copied','command_no_results','query_invalid','query_limit_notice','query_step','query_remove_step','query_step_id','provider','operation','query_field_parameters','query_field_query','query_field_payload','query_add_filter','query_filter_field','query_filter_value','remove_filter','layout_saved','layout_templates','layout_template_select','layout_template_apply','layout_template_save','layout_template_delete','layout_template_saved','layout_template_deleted','layout_template_applied','layout_revision_conflict','confirmation_required','metrics_compare_previous','metrics_compare_series','metrics_compare_empty','metrics_stale','metrics_partial','auto_refresh','auto_refresh_on','background_loading','background_loading_partial','background_partial','background_timeout','background_failed','metrics_loading','metrics_empty','metrics_partial','metrics_retention','metric_threshold_alert','provider_proxmox','provider_portainer','provider_ispconfig','provider_nextcloud','provider_opensearch','provider_ovh','provider_opengamepanel','provider_docker','provider_letsencrypt','metric_cpu_percent','metric_memory_percent','metric_storage_percent','metric_disk_read_bps','metric_disk_write_bps','metric_network_in_bps','metric_network_out_bps','metric_latency_ms','query_op_eq','query_op_ne','query_op_gt','query_op_gte','query_op_lt','query_op_lte','query_op_contains','raw_collection_loaded','raw_response_expand_expired','raw_response_expand','notifications_title','notifications_empty','notifications_mark_all','notifications_mark_read','notifications_quiet_active','notification_metric_threshold','notification_analytics_kpi','notification_webhook_test','notification_provider_health']),JSON_THROW_ON_ERROR)) ?>">
        <?php if ($auth->role() !== null): ?>
        <a class="skip-link" href="#main-content"><?= $tr('shell_skip_content') ?></a>
        <?php require $webui . '/views/shell-sidebar.php'; ?>
        <?php endif ?>
        <div class="app-shell">
        <header class="topbar"><?php if ($auth->role() !== null): ?><button class="icon-button mobile-menu" type="button" data-sidebar-open aria-expanded="false" aria-controls="main-sidebar" aria-label="<?= $tr('navigation') ?>"><?= Icons::svg('sidebar') ?></button><?php
        $trail = [];
        $trail[] = [
            'label' => $tr('workspace'),
            'url' => $auth->allows('view') ? '?' : '?route=profile',
        ];
        foreach ($shellContext['breadcrumbs'] as $crumb) {
            if (($crumb['url'] ?? null) === '?' || ($crumb['url'] ?? null) === $trail[0]['url']) {
                // Home/overview already covered by Arbeitsbereich.
                continue;
            }
            $trail[] = $crumb;
        }
        if (count($trail) === 1 && ($shellContext['title'] ?? '') !== '' && ($shellContext['title'] ?? '') !== $tr('overview') && ($shellContext['title'] ?? '') !== $tr('app_name')) {
            $trail[] = ['label' => (string) $shellContext['title'], 'url' => null];
        }
        ?><nav class="topbar-trail" aria-label="<?= $tr('shell_breadcrumbs') ?>"><ol><?php foreach ($trail as $index => $crumb): ?><li><?php if ($index === count($trail) - 1): ?><span aria-current="page"><?= $escape($crumb['label']) ?></span><?php elseif (($crumb['url'] ?? null) !== null): ?><a href="<?= $escape($crumb['url']) ?>"><?= $escape($crumb['label']) ?></a><?php else: ?><span><?= $escape($crumb['label']) ?></span><?php endif ?></li><?php endforeach ?></ol></nav><?php else: ?><div class="topbar-title"><?= $escape($shellContext['title']) ?></div><?php endif ?><div class="topbar-actions"><?php if ($auth->role() !== null): ?><button class="icon-button" type="button" data-command-open aria-haspopup="dialog" aria-controls="command-palette" aria-expanded="false" title="<?= $tr('quick_search') ?>" aria-label="<?= $tr('quick_search') ?>"><?= Icons::svg('search') ?></button><button class="icon-button" type="button" data-help-open aria-haspopup="dialog" aria-controls="keyboard-help" aria-expanded="false" title="<?= $tr('shell_keyboard_help') ?>" aria-label="<?= $tr('shell_keyboard_help') ?>"><?= Icons::svg('help') ?></button><div class="notification-bell" data-notifications><button class="icon-button" type="button" data-notifications-open aria-haspopup="dialog" aria-controls="notification-panel" aria-expanded="false" title="<?= $tr('notifications_title') ?>" aria-label="<?= $tr('notifications_title') ?>"><?= Icons::svg('bell') ?><span class="notification-badge" data-notifications-badge hidden>0</span></button><div id="notification-panel" class="notification-panel" hidden role="dialog" aria-label="<?= $tr('notifications_title') ?>"><div class="notification-panel-header"><strong><?= $tr('notifications_title') ?></strong><button type="button" class="button secondary" data-notifications-mark-all><?= $tr('notifications_mark_all') ?></button></div><div class="notification-list" data-notifications-list></div><p class="muted notification-empty" data-notifications-empty hidden><?= $tr('notifications_empty') ?></p><p class="muted" data-notifications-quiet hidden><?= $tr('notifications_quiet_active') ?></p></div></div><button class="icon-button" type="button" data-theme-toggle aria-pressed="<?= $uiPreferences['theme']==='light'?'true':'false' ?>" title="<?= $tr('toggle_theme') ?>" aria-label="<?= $tr('toggle_theme') ?>"><?= Icons::svg('sun') ?></button><?php endif ?>
        <?php if ($auth->role() !== null && ($auth->allows('view') || $auth->allows('operate'))): ?><span class="mode-badge <?= ActionPolicy::readOnly() ? '' : 'write' ?>"><span class="status-dot"></span><?= $tr(ActionPolicy::readOnly() ? 'read_only' : 'write_mode') ?></span><?php endif ?>
        <form method="post" action="?route=language" class="language-switch" aria-label="<?= $tr('language') ?>"><?= Csrf::field() ?><input type="hidden" name="action" value="language"><?php foreach (['de','en'] as $code): ?><button name="language" value="<?= $code ?>" class="<?= $language->getCurrentLanguage() === $code ? 'selected' : '' ?>"><?= strtoupper($code) ?></button><?php endforeach ?></form>
        <?php if ($auth->role() !== null): ?><form method="post" action="?route=logout" class="logout"><?= Csrf::field() ?><button><?= $tr('logout') ?></button></form><?php endif ?>
        </div></header>
        <main id="main-content" tabindex="-1">
        <?php if (ActionPolicy::showBanner($auth)): ?>
        <aside class="read-only-banner" data-read-only-banner role="status">
            <div class="read-only-banner-main"><strong><?= $tr(HaRole::isStandby() ? 'ha_standby_banner_title' : 'read_only_banner_title') ?></strong><p><?= $tr(HaRole::isStandby() ? 'ha_standby_banner_body' : 'read_only_banner_body') ?></p></div>
            <details class="read-only-help"><summary><?= $tr('read_only_why') ?></summary><p><?= $tr(HaRole::isStandby() ? 'ha_standby_banner_body' : 'read_only_why_body') ?></p><p><?= $tr('read_only_still_allowed') ?></p></details>
        </aside>
        <?php endif ?>
        <?php if ($problem !== null && empty($oidcErrorPage)): ?><p role="alert" class="alert error"><?= $escape($problem) ?></p><?php endif ?>
        <?php if ($notice !== null): ?><p role="status" class="alert success"><?= $tr($notice) ?></p><?php endif ?>
        <?php if ($auth->allows('configure') && $configErrors): ?><p role="alert" class="alert error"><?= $tr('validation_failed') ?></p><?php endif ?>
        <?php if ($wizardSuccess !== null): require $webui . '/views/wizard-success.php'; endif ?>
        <?= $content ?>
        </main>
        <footer class="app-footer"><span><?= $tr('app_name') ?></span><span><?= $escape(WebUiVersion::VERSION) ?></span></footer>
        </div>
        <?php if($auth->role()!==null): ?><dialog id="command-palette" class="command-palette" aria-label="<?= $tr('quick_search') ?>"><div class="command-search"><?= Icons::svg('search') ?><input type="search" role="combobox" aria-autocomplete="list" aria-controls="command-results" aria-expanded="false" aria-label="<?= $tr('quick_search') ?>" placeholder="<?= $tr('command_placeholder') ?>" autocomplete="off"><button type="button" class="icon-button" data-command-close aria-label="<?= $tr('close') ?>"><?= Icons::svg('close') ?></button></div><div class="command-results" id="command-results" role="listbox" aria-label="<?= $tr('shell_navigation_results') ?>"></div><p class="sr-only" data-command-status role="status" aria-live="polite"></p><footer><kbd>↑ ↓</kbd> <?= $tr('command_navigate') ?> <kbd>Enter</kbd> <?= $tr('open') ?> <kbd>Esc</kbd> <?= $tr('close') ?></footer></dialog>
        <dialog id="keyboard-help" class="keyboard-help" aria-labelledby="keyboard-help-title"><div class="keyboard-help-header"><h2 id="keyboard-help-title"><?= $tr('shell_keyboard_help_title') ?></h2><button type="button" class="icon-button" data-help-close aria-label="<?= $tr('close') ?>"><?= Icons::svg('close') ?></button></div>
        <dl class="keyboard-help-list"><div><dt><kbd><?= $tr('command_shortcut') ?></kbd></dt><dd><?= $tr('shell_help_palette') ?></dd></div><div><dt><kbd>?</kbd> / <kbd>Ctrl</kbd>+<kbd>/</kbd></dt><dd><?= $tr('shell_help_shortcuts') ?></dd></div><div><dt><kbd>Esc</kbd></dt><dd><?= $tr('shell_help_escape') ?></dd></div><div><dt><?= $tr('shell_help_sidebar_keys') ?></dt><dd><?= $tr('shell_help_sidebar') ?></dd></div><div><dt><?= $tr('shell_help_refresh_keys') ?></dt><dd><?= $tr('shell_help_refresh') ?></dd></div><div><dt><?= $tr('shell_help_theme_keys') ?></dt><dd><?= $tr('shell_help_theme') ?></dd></div><div><dt><?= $tr('shell_help_workspace_keys') ?></dt><dd><?= $tr('shell_help_workspace') ?></dd></div></dl>
        <p class="muted"><?= $tr('shell_help_footer') ?></p></dialog><?php endif ?>
        <div class="toast" role="status" id="ui-toast" hidden></div>
        </body></html>
        <?php
    }
}
