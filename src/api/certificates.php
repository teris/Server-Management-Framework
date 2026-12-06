<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/sys.conf.php';
require_once dirname(__DIR__) . '/core/DatabaseManager.php';
require_once dirname(__DIR__) . '/auth_handler.php';
require_once dirname(__DIR__) . '/core/FrameworkServices.php';
require_once dirname(__DIR__) . '/core/ResourceAccess.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    ResourceAccess::requireLegacyModule('certificates');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET' && ($_GET['download'] ?? '') === 'cleanup') {
        session_write_close();
        $script = FrameworkServices::certificateCleanupScript();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="smf-certificate-cleanup.py"');
        echo $script;
        exit;
    }
    if ($method === 'GET' && ($_GET['view'] ?? '') === 'local') {
        session_write_close();
        $available = isPluginEnabled('monitor');
        $servers = [];
        if ($available) {
            foreach (FrameworkServices::monitoring()->servers() as $server) {
                $server['checks'] = array_intersect_key($server['checks'], ['certificates' => true]);
                $servers[] = $server;
            }
        }
        echo HttpSecurity::encode(['available' => $available, 'servers' => $servers,
            'jobs' => $available ? array_values(array_filter(FrameworkServices::monitorJobs()->list(),
                static fn(array $job): bool => $job['kind'] === 'certificates')) : []]);
        exit;
    }
    $backend = FrameworkServices::certbot();
    if ($method === 'GET') {
        if (isset($_GET['https_host'])) {
            if (!is_string($_GET['https_host'])) HttpSecurity::abort(400, 'Ungültiger Domainname.');
            session_write_close();
            echo HttpSecurity::encode(['probe' => FrameworkServices::checkHttpsCertificate($_GET['https_host'])]);
            exit;
        }
        if (!$backend->configured()) {
            echo json_encode(['configured' => false], JSON_THROW_ON_ERROR);
            exit;
        }
        session_write_close();
        $inventory = $backend->inventory();
        $jobs = [];
        $jobsAvailable = true;
        if ($backend->canRenew()) {
            try {
                $jobs = $backend->jobs();
            } catch (RuntimeException) {
                $jobsAvailable = false;
            }
        }
        echo json_encode([
            'configured' => true, 'canRenew' => $backend->canRenew(), 'jobsAvailable' => $jobsAvailable,
            'certificates' => $inventory['certificates'] ?? [], 'nodes' => $inventory['nodes'] ?? [],
            'truncated' => !empty($inventory['truncated']), 'jobs' => $jobs,
        ], JSON_THROW_ON_ERROR);
        exit;
    }
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        HttpSecurity::abort(405, 'Diese HTTP-Methode ist nicht zulässig.');
    }
    HttpSecurity::requireCsrf();
    $id = $_POST['certificate_id'] ?? null;
    $mode = $_POST['mode'] ?? null;
    if (!is_string($id) || !in_array($mode, ['test', 'renew'], true)) {
        HttpSecurity::abort(400, 'Ungültiger Auftrag.');
    }
    session_write_close();
    $result = $backend->renew($id, $mode === 'test');
    http_response_code(202);
    echo json_encode(['id' => $result['id'] ?? null, 'status' => $result['status'] ?? 'queued'], JSON_THROW_ON_ERROR);
} catch (SecurityViolation $error) {
    HttpSecurity::abort($error->getCode(), $error->getMessage());
} catch (InvalidArgumentException $error) {
    HttpSecurity::abort(400, $error->getMessage());
} catch (RuntimeException $error) {
    HttpSecurity::abort(503, $error->getMessage());
}
