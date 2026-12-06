<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/AgentRelease.php';

final class MonitorInstaller
{
    public static function download(): never
    {
        $package = self::package();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="framework-agent.sh"');
        echo $package;
        exit;
    }

    public static function package(): string
    {
        $directory = dirname(__DIR__, 2) . '/integrations/monitor-agent';
        $installer = <<<'SH'
#!/bin/sh
set -eu
[ "$#" -eq 1 ] || { echo "Aufruf: sudo sh framework-agent.sh agent.json | --upgrade | --remove | --status" >&2; exit 2; }
[ "$(id -u)" -eq 0 ] || { echo "Root-Rechte erforderlich." >&2; exit 1; }
umask 077
staging=$(mktemp -d)
trap 'rm -rf -- "$staging"' EXIT

SH;
        $files = ['agent.py', 'tls.py', 'manage.sh', 'host_probes.py', 'certificate_archive.py', 'upgrade.py', 'version.txt',
            'framework-monitor-agent.service', 'framework-monitor-probes.service', 'framework-monitor-probes.timer',
            'framework-monitor-update.service', 'framework-monitor-update.timer'];
        $payload = [];
        foreach ($files as $name) {
            $data = file_get_contents($directory . '/' . $name);
            if ($data === false) throw new RuntimeException('Agentenpaket unvollständig.');
            $payload[$name] = $data;
        }
        $release = AgentRelease::load();
        if ($release) $payload['release-public.pem'] = $release['public_key'];
        foreach ($payload as $name => $data) {
            $installer .= 'base64 -d > "$staging/' . $name . '" ' . "<<'SMF_FILE'\n"
                . chunk_split(base64_encode($data), 76, "\n") . "SMF_FILE\n";
        }

        return $installer . <<<'SH'

case "$1" in
  --upgrade)
    cp /etc/framework-monitor-agent/config.json "$staging/agent.json"
    sh "$staging/manage.sh" install "$staging/agent.json"
    ;;
  --remove) sh "$staging/manage.sh" remove ;;
  --status) sh "$staging/manage.sh" status ;;
  *) sh "$staging/manage.sh" install "$1" ;;
esac

SH;
    }
}
