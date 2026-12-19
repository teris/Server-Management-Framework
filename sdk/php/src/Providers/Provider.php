<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\{ProviderInterface, ResponseInterface, TransportInterface};
use Smf\Sdk\Http\{Response, SoapClientWrapper, UnifiedRestClient};

abstract class Provider implements ProviderInterface
{
    protected const ID = '';
    private TransportInterface $transport;
    private ?string $ogpToken = null;

    public function __construct(protected readonly array $config, ?TransportInterface $transport = null)
    {
        $this->transport = $transport ?? new UnifiedRestClient($config);
    }

    public function supportsOperation(array $operation): bool
    {
        $protocol = $this->config['protocol'] ?? 'sentry';
        if (isset($operation['protocol']) && $operation['protocol'] !== $protocol) {
            return false;
        }
        if (static::ID === 'opengamepanel' && str_starts_with($operation['path'], 'bridge/')) {
            return isset($this->config['auth']['bridge_key']);
        }
        if (static::ID === 'letsencrypt' && $protocol === 'sentry'
            && str_ends_with($operation['path'], '/renewal')) {
            return isset($this->config['auth']['control_token']);
        }
        return true;
    }

    public function request(string $method, string $endpoint, mixed $payload = null, array $query = [], array $headers = []): ResponseInterface
    {
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)
            || !preg_match('~^/(?!/)[^\x00-\x20\x7f#\\\\]*$~D', $endpoint)) {
            return Response::failure('Expected a supported HTTP method and an origin-relative endpoint');
        }
        if (static::ID === 'letsencrypt' && ($this->config['protocol'] ?? '') === 'certbot') {
            return (new Certbot($this->config))->request($method, $endpoint, is_object($payload) ? (array) $payload : $payload);
        }
        if (static::ID === 'letsencrypt' && ($this->config['protocol'] ?? '') === 'ssh') {
            return (new CertbotSsh($this->config))->request($method, $endpoint, is_object($payload) ? (array) $payload : $payload);
        }
        if (static::ID === 'docker' && ($this->config['protocol'] ?? '') === 'ssh') {
            return (new DockerSsh($this->config))->request(
                $method,
                $endpoint,
                is_object($payload) ? (array) $payload : $payload,
                $query,
                $headers
            );
        }
        $url = rtrim($this->config['endpoint'], '/') . $endpoint;
        if ($query) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $auth = $this->config['auth'] ?? [];
        $headers = $this->headers($headers);
        if (static::ID === 'portainer' && $method === 'POST' && explode('?', $endpoint, 2)[0] === '/endpoints'
            && !isset($headers['content-type']) && (is_array($payload) || is_object($payload))) {
            try {
                [$payload, $headers['content-type']] = $this->multipart((array) $payload);
            } catch (\JsonException | \InvalidArgumentException) {
                return Response::failure('Invalid multipart payload');
            }
        }
        $headers['content-type'] ??= in_array(static::ID, ['proxmox', 'nextcloud'], true)
            ? 'application/x-www-form-urlencoded' : 'application/json';
        try {
            $form = is_string($headers['content-type']) && strcasecmp(trim(explode(';', $headers['content-type'], 2)[0]), 'application/x-www-form-urlencoded') === 0;
            $body = $payload === null || is_string($payload) ? $payload : (
                $form ? http_build_query($payload, '', '&', PHP_QUERY_RFC3986)
                    : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );
        } catch (\JsonException | \TypeError) {
            return Response::failure('Invalid request payload');
        }
        switch (static::ID) {
            case 'proxmox':
                $headers['authorization'] = 'PVEAPIToken=' . $auth['token_id'] . '=' . $auth['token_secret'];
                break;
            case 'nextcloud':
                $headers['ocs-apirequest'] = 'true';
                // Provisioning writes default to form encoding.
                // Serverinfo and provisioning reads explicitly request JSON.
                if (str_starts_with($endpoint, '/ocs/')) {
                    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $options);
                    if (!array_key_exists('format', $options)) {
                        $url .= (str_contains($url, '?') ? '&' : '?') . 'format=json';
                    }
                }
                // Both OCS and OpenSearch support Basic authentication.
                $headers['authorization'] = 'Basic ' . base64_encode($auth['username'] . ':' . $auth['password']);
                break;
            case 'opensearch':
                if (isset($auth['token'])) {
                    $headers['authorization'] = 'Bearer ' . $auth['token'];
                } elseif (isset($auth['username'])) {
                    $headers['authorization'] = 'Basic ' . base64_encode($auth['username'] . ':' . $auth['password']);
                }
                break;
            case 'portainer':
                $headers['x-api-key'] = $auth['api_key'];
                break;
            case 'letsencrypt':
                $control = $method !== 'GET' || str_ends_with(explode('?', $endpoint, 2)[0], '/renewal');
                $token = $auth[$control ? 'control_token' : 'inventory_token'] ?? null;
                if (!$token) {
                    return Response::failure('Certbot control token is required');
                }
                $headers['authorization'] = 'Bearer ' . $token;
                break;
            case 'ovh':
                $time = $this->send('GET', rtrim($this->config['endpoint'], '/') . '/auth/time', null, []);
                $timestamp = $time->jsonSerialize()['data'];
                if (!$time->jsonSerialize()['success'] || (!is_int($timestamp) && !is_string($timestamp) || !ctype_digit((string) $timestamp))) {
                    return Response::failure('Cannot obtain OVH API time');
                }
                $headers['x-ovh-application'] = $auth['application_key'];
                $headers['x-ovh-consumer'] = $auth['consumer_key'];
                $headers['x-ovh-timestamp'] = (string) $timestamp;
                $headers['x-ovh-signature'] = '$1$' . sha1(implode('+', [
                    $auth['application_secret'], $auth['consumer_key'], $method, $url, $body ?? '', $timestamp,
                ]));
                break;
        }
        $response = $this->send($method, $url, $body, $headers);
        if (static::ID !== 'nextcloud') {
            return $response;
        }
        $result = $response->jsonSerialize();
        if (isset($result['data']['ocs']['meta'])) {
            $ocs = $result['data']['ocs'];
            $code = (string) ($ocs['meta']['statuscode'] ?? '');
            $success = $result['success'] && ($ocs['meta']['status'] ?? '') === 'ok';
            return new Response($success, $result['status_code'], $ocs['data'] ?? null, $success ? null : "OCS error $code", $result['raw']);
        }
        return $response;
    }

    public function rpc(string $operation, array $parameters = []): ResponseInterface
    {
        $base = rtrim($this->config['endpoint'] ?? '', '/');
        $auth = $this->config['auth'] ?? [];
        if (static::ID === 'opengamepanel' && preg_match('~^[a-zA-Z0-9_]+/[a-zA-Z0-9_]+$~D', $operation)) {
            $bridge = str_starts_with($operation, 'bridge/');
            if ($bridge && !isset($auth['bridge_key'])) {
                return Response::failure('OGP bridge is not configured');
            }
            unset($parameters['token'], $parameters['bridge_key'], $parameters['user'], $parameters['password'], $parameters['username']);
            $script = $bridge ? ($this->config['bridge_path'] ?? '/smf_ogp_bridge.php') : ($this->config['rpc_path'] ?? '/ogp_api.php');
            $headers = $this->headers(['content-type' => 'application/x-www-form-urlencoded']);
            if ($operation === 'token/create') {
                if (!isset($auth['username'], $auth['password'])) {
                    return Response::failure('OGP username and password are required');
                }
                $parameters = ['user' => $auth['username'], 'password' => $auth['password']] + $parameters;
                $created = $this->unwrap(
                    $this->send('POST', $base . $script . '?token/create', http_build_query($parameters, '', '&', PHP_QUERY_RFC3986), $headers),
                    'status', '200', 'message', 'OGP'
                );
                $payload = $created->jsonSerialize();
                if ($payload['success'] && is_string($payload['data'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $payload['data'])) {
                    $this->ogpToken = $payload['data'];
                    return $created;
                }
                $this->ogpToken = null;
                return new Response(false, $payload['status_code'], $payload['data'] ?? null, 'OGP authentication failed', $payload['raw'] ?? '');
            }
            $token = $this->ogpSessionToken();
            if ($token === null) {
                return Response::failure('OGP authentication failed');
            }
            $parameters = ($bridge ? ['bridge_key' => $auth['bridge_key']] : []) + ['token' => $token] + $parameters;
            $response = $this->send('POST', $base . $script . '?' . $operation, http_build_query($parameters, '', '&', PHP_QUERY_RFC3986), $headers);
            $result = $response->jsonSerialize();
            if ($operation === 'setting/get' && $result['success'] && is_scalar($result['data'])) {
                return (string) $result['data'] === '-1'
                    ? new Response(false, $result['status_code'], $result['data'], 'OGP operation failed', $result['raw'])
                    : $response;
            }
            return $this->unwrap($response, 'status', '200', 'message', 'OGP');
        }
        if (static::ID !== 'ispconfig' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $operation)) {
            return Response::failure('Unsupported RPC operation');
        }
        $soap = ($this->config['protocol'] ?? 'json') === 'soap';
        try {
            $login = $this->ispconfig('login', ['username' => $auth['username'], 'password' => $auth['password']], $soap);
            $result = $login->jsonSerialize();
            if (!$result['success']) {
                return $login;
            }
            if (!is_string($result['data']) || $result['data'] === '') {
                return Response::failure('Invalid ISPConfig session');
            }
            try {
                return $this->ispconfig($operation, ['session_id' => $result['data']] + $parameters, $soap);
            } finally {
                $this->ispconfig('logout', ['session_id' => $result['data']], $soap);
            }
        } catch (\JsonException) {
            return Response::failure('Invalid ISPConfig RPC payload');
        }
    }

    private function ispconfig(string $operation, array $parameters, bool $soap): ResponseInterface
    {
        if ($soap) {
            return (new SoapClientWrapper($this->config, $this->transport))->call($operation, $parameters);
        }
        $response = $this->send('POST', rtrim($this->config['endpoint'], '/') . '?' . rawurlencode($operation),
            json_encode((object) $parameters, JSON_THROW_ON_ERROR), $this->headers(['content-type' => 'application/json']));
        return $this->unwrap($response, 'code', 'ok', 'response', 'ISPConfig');
    }

    private function ogpSessionToken(): ?string
    {
        if ($this->ogpToken !== null) {
            return $this->ogpToken;
        }
        $auth = $this->config['auth'] ?? [];
        if (isset($auth['token']) && is_string($auth['token']) && $auth['token'] !== '') {
            return $this->ogpToken = $auth['token'];
        }
        $created = $this->rpc('token/create');
        $payload = $created->jsonSerialize();
        return $payload['success'] && is_string($payload['data'] ?? null) ? $payload['data'] : null;
    }

    private function unwrap(ResponseInterface $response, string $field, string $expected, string $dataField, string $label): ResponseInterface
    {
        $result = $response->jsonSerialize();
        if (!$result['success']) {
            return $response;
        }
        $data = $result['data'];
        $success = is_array($data) && (string) ($data[$field] ?? '') === $expected;
        return new Response($success, $result['status_code'], $success ? ($data[$dataField] ?? null) : $data,
            $success ? null : "$label operation failed", $result['raw']);
    }

    private function multipart(array $fields): array
    {
        $boundary = 'smf-' . bin2hex(random_bytes(24));
        $parts = [];
        foreach ($fields as $name => $value) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', (string) $name)) {
                throw new \InvalidArgumentException('Invalid multipart field name');
            }
            $value = is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);
            $parts[] = "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        return [implode('', $parts) . "--$boundary--\r\n", "multipart/form-data; boundary=$boundary"];
    }

    private function headers(array $headers): array
    {
        return array_change_key_case($headers) + array_change_key_case($this->config['headers'] ?? []) + ['accept' => 'application/json'];
    }

    private function send(string $method, string $url, ?string $body, array $headers): ResponseInterface
    {
        foreach ($headers as $key => $value) {
            if (!preg_match('/^[A-Za-z0-9!#$%&\x27*+.^_`|~-]+$/D', (string) $key) || !is_string($value)
                || preg_match('/[\x00-\x1f\x7f]/', $value) || in_array($key, ['host', 'transfer-encoding', 'content-length'], true)) {
                return Response::failure('Invalid or reserved HTTP header');
            }
        }
        return $this->transport->send($method, $url, $body, $headers);
    }
}
