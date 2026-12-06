<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

final class CertbotDashboard
{
    private readonly string $origin;
    private readonly string $inventoryToken;
    private readonly string $controlToken;

    public function __construct()
    {
        $this->origin = rtrim(self::setting('ORIGIN'), '/');
        $this->inventoryToken = self::setting('INVENTORY_TOKEN');
        $this->controlToken = self::setting('CONTROL_TOKEN');
    }

    private static function setting(string $key): string
    {
        $environment = getenv('SMF_CERTBOT_' . $key);
        if (is_string($environment) && $environment !== '') {
            return $environment;
        }
        $constant = 'Config::CERTBOT_' . $key;
        return defined($constant) ? trim((string) constant($constant)) : '';
    }

    public function configured(): bool
    {
        $url = parse_url($this->origin);
        return is_array($url) && ($url['scheme'] ?? '') === 'https' && isset($url['host'])
            && !isset($url['path']) && !isset($url['user']) && !isset($url['pass'])
            && !isset($url['query']) && !isset($url['fragment']) && filter_var($this->origin, FILTER_VALIDATE_URL) !== false
            && $this->validToken($this->inventoryToken);
    }

    public function canRenew(): bool
    {
        return $this->configured() && $this->validToken($this->controlToken) && $this->controlToken !== $this->inventoryToken;
    }

    private function validToken(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{32,160}$/D', $value) === 1;
    }

    public function inventory(): array
    {
        return $this->request('inventory', $this->inventoryToken);
    }

    public function jobs(): array
    {
        return $this->request('renewal', $this->controlToken)['jobs'] ?? [];
    }

    public function renew(string $id, bool $dryRun): array
    {
        if (!$this->canRenew() || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $id)) {
            throw new InvalidArgumentException('Dieser Erneuerungsauftrag ist nicht zulässig.');
        }
        return $this->request('renewal', $this->controlToken, ['certificateId' => $id, 'dryRun' => $dryRun]);
    }

    private function request(string $endpoint, string $token, ?array $payload = null): array
    {
        if (!$this->configured() || !$this->validToken($token) || !function_exists('curl_init')) {
            throw new RuntimeException('Die CertBot-Verbindung ist noch nicht eingerichtet.');
        }
        $body = '';
        $request = curl_init($this->origin . '/api/public/sentry/' . $endpoint);
        curl_setopt_array($request, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json', 'Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT_MS => 1200, CURLOPT_TIMEOUT_MS => 3000, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $piece) use (&$body): int {
                if (strlen($body) + strlen($piece) > 1024 * 1024) return 0;
                $body .= $piece;
                return strlen($piece);
            },
        ]);
        $caFile = self::setting('CA_FILE');
        if ($caFile !== '') {
            if (!is_file($caFile) || !is_readable($caFile)) {
                throw new RuntimeException('Die Zertifizierungsstelle für die CertBot-Verbindung ist nicht lesbar.');
            }
            curl_setopt($request, CURLOPT_CAINFO, $caFile);
        }
        if ($payload !== null) {
            curl_setopt($request, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }
        $ok = curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        curl_close($request);
        if (!$ok || $status < 200 || $status > 299) {
            throw new RuntimeException('CertBot-WebUI antwortet derzeit nicht erfolgreich.');
        }
        try {
            $result = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('CertBot-WebUI hat eine ungültige Antwort geliefert.');
        }
        if (!is_array($result)) {
            throw new RuntimeException('CertBot-WebUI hat keine Daten geliefert.');
        }
        return $result;
    }
}
