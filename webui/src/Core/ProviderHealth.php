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
                $error = match (true) {
                    $result['status_code'] === 401 => 'overview_auth_failed',
                    $result['status_code'] === 403 => 'overview_forbidden',
                    $type === 'letsencrypt' && str_contains($raw, 'ssh_script_failed') => 'wizard_letsencrypt_certbot_missing',
                    $type === 'letsencrypt' && (str_contains($raw, 'cannot start certbot') || str_contains($raw, 'cannot capture certbot') || str_contains($raw, 'certbot process timed out')) => 'wizard_letsencrypt_local_certbot_missing',
                    $type === 'letsencrypt' && str_contains($raw, 'ssh_auth_failed') => 'pve_ssh_auth_failed',
                    $type === 'letsencrypt' && str_contains($raw, 'ssh_host_key_mismatch') => 'pve_ssh_host_key_mismatch',
                    default => 'provider_error',
                };
            }
            return ['ok'=>$result['success'],'status'=>$result['status_code'],'duration_ms'=>round((hrtime(true)-$start)/1000000,2),'error'=>$error];
        } catch (\Throwable) {
            return ['ok'=>false,'status'=>0,'duration_ms'=>round((hrtime(true)-$start)/1000000,2),'error'=>'provider_error'];
        }
    }
}
