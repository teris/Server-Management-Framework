<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;

final class ProviderHealth
{
    public static function check(string $id, ProviderRegistry $registry): array
    {
        $start = hrtime(true);
        try {
            $provider = $registry->get($id);
            if ($provider === null) return ['ok'=>false,'status'=>0,'duration_ms'=>0,'error'=>'provider_not_found'];
            $response = match ($id) {
                'proxmox' => $provider->request('GET', '/version'), 'portainer' => $provider->listEnvironments(),
                'ispconfig' => $provider->rpc('server_get_all'), 'nextcloud' => $provider->request('GET', '/ocs/v2.php/cloud/user'),
                'opensearch' => $provider->clusterHealth(), 'docker' => $provider->version(),
                'ovh' => $provider->request('GET', '/auth/currentCredential'), 'opengamepanel' => $provider->rpc('setting/get'),
                'letsencrypt' => $provider->listCertificates(),
            };
            $result = $response->jsonSerialize();
            return ['ok'=>$result['success'],'status'=>$result['status_code'],'duration_ms'=>round((hrtime(true)-$start)/1000000,2),
                'error'=>$result['success'] ? null : match ($result['status_code']) {401=>'overview_auth_failed',403=>'overview_forbidden',default=>'provider_error'}];
        } catch (\Throwable) {
            return ['ok'=>false,'status'=>0,'duration_ms'=>round((hrtime(true)-$start)/1000000,2),'error'=>'provider_error'];
        }
    }
}
