<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, Auth, CodeGenerator, DatabaseManager, QueryAssistant, ReadCache, RequestHistory, View};
use Smf\Sdk\Registry\ProviderRegistry;

return static function (array $route, Auth $auth, array $catalog, bool $submitted, array $providerRoutes, ?ProviderRegistry $registry = null, mixed $inventory = null, ?DatabaseManager $database = null): void {
    if (($_GET['tab'] ?? '') === 'query' && $registry !== null && $database !== null) {
        QueryAssistant::show($auth,$registry,$catalog,$providerRoutes,$database,$submitted);
        return;
    }
    $response = $error = null;
    $providerId = $method = $endpoint = '';
    $elapsed = null; $examples = null; $started = hrtime(true);
    if ($submitted) {
        try {
            $providerId = View::text('provider');
            $provider = $providerRoutes[$providerId]['provider_instance'] ?? null;
            if ($provider === null) {
                http_response_code(404);
                throw new RuntimeException('provider_not_found');
            }
            $method = View::text('method');
            if (!in_array($method,['GET','POST','PUT','PATCH','DELETE','RPC'],true)) throw new RuntimeException('method_unavailable');
            $endpoint = View::text('endpoint');
            $read = $method === 'GET';
            if ($method === 'RPC') {
                foreach ($catalog[$providerId]['operations'] ?? [] as $operation) {
                    if ($operation['method'] === 'RPC' && $operation['path'] === $endpoint && ($operation['read_only'] ?? false)) {
                        $read = true;
                        break;
                    }
                }
            }
            if (!$read) {
                ActionPolicy::write($auth);
            }
            $parsedQuery = View::object('query');
            $parsedHeaders = View::object('headers');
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
                $response = $provider->request($method, $endpoint, $payload, $parsedQuery, $parsedHeaders);
            }
            ReadCache::clear();
            $elapsed = (hrtime(true)-$started)/1000000;
            $examples = CodeGenerator::examples($providerId,$method,$endpoint,$method==='RPC'?View::object('payload'):($payload??null),$parsedQuery,$parsedHeaders);
            if ($database !== null) RequestHistory::record($database,$auth->username(),$providerId,$method,$endpoint,$response->jsonSerialize()['status_code'],$elapsed);
        } catch (InvalidArgumentException | JsonException | RuntimeException $exception) {
            $error = View::error($exception);
            if (http_response_code() !== 404) http_response_code(400);
        }
    }
    $history = $database === null ? [] : RequestHistory::rows($database,$auth->username());
    require $route['directory'] . '/view.php';
};
