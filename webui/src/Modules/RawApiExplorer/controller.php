<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, Auth, CodeGenerator, DatabaseManager, QueryAssistant, RawCollections, ReadCache, RequestHistory, ResponseDiff, ResponsePreview, View};
use Smf\Sdk\Registry\ProviderRegistry;

return static function (array $route, Auth $auth, array $catalog, bool $submitted, array $providerRoutes, ?ProviderRegistry $registry = null, mixed $inventory = null, ?DatabaseManager $database = null): void {
    if (!$auth->allows('raw')) {
        throw new RuntimeException('action_forbidden');
    }
    if (($_GET['tab'] ?? '') === 'query' && $registry !== null && $database !== null) {
        QueryAssistant::show($auth, $registry, $catalog, $providerRoutes, $database, $submitted);
        return;
    }

    $response = $error = null;
    $responseDiff = null;
    $providerId = $method = $endpoint = '';
    $elapsed = null;
    $examples = null;
    $responsePreview = null;
    $expandToken = null;
    $formQuery = $_POST['query'] ?? '';
    $formHeaders = $_POST['headers'] ?? '';
    $formPayload = $_POST['payload'] ?? '';
    $started = hrtime(true);

    if ($submitted) {
        $action = View::text('action');
        if ($action === 'expand_response') {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            $stored = $_SESSION['raw_response_expand'] ?? null;
            $token = View::text('expand_token');
            if (
                !is_array($stored)
                || ($stored['owner'] ?? '') !== $auth->username()
                || !is_string($stored['token'] ?? null)
                || !hash_equals($stored['token'], $token)
                || time() - (int) ($stored['created'] ?? 0) > 600
            ) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => t('raw_response_expand_expired')], JSON_THROW_ON_ERROR);
                exit;
            }
            echo json_encode(['success' => true, 'data' => ['body' => $stored['body']]], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
    }

    if ($submitted && $database !== null) {
        $action = View::text('action');
        if ($action === 'save_collection') {
            try {
                RawCollections::save(
                    $database,
                    $auth->username(),
                    View::text('collection_name'),
                    View::text('provider'),
                    View::text('method'),
                    View::text('endpoint'),
                    View::text('visibility') !== '' ? View::text('visibility') : 'private',
                    $auth->role() === 'admin'
                );
                $_SESSION['notice'] = 'raw_collection_saved';
                header('Location: ?route=raw', true, 303);
                return;
            } catch (RuntimeException $exception) {
                $error = View::error($exception);
                http_response_code(400);
            }
        } elseif ($action === 'delete_collection') {
            try {
                ActionPolicy::confirmation();
                RawCollections::delete($database, $auth->username(), View::text('collection_id'));
                $_SESSION['notice'] = 'raw_collection_deleted';
                header('Location: ?route=raw', true, 303);
                return;
            } catch (RuntimeException $exception) {
                $error = View::error($exception);
                http_response_code(400);
            }
        } elseif ($action === 'response_diff') {
            try {
                $left = RequestHistory::snapshot($database, $auth->username(), View::text('diff_left'));
                $right = RequestHistory::snapshot($database, $auth->username(), View::text('diff_right'));
                if ($left === null || $right === null) {
                    throw new RuntimeException('raw_diff_missing');
                }
                $responseDiff = ResponseDiff::compare($left, $right);
            } catch (RuntimeException $exception) {
                $error = View::error($exception);
                http_response_code(400);
            }
        }
    }

    if ($submitted && ($error === null) && (!isset($action) || $action === '' || $action === 'request')) {
        try {
            $providerId = View::text('provider');
            $provider = $providerRoutes[$providerId]['provider_instance'] ?? null;
            if ($provider === null) {
                http_response_code(404);
                throw new RuntimeException('provider_not_found');
            }
            $method = View::text('method');
            if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'RPC'], true)) {
                throw new RuntimeException('method_unavailable');
            }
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
            $formQuery = json_encode(RequestHistory::redact($parsedQuery), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            $formHeaders = json_encode(RequestHistory::redactHeaders($parsedHeaders), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if ($method === 'RPC') {
                $payloadObject = View::object('payload');
                $formPayload = json_encode(RequestHistory::redact($payloadObject), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                $response = $provider->rpc($endpoint, $payloadObject);
                $examples = CodeGenerator::examples($providerId, $method, $endpoint, $payloadObject, $parsedQuery, $parsedHeaders);
            } else {
                $content = View::text('payload');
                $payload = $content === '' ? null : $content;
                if ($payload !== null && View::text('encoding') === 'json') {
                    $payload = json_decode($payload, false, flags: JSON_THROW_ON_ERROR);
                    if ($payload === null || is_string($payload)) {
                        $payload = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }
                if (is_array($payload) || is_object($payload)) {
                    $formPayload = json_encode(RequestHistory::redact($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                } elseif (is_string($content) && $content !== '') {
                    $formPayload = '[redacted raw body]';
                }
                $response = $provider->request($method, $endpoint, $payload, $parsedQuery, $parsedHeaders);
                $examples = CodeGenerator::examples($providerId, $method, $endpoint, $payload ?? null, $parsedQuery, $parsedHeaders);
            }
            ReadCache::clear();
            $elapsed = (hrtime(true) - $started) / 1000000;
            $serialized = $response->jsonSerialize();
            $responsePreview = ResponsePreview::prepare($serialized);
            if ($responsePreview['truncated'] && $responsePreview['full'] === null) {
                $expandToken = bin2hex(random_bytes(16));
                $_SESSION['raw_response_expand'] = [
                    'owner' => $auth->username(),
                    'token' => $expandToken,
                    'body' => json_encode(
                        $serialized,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
                    ),
                    'created' => time(),
                ];
            } else {
                unset($_SESSION['raw_response_expand']);
            }
            if ($database !== null) {
                RequestHistory::record(
                    $database,
                    $auth->username(),
                    $providerId,
                    $method,
                    $endpoint,
                    $serialized['status_code'],
                    $elapsed,
                    ResponseDiff::snapshotFromResult($serialized)
                );
            }
            $_SESSION['raw_last_call'] = [
                'owner' => $auth->username(),
                'provider' => $providerId,
                'method' => $method,
                'endpoint' => explode('?', $endpoint, 2)[0],
                'examples' => $examples,
                'created' => time(),
            ];
        } catch (InvalidArgumentException | JsonException | RuntimeException $exception) {
            $error = View::error($exception);
            if (http_response_code() !== 404) {
                http_response_code(400);
            }
        }
    }

    if ($examples === null && isset($_SESSION['raw_last_call']) && is_array($_SESSION['raw_last_call'])) {
        $last = $_SESSION['raw_last_call'];
        if (($last['owner'] ?? '') === $auth->username() && time() - (int) ($last['created'] ?? 0) < 3600 && is_array($last['examples'] ?? null)) {
            $examples = $last['examples'];
        }
    }

    $history = $database === null ? [] : RequestHistory::rows($database, $auth->username());
    $collections = $database === null ? [] : RawCollections::rows($database, $auth->username());
    require $route['directory'] . '/view.php';
};
