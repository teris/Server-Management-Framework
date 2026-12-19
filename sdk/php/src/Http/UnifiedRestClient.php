<?php
declare(strict_types=1);

namespace Smf\Sdk\Http;

use Smf\Sdk\Contracts\TransportInterface;

final class UnifiedRestClient implements TransportInterface
{
    public function __construct(private readonly array $config) {}

    /** Unix socket only for local Docker; never when protocol is tcp/ssh or endpoint is remote. */
    private function useUnixSocket(): bool
    {
        if (!isset($this->config['socket']) || !is_string($this->config['socket'])) {
            return false;
        }
        $protocol = (string) ($this->config['protocol'] ?? '');
        if ($protocol === 'tcp' || $protocol === 'ssh') {
            return false;
        }
        if ($protocol === 'socket') {
            return true;
        }
        $host = strtolower((string) (parse_url((string) ($this->config['endpoint'] ?? ''), PHP_URL_HOST) ?? ''));
        return $host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    public function send(string $method, string $url, ?string $body, array $headers): Response
    {
        $tls = $this->config['tls'] ?? [];
        $verify = $tls['verify_ssl'] ?? true;
        $curl = curl_init($url);
        $raw = '';
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT => $this->config['timeout'] ?? 30,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_HTTPHEADER => array_map(static fn ($key, $value) => "$key: $value", array_keys($headers), $headers),
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw): int {
                if (strlen($raw) + strlen($chunk) > 16 * 1024 * 1024) {
                    return 0;
                }
                $raw .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        foreach (['ca_bundle' => CURLOPT_CAINFO, 'client_cert' => CURLOPT_SSLCERT, 'client_key' => CURLOPT_SSLKEY] as $key => $option) {
            if (isset($tls[$key])) {
                curl_setopt($curl, $option, $tls[$key]);
            }
        }
        if ($this->useUnixSocket()) {
            curl_setopt($curl, CURLOPT_UNIX_SOCKET_PATH, $this->config['socket']);
        }
        return curl_exec($curl) === false
            ? Response::failure('HTTP transport failed (' . curl_errno($curl) . ')')
            : Response::http((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $raw);
    }
}
