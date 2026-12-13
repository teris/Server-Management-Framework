<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class ProviderController
{
    public static function show(array $route, Auth $auth, array $catalog, bool $submitted): void
    {
        $provider = $route['provider_instance'];
        $operations = array_filter($catalog[$route['provider']]['operations'], static fn (array $operation): bool =>
            $provider->supportsOperation($operation)
            && ($auth->allows('operate') || $operation['method'] === 'GET' || ($operation['read_only'] ?? false)));
        $response = $error = null;
        $selected = '';
        if ($submitted) {
            try {
                $selected = View::text('operation');
                $operation = $operations[$selected] ?? throw new \RuntimeException('operation_unavailable');
                if ($operation['method'] !== 'GET' && !($operation['read_only'] ?? false)) {
                    ActionPolicy::write($auth);
                }
                $payload = ($operation['body'] ?? false) ? View::object('payload') : [];
                if ($operation['method'] === 'RPC') {
                    $response = $provider->rpc($operation['path'], $payload);
                } else {
                    $params = View::object('path_parameters');
                    $path = preg_replace_callback('/\{([a-z_]+)\}/', static function (array $match) use ($params): string {
                        $value = $params[$match[1]] ?? null;
                        if ((!is_string($value) && !is_int($value)) || in_array((string) $value, ['', '.', '..'], true)) {
                            throw new \RuntimeException('resource_validation');
                        }
                        return rawurlencode((string) $value);
                    }, $operation['path']);
                    $query = $auth->allows('operate') ? View::object('query') : [];
                    $response = $provider->request($operation['method'], $path,
                        ($operation['body'] ?? false) ? $payload : null, $query + ($operation['query'] ?? []));
                }
                ReadCache::clear();
            } catch (\InvalidArgumentException | \JsonException | \RuntimeException $exception) {
                $error = View::error($exception);
                http_response_code(400);
            }
        }
        require dirname(__DIR__) . '/Modules/provider-view.php';
    }
}
