<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Optional OIDC Authorization Code login (flag + env). Local users remain fallback.
 * No SAML. Network calls only when enabled and configured.
 */
final class OidcClient
{
    public const SETTING_KEY = 'auth:oidc_enabled';

    /** @var null|callable(string,array):array */
    private static $httpOverride = null;

    /** Test hook: (url, options) => decoded JSON array or throw. */
    public static function setHttpOverride(?callable $fn): void
    {
        self::$httpOverride = $fn;
    }

    public static function featureEnabled(DatabaseManager $database): bool
    {
        return $database->setting(self::SETTING_KEY, false) === true;
    }

    public static function isConfigured(): bool
    {
        $issuer = self::env('SMF_WEBUI_OIDC_ISSUER');
        $clientId = self::env('SMF_WEBUI_OIDC_CLIENT_ID');
        $redirect = self::env('SMF_WEBUI_OIDC_REDIRECT_URI');
        return $issuer !== '' && $clientId !== '' && $redirect !== '';
    }

    public static function available(DatabaseManager $database): bool
    {
        return self::featureEnabled($database) && self::isConfigured();
    }

    /** @return array{authorize:string,token:string,userinfo:string,jwks?:string} */
    public static function discovery(): array
    {
        $issuer = rtrim(self::env('SMF_WEBUI_OIDC_ISSUER'), '/');
        if ($issuer === '') {
            throw new \RuntimeException('oidc_not_configured');
        }
        $doc = self::httpJson($issuer . '/.well-known/openid-configuration', ['method' => 'GET']);
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint'] as $key) {
            if (!is_string($doc[$key] ?? null) || $doc[$key] === '') {
                throw new \RuntimeException('oidc_discovery_invalid');
            }
        }
        return [
            'authorize' => $doc['authorization_endpoint'],
            'token' => $doc['token_endpoint'],
            'userinfo' => $doc['userinfo_endpoint'],
            'jwks' => is_string($doc['jwks_uri'] ?? null) ? $doc['jwks_uri'] : '',
        ];
    }

    public static function beginLogin(): string
    {
        $meta = self::discovery();
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $_SESSION['oidc_state'] = $state;
        $_SESSION['oidc_nonce'] = $nonce;
        $_SESSION['oidc_started'] = time();
        $params = [
            'response_type' => 'code',
            'client_id' => self::env('SMF_WEBUI_OIDC_CLIENT_ID'),
            'redirect_uri' => self::env('SMF_WEBUI_OIDC_REDIRECT_URI'),
            'scope' => self::env('SMF_WEBUI_OIDC_SCOPE') ?: 'openid profile email',
            'state' => $state,
            'nonce' => $nonce,
        ];
        return $meta['authorize'] . (str_contains($meta['authorize'], '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchange code → userinfo; returns local username candidate + groups.
     * @return array{sub:string,username:string,email:string,groups:list<string>}
     */
    public static function completeLogin(string $code, string $state): array
    {
        if ($code === '' || $state === '' || !hash_equals((string) ($_SESSION['oidc_state'] ?? ''), $state)) {
            throw new \RuntimeException('oidc_state_invalid');
        }
        if (!isset($_SESSION['oidc_started']) || time() - (int) $_SESSION['oidc_started'] > 600) {
            throw new \RuntimeException('oidc_state_invalid');
        }
        unset($_SESSION['oidc_state'], $_SESSION['oidc_nonce'], $_SESSION['oidc_started']);
        $meta = self::discovery();
        $token = self::httpJson($meta['token'], [
            'method' => 'POST',
            'form' => [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::env('SMF_WEBUI_OIDC_REDIRECT_URI'),
                'client_id' => self::env('SMF_WEBUI_OIDC_CLIENT_ID'),
                'client_secret' => self::env('SMF_WEBUI_OIDC_CLIENT_SECRET'),
            ],
        ]);
        $access = is_string($token['access_token'] ?? null) ? $token['access_token'] : '';
        if ($access === '') {
            throw new \RuntimeException('oidc_token_invalid');
        }
        $info = self::httpJson($meta['userinfo'], [
            'method' => 'GET',
            'headers' => ['Authorization: Bearer ' . $access],
        ]);
        $sub = is_string($info['sub'] ?? null) ? $info['sub'] : '';
        if ($sub === '') {
            throw new \RuntimeException('oidc_userinfo_invalid');
        }
        $username = '';
        foreach (['preferred_username', 'nickname', 'email', 'sub'] as $claim) {
            if (is_string($info[$claim] ?? null) && $info[$claim] !== '') {
                $username = (string) $info[$claim];
                break;
            }
        }
        if (str_contains($username, '@')) {
            $username = explode('@', $username, 2)[0];
        }
        $username = preg_replace('/[^a-zA-Z0-9._-]/', '', $username) ?? '';
        $groups = [];
        $rawGroups = $info['groups'] ?? $info['roles'] ?? [];
        if (is_string($rawGroups)) {
            $rawGroups = [$rawGroups];
        }
        if (is_array($rawGroups)) {
            foreach ($rawGroups as $g) {
                if (is_string($g) && $g !== '') {
                    $groups[] = $g;
                }
            }
        }
        return [
            'sub' => substr($sub, 0, 255),
            'username' => substr($username, 0, 128),
            'email' => is_string($info['email'] ?? null) ? substr($info['email'], 0, 254) : '',
            'groups' => $groups,
        ];
    }

    /** @param list<string> $groups */
    public static function mapRole(array $groups): ?string
    {
        $raw = self::env('SMF_WEBUI_OIDC_ROLE_MAP');
        if ($raw === '') {
            return null;
        }
        try {
            $map = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($map)) {
            return null;
        }
        foreach (['admin', 'operator', 'viewer', 'analytics'] as $role) {
            $need = $map[$role] ?? null;
            if (!is_string($need) || $need === '') {
                continue;
            }
            if (in_array($need, $groups, true)) {
                return $role;
            }
        }
        return null;
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param array{method?:string,form?:array<string,string>,headers?:list<string>} $options
     * @return array<string,mixed>
     */
    private static function httpJson(string $url, array $options): array
    {
        if (self::$httpOverride !== null) {
            $result = (self::$httpOverride)($url, $options);
            if (!is_array($result)) {
                throw new \RuntimeException('oidc_http_failed');
            }
            return $result;
        }
        if (!preg_match('#^https://#i', $url)) {
            throw new \RuntimeException('oidc_https_required');
        }
        $method = strtoupper($options['method'] ?? 'GET');
        $headers = $options['headers'] ?? [];
        $body = null;
        if ($method === 'POST') {
            $body = http_build_query($options['form'] ?? [], '', '&');
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            throw new \RuntimeException('oidc_http_failed');
        }
        try {
            $decoded = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new \RuntimeException('oidc_http_failed');
        }
        if (!is_array($decoded)) {
            throw new \RuntimeException('oidc_http_failed');
        }
        return $decoded;
    }
}
