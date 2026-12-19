<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class ProviderHealth
{
    public static function check(string $id, ProviderRegistry $registry): array
    {
        $start = hrtime(true);
        $type = ConfigLoader::providerType($id);
        $instance = ConfigLoader::splitRuntimeKey($id)['instance'] ?? null;
        try {
            $provider = $instance !== null ? $registry->get($type, $instance) : $registry->get($id);
            if ($provider === null) return ['ok'=>false,'status'=>0,'duration_ms'=>0,'error'=>'provider_not_found'];
            $response = match ($type) {
                'proxmox' => $provider->request('GET', '/version'), 'portainer' => $provider->listEnvironments(),
                'ispconfig' => $provider->rpc('server_get_all'), 'nextcloud' => $provider->request('GET', '/ocs/v2.php/cloud/user'),
                'opensearch' => $provider->clusterHealth(), 'docker' => $provider->version(),
                'ovh' => $provider->request('GET', '/auth/currentCredential'), 'opengamepanel' => $provider->rpc('token/test'),
                'letsencrypt' => $provider->listCertificates(),
            };
            $result = $response->jsonSerialize();
            $error = null;
            if (!$result['success']) {
                $raw = strtolower((string) ($result['error'] ?? ''));
                $payload = is_array($result['data'] ?? null) ? $result['data'] : [];
                $output = strtolower((string) ($payload['output'] ?? ''));
                $exit = (int) ($payload['exit_code'] ?? -1);
                $leMissing = $exit === 127
                    || str_contains($raw, 'ssh_certbot_missing')
                    || str_contains($output, 'smf_certbot_not_found')
                    || str_contains($output, 'command not found');
                $error = match (true) {
                    $result['status_code'] === 401 => 'overview_auth_failed',
                    $result['status_code'] === 403 => 'overview_forbidden',
                    in_array($type, ['letsencrypt', 'docker'], true) && str_contains($raw, 'ssh_auth_failed') => 'pve_ssh_auth_failed',
                    in_array($type, ['letsencrypt', 'docker'], true) && str_contains($raw, 'ssh_host_key_mismatch') => 'pve_ssh_host_key_mismatch',
                    in_array($type, ['letsencrypt', 'docker'], true) && (str_contains($raw, 'ssh_timeout') || $exit === 124) => 'pve_ssh_timeout',
                    $type === 'letsencrypt' && $leMissing => 'wizard_letsencrypt_certbot_missing',
                    $type === 'letsencrypt' && (str_contains($raw, 'ssh_script_failed') || $result['status_code'] === 400) => 'wizard_letsencrypt_certbot_failed',
                    $type === 'letsencrypt' && (str_contains($raw, 'cannot start certbot') || str_contains($raw, 'cannot capture certbot') || str_contains($raw, 'certbot process timed out')) => 'wizard_letsencrypt_local_certbot_missing',
                    $type === 'docker' && (str_contains($raw, 'ssh_curl_missing') || str_contains($output, 'smf_curl_not_found')) => 'wizard_docker_ssh_curl_missing',
                    $type === 'docker' && str_contains($raw, 'ssh_unreachable') => 'pve_ssh_probe_failed',
                    $type === 'docker' && str_contains($raw, 'ssh_invalid') => 'pve_ssh_invalid',
                    $type === 'docker' && (str_contains($raw, 'ssh_runtime') || str_contains($raw, 'ssh_dependency') || str_contains($raw, 'ssh_protocol') || str_contains($raw, 'ssh_failed')) => 'pve_ssh_failed',
                    $type === 'docker' && str_contains($raw, 'ssh_script_failed') => 'wizard_docker_ssh_api_failed',
                    $type === 'docker' && (str_contains($raw, 'http transport failed') || str_contains($raw, 'invalid docker api path')) => 'wizard_docker_unreachable',
                    $type === 'docker' && $result['status_code'] === 0 => 'wizard_docker_unreachable',
                    default => 'provider_error',
                };
            }
            return ['ok'=>$result['success'],'status'=>$result['status_code'],'duration_ms'=>round((hrtime(true)-$start)/1000000,2),'error'=>$error];
        } catch (\Throwable) {
            return ['ok'=>false,'status'=>0,'duration_ms'=>round((hrtime(true)-$start)/1000000,2),'error'=>'provider_error'];
        }
    }
}
