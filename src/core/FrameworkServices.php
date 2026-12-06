<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

/** Services for server-side callers bootstrapped by framework.php. */
final class FrameworkServices
{
    public static function endpointTester(): EndpointTester
    {
        require_once __DIR__ . '/EndpointTester.php';
        return new EndpointTester();
    }

    public static function portainer(): PortainerInventory
    {
        require_once __DIR__ . '/PortainerInventory.php';
        return new PortainerInventory();
    }

    public static function monitoring(): MonitorInventory
    {
        require_once __DIR__ . '/MonitorInventory.php';
        return new MonitorInventory();
    }

    public static function monitorJobs(): MonitorJobs
    {
        require_once __DIR__ . '/MonitorJobs.php';
        return new MonitorJobs();
    }

    public static function agentOperations(): array
    {
        require_once __DIR__ . '/AgentActions.php';
        return AgentActions::OPERATIONS;
    }

    public static function agentInstaller(): string
    {
        require_once __DIR__ . '/MonitorInstaller.php';
        return MonitorInstaller::package();
    }

    public static function certbot(): CertbotDashboard
    {
        require_once __DIR__ . '/CertbotDashboard.php';
        return new CertbotDashboard();
    }

    public static function certificateCleanupScript(): string
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents($root . '/integrations/monitor-agent/certificate_archive.py');
        $command = file_get_contents($root . '/integrations/certificates/cleanup.py');
        if ($source === false || $command === false) {
            throw new RuntimeException('Bereinigungsskript nicht verfügbar.');
        }
        return "#!/usr/bin/env python3\n" . $source . "\n" . $command;
    }

    public static function checkHttpsCertificate(string $domain): array
    {
        require_once __DIR__ . '/CertificateProbe.php';
        return CertificateProbe::check($domain);
    }
}
