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
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        $cspNonce=base64_encode(random_bytes(18));
        header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; script-src 'self'; img-src 'self' data:; style-src 'self' 'nonce-{$cspNonce}'");
        header('Cache-Control: no-store');
        Session::start();
        $language = LanguageManager::getInstance();
        $language->setLanguage($_SESSION['language'] ?? (getenv('SMF_WEBUI_LANGUAGE') ?: 'de'));
        $state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
        try {
            $database = DatabaseManager::fromEnvironment($state);
            $database->migrate($project);
        } catch (Throwable) {
            http_response_code(500);
            echo View::t('database_unavailable');
            exit;
        }
        $usersPath = getenv('SMF_WEBUI_USERS_FILE') ?: $project . '/config/webui-users.json';
        $auth = Auth::fromFile($usersPath, $state);
        $sessions = new SessionStore($database);
        try {
            if ($auth->role() !== null && !$sessions->resume($auth)) {
                $auth->logout();
                $_SESSION['notice'] = 'session_ended_notice';
            }
        } catch (Throwable) {
            http_response_code(500); echo View::t('database_unavailable'); exit;
        }
        $userStore = new UserStore($usersPath);
        $account = $auth->role() === null ? null : $userStore->get($auth->username());
        $uiPreferences=$auth->role()===null?['theme'=>'dark','sidebar_collapsed'=>false]:UiState::preferences($database,$auth->username());
        if ($auth->role() !== null && !isset($_SESSION['language'])) {
            $language->setLanguage($database->setting('language:' . $auth->username(), 'de'));
        }
        $config = new ConfigManager(getenv('SMF_PROVIDERS_CONFIG') ?: $project . '/config/providers.json', $project . '/config/providers.example.json');
        $routeId = $_GET['route'] ?? '';
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $problem = null;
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
                header('Location: ' . ($routeId === 'settings' ? '?route=settings' : '/'), true, 303);
                exit;
            }
            http_response_code(400);
            $problem = t('validation_failed');
        }
        if ($problem === null && $submitted && $routeId === 'login' && $auth->role() === null) {
            if ($auth->login($_POST['username'] ?? null, $_POST['password'] ?? null, $_SERVER['REMOTE_ADDR'] ?? '')) {
                $sessions->register($auth);
                $_SESSION['language'] = $database->setting('language:' . $auth->username(), $language->getCurrentLanguage());
                header('Location: /', true, 303);
                exit;
            }
            http_response_code(401);
            $problem = t('login_failed');
        }
        if ($problem === null && $submitted && $routeId === 'logout' && $auth->role() !== null) {
            $sessions->closeCurrent($auth);
            $auth->logout();
            header('Location: /', true, 303);
            exit;
        }
        if ($routeId === 'health') {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                http_response_code(405);
                header('Allow: GET');
                echo json_encode(['success' => false, 'error' => t('method_unavailable')], JSON_THROW_ON_ERROR);
                exit;
            }
            if (!WebUiHealth::isLocalRequest()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => t('health_local_only')], JSON_THROW_ON_ERROR);
                exit;
            }
            // Configure read-cache metadata only; do not load provider SDKs or UI state.
            ReadCache::configure($state, hash('sha256', $config->contents()));
            $health = WebUiHealth::local($database, $project);
            if (!$health['success']) {
                http_response_code(503);
            }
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
        $catalog = json_decode(file_get_contents($project . '/sdk/spec/operations.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($auth->role() !== null) {
            [$registry, $configErrors] = $config->registry();
            $modules = (new ModuleLoader($webui . '/src/Modules'))->routes($registry, $auth, $database);
            $providers = array_filter($modules, static fn (array $module): bool => isset($module['provider']));
            $revision = hash('sha256', $config->contents());
            ReadCache::configure($state, $revision);
            $inventory = new Inventory($registry, $revision);
            $overview = new DashboardOverview($registry, $inventory);
            if ($problem === null && $submitted && isset($modules[$routeId])) {
                $apiInput=json_decode(is_string($_POST['payload']??null)?$_POST['payload']:'',true);
                $readActions=$routeId==='opensearch'&&($_GET['view']??'')==='analytics-api'?\Smf\WebUi\Modules\OpenSearch\Analytics\AnalyticsController::READ_ACTIONS:($routeId==='proxmox'&&($_GET['view']??'')==='community-api'?\Smf\WebUi\Core\CommunityScripts::READ_ACTIONS:[]);
                if(!($routeId==='playbooks'&&($_POST['action']??'')==='poll')&&!($routeId==='proxmox'&&($_GET['view']??'')==='guest-api')&&(!is_array($apiInput)||!in_array($apiInput['action']??'',$readActions,true))) ReadCache::clear();
            }
        }
        if($auth->role()==='analytics'&&$routeId===''){header('Location: ?route=opensearch',true,303);exit;}
        if((($routeId==='opensearch'&&($_GET['view']??'')==='analytics-api')||($routeId==='proxmox'&&in_array($_GET['view']??'',['community-api','task-api','guest-api'],true)))&&($problem!==null||$auth->role()===null||!isset($modules[$routeId]))){
            http_response_code($auth->role()===null?401:($problem!==null?(http_response_code()>=400?http_response_code():403):404));header('Content-Type: application/json; charset=UTF-8');echo json_encode(['success'=>false,'error'=>$problem??t('login_required')]);exit;
        }
        if (in_array($routeId,['ui-state','metrics','navigation'],true)) UiApi::dispatch($routeId,$auth,$database,$registry??null,$inventory??null);
        // Keep navigation independent of provider latency and PHP's session file lock.
        if ($routeId === 'inventory') {
            header('Content-Type: application/json; charset=UTF-8');
            $id = $_GET['provider'] ?? '';
            if ($auth->role() === null || !$auth->allows('view')) {
                http_response_code(401); echo json_encode(['error' => 'authentication_required']); exit;
            }
            if ($submitted || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                http_response_code(405); echo json_encode(['error' => 'method_unavailable']); exit;
            }
            if (!is_string($id) || !isset($providers[$id])) {
                http_response_code(404); echo json_encode(['error' => 'provider_not_found']); exit;
            }
            session_write_close();
            $snapshot = $overview->snapshot($id, ($_GET['refresh'] ?? '') === '1');
            MetricStore::snapshot($database,$id,$snapshot);
            echo json_encode(['provider' => $id, 'card' => View::providerCard($id, $providers[$id], $snapshot),
                'metrics' => (object) ($snapshot['totals'] ?? []),
                'issues' => DashboardOverview::fragment('issues', $id, $providers[$id], $snapshot),
                'capacity' => DashboardOverview::fragment('capacity', $id, $providers[$id], $snapshot),
                'health' => DashboardOverview::fragment('health',$id,$providers[$id],$snapshot),'healthState'=>$snapshot['health']??'pending'], JSON_INVALID_UTF8_SUBSTITUTE);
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
            if ($auth->role() === null) {
                ?>
                <div class="login-heading"><span class="login-mark">SMF</span><p class="eyebrow"><?= $tr('infrastructure') ?></p><h1><?= $tr('login_title') ?></h1><p class="muted"><?= $tr('login_description') ?></p></div>
                <section class="panel login-panel"><form method="post" action="?route=login">
                    <?= Csrf::field() ?>
                    <label><?= $tr('username') ?><input name="username" autocomplete="username" required autofocus></label>
                    <label><?= $tr('password') ?><input type="password" name="password" autocomplete="current-password" required></label>
                    <button><?= $tr('login') ?> →</button>
                </form></section>
                <?php
            } elseif ($problem !== null) {
                echo '<h1>' . $tr('request_failed_title') . '</h1>';
            } elseif ($routeId === '' && !$submitted) {
                $snapshots = [];
                foreach ($providers as $id => $module) {
                    $snapshots[$id] = $overview->cached($id);
                }
                $activity = $auth->allows('configure') ? $database->activity(15) : $database->ownActivity($auth->username());
                require $webui . '/views/dashboard.php';
            } elseif (isset($modules[$routeId])) {
                $module = $modules[$routeId];
                $module['controller']($module, $auth, $catalog, $submitted, $providers, $registry, $inventory, $database);
            } elseif ($routeId === 'setup' && $auth->allows('configure')) {
                $example = json_decode(file_get_contents($project . '/config/providers.example.json'), true, flags: JSON_THROW_ON_ERROR);
                ConnectionWizard::show($config, $catalog, $example['providers'], $submitted, $auth, $database);
            } elseif ($routeId === 'connections' && $auth->allows('configure')) {
                Connections::show($config,$catalog,$providers,$auth,$database,$submitted);
            } elseif (in_array($routeId, ['users', 'profile'], true)) {
                AccountController::show($routeId, $auth, $userStore, $database, $submitted);
            } elseif ($routeId === 'settings') {
                if($submitted && View::text('action')==='module_toggle') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
                    if(View::text('module')!=='playbooks')throw new RuntimeException('action_forbidden');
                    if(!in_array(View::text('enabled'),['0','1'],true))throw new RuntimeException('validation_failed');
                    $database->saveSetting('module:playbooks',View::text('enabled')==='1');
                    $database->record($auth->username(),'','module_changed','playbooks',true);
                    header('Location: ?route=settings',true,303);return;
                }
                if($submitted && View::text('action')==='cache_clear') {
                    if($auth->role()!=='admin'){http_response_code(403);throw new RuntimeException('action_forbidden');}
                    ActionPolicy::confirmation();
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
                    header('Location: ?route=settings', true, 303);
                    return;
                }
                if($submitted && View::text('action')==='ui_preferences') {
                    $preferences=['theme'=>View::text('theme'),'timeframe'=>View::text('timeframe')];
                    foreach(['poll_interval','cpu_alert','memory_alert','storage_alert'] as $key)$preferences[$key]=(int)View::text($key);
                    UiState::savePreferences($database,$auth->username(),$preferences);
                    header('Location: ?route=settings',true,303);return;
                }
                $cacheStatus = $auth->role() === 'admin' ? ReadCache::status() : null;
                $cacheClearStatus = $_SESSION['cache_clear_status'] ?? null;
                unset($_SESSION['cache_clear_status']);
                $metricsRetention = MetricStore::retentionStatus($database);
                require $webui . '/views/settings.php';
            } elseif ($routeId === 'config' && $auth->allows('configure')) {
                $revision = hash('sha256', $config->contents());
                $source = $config->redacted();
                if ($submitted) {
                    try {
                        ActionPolicy::confirmation();
                        $config->save(View::text('configuration'), View::text('revision'));
                        ReadCache::clear();
                        $database->record($auth->username(), '', 'provider_saved', 'configuration', true);
                        unset($_SESSION['inventory']);
                        $_SESSION['notice'] = 'configuration_saved';
                        header('Location: ?route=config', true, 303);
                        ob_end_clean();
                        exit;
                    } catch (Throwable $exception) {
                        $problem = View::error($exception);
                    }
                }
                ?>
                <div class="page-heading"><div><p class="eyebrow"><?= $tr('developer_tools') ?></p><h1><?= $tr('configuration') ?></h1></div></div>
                <p class="alert"><?= $tr('configuration_warning') ?></p>
                <section class="panel"><form method="post"><?= Csrf::field() ?>
                    <input type="hidden" name="revision" value="<?= $escape($revision) ?>">
                    <label><?= $tr('configuration_json') ?><textarea name="configuration" rows="22" spellcheck="false" required><?= $escape($source) ?></textarea></label>
                    <label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $tr('confirmed_change') ?></label>
                    <button><?= $tr('save') ?></button>
                </form></section>
                <?php
            } elseif (!$submitted && in_array($routeId,['ispconfig','nextcloud','opensearch','portainer','proxmox','docker','ovh','opengamepanel','letsencrypt'],true)) {
                if(!in_array($_GET['view']??'',['','overview'],true))http_response_code(404);
                require $webui . '/views/disabled-provider.php';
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
        ?>
        <!doctype html>
        <html lang="<?= $escape($language->getCurrentLanguage()) ?>" data-theme="<?= $escape($uiPreferences['theme']) ?>" data-timezone="<?= $escape($account['timezone'] ?? 'Europe/Berlin') ?>">
        <head><meta charset="utf-8"><meta name="csp-nonce" content="<?= $escape($cspNonce) ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $escape($shellContext['title']) ?><?= $auth->role()!==null?' · '.$tr('app_name'):'' ?></title><link rel="stylesheet" href="/app.css?v=<?= substr(hash_file('sha256', $public . '/app.css'), 0, 12) ?>"><script defer src="/app.js?v=<?= substr(hash_file('sha256', $public . '/app.js'), 0, 12) ?>"></script><link rel="stylesheet" href="/ui/design.css?v=<?= substr(hash_file('sha256',$public.'/ui/design.css'),0,12) ?>">
        <?php if($auth->role()!==null && $routeId===''):?><link rel="stylesheet" href="/vendor/gridstack.min.css"><script defer src="/vendor/gridstack.min.js"></script><script defer src="/vendor/chart.min.js"></script><?php endif ?>
        <script defer src="/ui/ui.js?v=<?= substr(hash_file('sha256',$public.'/ui/ui.js'),0,12) ?>"></script><script defer src="/ui/shell.js?v=<?= substr(hash_file('sha256',$public.'/ui/shell.js'),0,12) ?>"></script>
        <?php if($auth->role()!==null && $routeId===''):?><script defer src="/ui/dashboard.js?v=<?= substr(hash_file('sha256',$public.'/ui/dashboard.js'),0,12) ?>"></script><?php endif ?>
        <?php if($auth->role()!==null&&$routeId==='opensearch'&&in_array($_GET['view']??'',['','analytics'],true)):?><link rel="stylesheet" href="/ui/analytics.css?v=<?= substr(hash_file('sha256',$public.'/ui/analytics.css'),0,12) ?>"><script defer src="/vendor/chart.min.js"></script><script defer src="/ui/analytics.js?v=<?= substr(hash_file('sha256',$public.'/ui/analytics.js'),0,12) ?>"></script><?php endif ?>
        <?php if(in_array($routeId,['proxmox','ispconfig'],true)&&$auth->role()!==null):?><script defer src="/ui/management.js?v=<?= substr(hash_file('sha256',$public.'/ui/management.js'),0,12) ?>"></script><?php endif ?>
        <?php if($routeId==='proxmox'&&($_GET['view']??'')==='detail'&&($_GET['tab']??'overview')==='overview'&&$auth->role()!==null):?><script defer src="/ui/guest-overview.js?v=<?= substr(hash_file('sha256',$public.'/ui/guest-overview.js'),0,12) ?>"></script><?php endif ?>
        <?php if($routeId==='proxmox'&&($_GET['view']??'')==='community'&&$auth->role()!==null):?><script defer src="/ui/community.js?v=<?= substr(hash_file('sha256',$public.'/ui/community.js'),0,12) ?>"></script><?php endif ?>
        <?php if($routeId==='raw'):?><script defer src="/ui/workbench.js?v=<?= substr(hash_file('sha256',$public.'/ui/workbench.js'),0,12) ?>"></script><?php endif ?>
        </head>
        <body class="<?= $auth->role() === null ? 'is-anonymous' : trim(($uiPreferences['sidebar_collapsed']?'sidebar-is-collapsed':'').($auth->role()==='analytics'?' role-analytics':'')) ?>" data-route="<?= $escape($routeId) ?>" data-shell="<?= $escape(json_encode($shellData,JSON_THROW_ON_ERROR)) ?>" data-preferences="<?= $escape(json_encode($uiPreferences,JSON_THROW_ON_ERROR)) ?>" data-csrf="<?= $escape(Csrf::token()) ?>" data-translations="<?= $escape(json_encode(\Smf\WebUi\Core\tMultiple(['shell_recently_visited','shell_navigation_results','shell_command_count','shell_searching','collapse_sidebar','expand_sidebar','shell_theme_dark','shell_theme_light','overview_no_issues','dashboard_problem_only','dashboard_problems_hint','dashboard_no_providers','dashboard_no_problems_filter','dashboard_issues_pending','dashboard_issues_unavailable','dashboard_provider_stale','dashboard_provider_threshold','dashboard_refresh_active','dashboard_refresh_off','dashboard_refresh_hidden','dashboard_refresh_editing','dashboard_refresh_loading','dashboard_refresh_empty','dashboard_enable_refresh','dashboard_pause_refresh','dashboard_open_provider','metrics_empty_partial','metrics_unsupported','metrics_load_failed','metrics_stale','close','login_required','request_failed','copied','command_no_results','query_invalid','query_limit_notice','query_step','query_remove_step','query_step_id','provider','operation','query_field_parameters','query_field_query','query_field_payload','query_add_filter','query_filter_field','query_filter_value','remove_filter','layout_saved','auto_refresh','auto_refresh_on','background_loading','background_failed','metrics_empty','metrics_partial','metrics_retention','metric_threshold_alert','provider_proxmox','provider_portainer','provider_ispconfig','provider_nextcloud','provider_opensearch','provider_ovh','provider_opengamepanel','provider_docker','provider_letsencrypt','metric_cpu_percent','metric_memory_percent','metric_storage_percent','metric_disk_read_bps','metric_disk_write_bps','metric_network_in_bps','metric_network_out_bps','metric_latency_ms','query_op_eq','query_op_ne','query_op_gt','query_op_gte','query_op_lt','query_op_lte','query_op_contains','raw_collection_loaded','raw_response_expand_expired','raw_response_expand']),JSON_THROW_ON_ERROR)) ?>">
        <?php if ($auth->role() !== null): ?>
        <a class="skip-link" href="#main-content"><?= $tr('shell_skip_content') ?></a>
        <?php require $webui . '/views/shell-sidebar.php'; ?>
        <?php endif ?>
        <div class="app-shell">
        <header class="topbar"><button class="icon-button mobile-menu" type="button" data-sidebar-open aria-expanded="false" aria-controls="main-sidebar" aria-label="<?= $tr('navigation') ?>"><?= Icons::svg('sidebar') ?></button><div class="topbar-title"><?= $escape($shellContext['title']) ?></div><div class="topbar-actions"><?php if ($auth->role() !== null): ?><button class="icon-button" type="button" data-command-open aria-haspopup="dialog" aria-controls="command-palette" aria-expanded="false" title="<?= $tr('quick_search') ?>" aria-label="<?= $tr('quick_search') ?>"><?= Icons::svg('search') ?></button><button class="icon-button" type="button" data-theme-toggle aria-pressed="<?= $uiPreferences['theme']==='light'?'true':'false' ?>" title="<?= $tr('toggle_theme') ?>" aria-label="<?= $tr('toggle_theme') ?>"><?= Icons::svg('sun') ?></button><?php endif ?>
        <?php if ($auth->role() !== null && ($auth->allows('view') || $auth->allows('operate'))): ?><span class="mode-badge <?= ActionPolicy::readOnly() ? '' : 'write' ?>"><span class="status-dot"></span><?= $tr(ActionPolicy::readOnly() ? 'read_only' : 'write_mode') ?></span><?php endif ?>
        <form method="post" action="?route=language" class="language-switch" aria-label="<?= $tr('language') ?>"><?= Csrf::field() ?><input type="hidden" name="action" value="language"><?php foreach (['de','en'] as $code): ?><button name="language" value="<?= $code ?>" class="<?= $language->getCurrentLanguage() === $code ? 'selected' : '' ?>"><?= strtoupper($code) ?></button><?php endforeach ?></form>
        <?php if ($auth->role() !== null): ?><form method="post" action="?route=logout" class="logout"><?= Csrf::field() ?><button><?= $tr('logout') ?></button></form><?php endif ?>
        </div></header>
        <main id="main-content" tabindex="-1">
        <?php if($auth->role()!==null&&count($shellContext['breadcrumbs'])>1): ?><nav class="breadcrumbs" aria-label="<?= $tr('shell_breadcrumbs') ?>"><ol><?php foreach($shellContext['breadcrumbs'] as $index=>$crumb): ?><li><?php if($index===count($shellContext['breadcrumbs'])-1): ?><span aria-current="page"><?= $escape($crumb['label']) ?></span><?php elseif($crumb['url']!==null): ?><a href="<?= $escape($crumb['url']) ?>"><?= $escape($crumb['label']) ?></a><?php else: ?><span><?= $escape($crumb['label']) ?></span><?php endif ?></li><?php endforeach ?></ol></nav><?php endif ?>
        <?php if ($problem !== null): ?><p role="alert" class="alert error"><?= $escape($problem) ?></p><?php endif ?>
        <?php if ($notice !== null): ?><p role="status" class="alert success"><?= $tr($notice) ?></p><?php endif ?>
        <?php if ($auth->allows('configure') && $configErrors): ?><p role="alert" class="alert error"><?= $tr('validation_failed') ?></p><?php endif ?>
        <?php if ($wizardSuccess !== null): require $webui . '/views/wizard-success.php'; endif ?>
        <?= $content ?>
        </main>
        <footer class="app-footer"><span><?= $tr('app_name') ?></span><span><?= $escape(WebUiVersion::VERSION) ?></span></footer>
        </div>
        <?php if($auth->role()!==null): ?><dialog id="command-palette" class="command-palette" aria-label="<?= $tr('quick_search') ?>"><div class="command-search"><?= Icons::svg('search') ?><input type="search" role="combobox" aria-autocomplete="list" aria-controls="command-results" aria-expanded="false" aria-label="<?= $tr('quick_search') ?>" placeholder="<?= $tr('command_placeholder') ?>" autocomplete="off"><button type="button" class="icon-button" data-command-close aria-label="<?= $tr('close') ?>"><?= Icons::svg('close') ?></button></div><div class="command-results" id="command-results" role="listbox" aria-label="<?= $tr('shell_navigation_results') ?>"></div><p class="sr-only" data-command-status role="status" aria-live="polite"></p><footer><kbd>↑ ↓</kbd> <?= $tr('command_navigate') ?> <kbd>Enter</kbd> <?= $tr('open') ?> <kbd>Esc</kbd> <?= $tr('close') ?></footer></dialog><?php endif ?>
        <div class="toast" role="status" id="ui-toast" hidden></div>
        </body></html>
        <?php
    }
}
