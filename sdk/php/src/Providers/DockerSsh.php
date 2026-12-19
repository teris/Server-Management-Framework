<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Host\HostExecution;
use Smf\Sdk\Http\Response;

/** Remote Docker Engine API over SSH (curl --unix-socket on the target host). */
final class DockerSsh
{
    public function __construct(private readonly array $config) {}

    public function request(string $method, string $endpoint, mixed $payload, array $query = [], array $headers = []): Response
    {
        $path = explode('?', $endpoint, 2)[0];
        if ($query !== []) {
            $path .= (str_contains($path, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        if (!preg_match('#^/[A-Za-z0-9._~!$&\'()*+,;=:@%/?=-]{0,1023}$#D', $path) || str_contains($path, '..')) {
            return Response::failure('Invalid Docker API path');
        }
        $auth = $this->config['auth'] ?? [];
        $port = filter_var($auth['port'] ?? '22', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false || !isset($auth['host'], $auth['username'], $auth['fingerprint'])) {
            return Response::failure('SSH host, username and fingerprint are required');
        }
        if (($auth['password'] ?? '') === '' && ($auth['private_key'] ?? '') === '') {
            return Response::failure('SSH password or private key is required');
        }
        $socket = $this->config['socket'] ?? '/var/run/docker.sock';
        if (!is_string($socket) || !str_starts_with($socket, '/') || str_contains($socket, '..')) {
            return Response::failure('Invalid Docker socket path');
        }
        $body = null;
        if ($payload !== null) {
            try {
                $body = is_string($payload)
                    ? $payload
                    : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } catch (\JsonException) {
                return Response::failure('Invalid request payload');
            }
            if (strlen($body) > 1_048_576) {
                return Response::failure('Request body too large');
            }
        }
        $headerList = [];
        foreach ($headers as $key => $value) {
            if (!is_string($key) || !is_string($value)
                || !preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/D', $key)
                || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                return Response::failure('Invalid or reserved HTTP header');
            }
            if (in_array(strtolower($key), ['host', 'content-length', 'transfer-encoding'], true)) {
                continue;
            }
            $headerList[] = $key . ': ' . $value;
        }
        if ($body !== null && !array_filter($headerList, static fn ($line) => str_starts_with(strtolower($line), 'content-type:'))) {
            $headerList[] = 'Content-Type: application/json';
        }
        $options = [
            'host' => $auth['host'],
            'port' => $port,
            'username' => $auth['username'],
            'fingerprint' => $auth['fingerprint'],
            'socket' => $socket,
            'method' => strtoupper($method),
            'path' => $path,
            'headers' => $headerList,
            'body' => $body,
            'timeout' => (int) ($this->config['timeout'] ?? 60),
        ];
        if (($auth['private_key'] ?? '') !== '') {
            $options['private_key'] = $auth['private_key'];
            if (($auth['passphrase'] ?? '') !== '') {
                $options['passphrase'] = $auth['passphrase'];
            }
        } else {
            $options['password'] = $auth['password'];
        }
        $reply = HostExecution::request('docker', $options);
        $result = $reply->jsonSerialize();
        if (!$result['success']) {
            return $reply;
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $status = (int) ($data['http_status'] ?? 0);
        $raw = (string) ($data['output'] ?? '');
        return Response::http($status > 0 ? $status : 502, $raw);
    }
}
