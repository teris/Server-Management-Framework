<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/sys.conf.php';
require_once dirname(__DIR__) . '/core/DatabaseManager.php';
require_once dirname(__DIR__) . '/auth_handler.php';
require_once dirname(__DIR__) . '/core/FrameworkServices.php';
require_once dirname(__DIR__) . '/core/MonitorInstaller.php';
require_once dirname(__DIR__) . '/core/ResourceAccess.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    Identity::requireIdentity('backend', true);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET' && ($_GET['view'] ?? '') === 'portainer') {
        ResourceAccess::requireLegacyModule('portainer');
        session_write_close();
        echo HttpSecurity::encode(FrameworkServices::portainer()->inventory());
        exit;
    }
    if ($method === 'POST' && ($_POST['action'] ?? '') === 'portainer-save') {
        ResourceAccess::requireLegacyModule('portainer');
        HttpSecurity::requireCsrf();
        session_write_close();
        echo HttpSecurity::encode(FrameworkServices::portainer()->configure($_POST['origin'] ?? null, $_POST['portainer_token'] ?? null));
        exit;
    }
    ResourceAccess::requireLegacyModule('monitor');
    $monitor = FrameworkServices::monitoring();
    $jobs = FrameworkServices::monitorJobs();
    if ($method === 'GET') {
        if (($_GET['download'] ?? '') === 'agent') {
            MonitorInstaller::download();
        }
        $view = $_GET['view'] ?? '';
        if ($view === 'agent-release') {
            session_write_close();
            $id = $_GET['server'] ?? null;
            $server = is_string($id) ? (array_column($monitor->servers(), null, 'id')[$id] ?? null) : null;
            if (!$server) HttpSecurity::abort(404, 'Server nicht gefunden.');
            $release = AgentRelease::load();
            $installed = $server['agent_release'];
            $recent = array_slice($jobs->list($id, 'agent'), 0, 3);
            $state = match (true) {
                !$server['seen'], $server['status'] === 'offline' => 'offline',
                !$release => 'unpublished',
                empty($installed['release_key']) => 'bootstrap',
                $installed['release_key'] !== $release['release_key'] => 'untrusted',
                AgentRelease::canUpgrade($installed, $release) => 'available',
                default => 'current',
            };
            echo HttpSecurity::encode(['state' => $state, 'installed' => $installed['version'] ?? null,
                'available' => $release['version'] ?? null, 'digest' => $state === 'available' ? $release['digest'] : null,
                'jobs' => $recent]);
            exit;
        }
        if (in_array($view, ['reports', 'summary'], true)) {
            session_write_close();
            require_once dirname(__DIR__) . '/inc/monitor-summary.php';
            $target = $_GET['server'] ?? null;
            $reports = [];
            foreach ($monitor->servers() as $server) {
                if ($target !== null && $server['id'] !== $target) continue;
                ob_start();
                try {
                    if ($view === 'summary') monitorSummaryMarkup($server);
                    else monitorReportMarkup($server);
                    $reports[$server['id']] = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            }
            echo HttpSecurity::encode(['reports' => $reports]);
            exit;
        }
        session_write_close();
        echo HttpSecurity::encode(['servers' => $monitor->servers(), 'jobs' => $jobs->list(), 'hosting' => $monitor->hosting()]);
        exit;
    }
    if ($method !== 'POST') {
        HttpSecurity::abort(405, 'Diese HTTP-Methode ist nicht zulässig.');
    }
    HttpSecurity::requireCsrf();
    $action = $_POST['action'] ?? '';
    if (!is_string($action)) HttpSecurity::abort(400, 'Ungültige Aktion.');

    if ($action === 'operation' && ($_POST['kind'] ?? null) === 'certificates') {
        ResourceAccess::requireLegacyModule('certificates');
        if (in_array($_POST['operation'] ?? null, ['check', 'archive', 'delete'], true)) {
            HttpSecurity::abort(400, 'Verwende die Bereinigung im Zertifikatsmodul.');
        }
    }
    session_write_close();
    $result = $action === 'operation' ? $jobs->queue($_POST) : $monitor->changeAgent($action, $_POST);
    if (isset($result['token'])) {
        // This is the one authorized display of the newly generated key.
        echo json_encode($result, JSON_THROW_ON_ERROR);
    } else {
        echo HttpSecurity::encode($result);
    }
} catch (SecurityViolation $error) {
    HttpSecurity::abort($error->getCode(), $error->getMessage());
} catch (InvalidArgumentException $error) {
    HttpSecurity::abort(400, $error->getMessage());
} catch (RuntimeException $error) {
    if (($action ?? '') === 'portainer-save') HttpSecurity::abort(502, $error->getMessage());
    error_log('Monitor administration failed: ' . get_class($error));
    HttpSecurity::abort(503, 'Die Monitor-Funktion ist derzeit nicht verfügbar.');
} catch (Throwable $error) {
    error_log('Monitor administration failed: ' . get_class($error));
    HttpSecurity::abort(503, 'Die Monitor-Funktion ist derzeit nicht verfügbar.');
}
