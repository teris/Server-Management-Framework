<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, View};

return static function (array $route, Auth $auth, array $catalog, bool $submitted, array $providerRoutes): void {
    $response = $error = null;
    $providerId = $method = $endpoint = '';
    if ($submitted) {
        try {
            $providerId = View::text('provider');
            $provider = $providerRoutes[$providerId]['provider_instance'] ?? null;
            if ($provider === null) {
                http_response_code(404);
                throw new InvalidArgumentException('Provider nicht verfügbar.');
            }
            $method = View::text('method');
            $endpoint = View::text('endpoint');
            if ($method === 'RPC') {
                $response = $provider->rpc($endpoint, View::object('payload'));
            } else {
                $content = View::text('payload');
                $payload = $content === '' ? null : $content;
                if ($payload !== null && View::text('encoding') === 'json') {
                    $payload = json_decode($payload, false, flags: JSON_THROW_ON_ERROR);
                    if ($payload === null || is_string($payload)) {
                        $payload = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }
                $response = $provider->request($method, $endpoint, $payload, View::object('query'), View::object('headers'));
            }
        } catch (InvalidArgumentException | JsonException $exception) {
            $error = $exception->getMessage();
        }
    }
    require $route['directory'] . '/view.php';
};
