<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/sys.conf.php';
require_once dirname(__DIR__) . '/core/Security.php';
require_once dirname(__DIR__) . '/core/FrameworkServices.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    HttpSecurity::guardMonitorIngest();
    $monitor = FrameworkServices::monitoring();
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : ($_SERVER['HTTP_X_SMF_AGENT_TOKEN'] ?? '');
    $agent = $monitor->authenticate($token);
    if (!$agent) HttpSecurity::abort(401, 'Ungültiger Agentenschlüssel.');
    if (!isPluginEnabled('monitor')) HttpSecurity::abort(503, 'Das Servermonitor-Modul ist deaktiviert.');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['download'] ?? '') === 'agent') {
        require_once dirname(__DIR__) . '/core/MonitorInstaller.php';
        MonitorInstaller::download();
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['download'] ?? '') === 'release') {
        $release = AgentRelease::load();
        if (!$release || $release['digest'] !== ($_GET['digest'] ?? null) ||
            !FrameworkServices::monitorJobs()->permitsAgentDownload($agent['id'], $_GET['job'] ?? null, $release['digest'])) {
            HttpSecurity::abort(404, 'Agentenpaket für diesen Auftrag nicht verfügbar.');
        }
        header('Content-Type: application/octet-stream');
        echo $release['document'];
        exit;
    }
    $operation = null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $size = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($size > 512000) HttpSecurity::abort(413, 'Agentenbericht zu groß.');
        $data = file_get_contents('php://input', false, null, 0, 512001);
        if (!$data || strlen($data) > 512000) HttpSecurity::abort(400, 'Ungültiger Agentenbericht.');
        $report = json_decode($data, true, 32, JSON_THROW_ON_ERROR);
        $monitor->save($agent, $report);
        $operation = FrameworkServices::monitorJobs()->acceptReport($agent, $report, isPluginEnabled('certificates'));
    }
    echo HttpSecurity::encode(['interval' => 60, 'disabled' => $agent['disabled'], 'operation' => $operation]);
} catch (SecurityViolation $error) {
    HttpSecurity::abort($error->getCode(), $error->getMessage());
} catch (JsonException|InvalidArgumentException $error) {
    HttpSecurity::abort(400, 'Ungültiger Agentenbericht.');
} catch (Throwable $error) {
    error_log('Monitor ingest failed: ' . get_class($error));
    HttpSecurity::abort(503, 'Der Agentenbericht konnte nicht verarbeitet werden.');
}
