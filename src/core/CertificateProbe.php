<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

final class CertificateProbe
{
    public static function check(string $input): array
    {
        $host = strtolower(rtrim(trim($input), '.'));
        if (strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host)) {
            throw new InvalidArgumentException('Gib einen öffentlichen Domainnamen ohne URL oder Port ein.');
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = [];
        foreach ($records ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? '';
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) $addresses[$ip] = $ip;
        }
        if (!$addresses) throw new InvalidArgumentException('Für die Domain wurde keine öffentlich erreichbare IP-Adresse gefunden.');

        foreach (array_slice($addresses, 0, 2) as $ip) {
            // Connect to the checked public address. The original host remains the SNI and verification name.
            $certificate = self::connect($ip, $host, true);
            $verified = $certificate !== null;
            $certificate ??= self::connect($ip, $host, false);
            if ($certificate === null) continue;
            $details = openssl_x509_parse($certificate);
            if (!is_array($details) || !is_int($details['validTo_time_t'] ?? null)) continue;
            $expires = $details['validTo_time_t'];
            $issued = $details['validFrom_time_t'] ?? null;
            $issuer = $details['issuer']['CN'] ?? $details['issuer']['O'] ?? '';
            $names = preg_match_all('/(?:^|,\s*)DNS:([^,]+)/', $details['extensions']['subjectAltName'] ?? '', $matches)
                ? array_slice($matches[1], 0, 25) : [];
            return ['host' => $host, 'issuer' => $issuer, 'domains' => $names,
                'expires' => gmdate(DATE_ATOM, $expires), 'days' => (int) floor(($expires - time()) / 86400),
                'state' => $expires < time() ? 'expired' : ($issued && $issued > time() ? 'future' : ($verified ? 'valid' : 'unverified'))];
        }
        throw new RuntimeException('Port 443 antwortet für diese Domain ohne auslesbares TLS-Zertifikat.');
    }

    private static function connect(string $ip, string $host, bool $verify): ?OpenSSLCertificate
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $host, 'SNI_enabled' => true, 'capture_peer_cert' => true,
            'verify_peer' => $verify, 'verify_peer_name' => $verify,
        ]]);
        $address = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
        $socket = @stream_socket_client('tls://' . $address . ':443', $error, $message, 2, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) return null;
        try {
            $certificate = stream_context_get_options($socket)['ssl']['peer_certificate'] ?? null;
            return $certificate instanceof OpenSSLCertificate ? $certificate : null;
        } finally {
            fclose($socket);
        }
    }
}
