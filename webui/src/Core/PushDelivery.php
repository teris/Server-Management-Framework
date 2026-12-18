<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * FCM HTTP v1 delivery. Credentials only from env / credentials file — never logged.
 */
final class PushDelivery
{
    public static function sendFcm(
        string $token,
        string $titleKey,
        string $severity,
        string $bodyJson,
        string $notificationId
    ): bool {
        if (!PushOutbox::enabled()) {
            return false;
        }
        $projectId = trim((string) (getenv('SMF_WEBUI_FCM_PROJECT_ID') ?: ''));
        if ($projectId === '' || $token === '') {
            return false;
        }
        try {
            $accessToken = self::accessToken();
            if ($accessToken === null) {
                return false;
            }
            $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send';
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $titleKey,
                        'body' => $severity,
                    ],
                    'data' => [
                        'notification_id' => $notificationId,
                        'title_key' => $titleKey,
                        'severity' => $severity,
                        // body_json may be large; keep a short hint only
                        'has_body' => $bodyJson !== '' ? '1' : '0',
                    ],
                ],
            ];
            $raw = json_encode($payload, JSON_THROW_ON_ERROR);
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                if ($ch === false) {
                    return false;
                }
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => [
                        'Authorization: Bearer ' . $accessToken,
                        'Content-Type: application/json; charset=UTF-8',
                    ],
                    CURLOPT_POSTFIELDS => $raw,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 15,
                ]);
                $response = curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                unset($accessToken, $raw, $payload, $response);
                return $status >= 200 && $status < 300;
            }
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Authorization: Bearer {$accessToken}\r\nContent-Type: application/json; charset=UTF-8\r\n",
                    'content' => $raw,
                    'timeout' => 15,
                    'ignore_errors' => true,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
            $statusLine = $http_response_header[0] ?? '';
            unset($accessToken, $raw, $payload, $response);
            return str_contains($statusLine, ' 200') || str_contains($statusLine, ' 201');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function accessToken(): ?string
    {
        $cached = self::cachedToken();
        if ($cached !== null) {
            return $cached;
        }
        $creds = self::credentials();
        if ($creds === null) {
            return null;
        }
        $now = time();
        $header = self::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claim = self::b64url(json_encode([
            'iss' => $creds['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header . '.' . $claim;
        $signature = '';
        $ok = openssl_sign($unsigned, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256);
        if (!$ok) {
            return null;
        }
        $jwt = $unsigned . '.' . self::b64url($signature);
        $post = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);
        if (function_exists('curl_init')) {
            $ch = curl_init('https://oauth2.googleapis.com/token');
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $post,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            ]);
            $response = curl_exec($ch);
            curl_close($ch);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => $post,
                    'timeout' => 15,
                    'ignore_errors' => true,
                ],
            ]);
            $response = @file_get_contents('https://oauth2.googleapis.com/token', false, $context);
        }
        if (!is_string($response) || $response === '') {
            return null;
        }
        try {
            $decoded = json_decode($response, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        $token = is_string($decoded['access_token'] ?? null) ? $decoded['access_token'] : null;
        $expiresIn = is_numeric($decoded['expires_in'] ?? null) ? (int) $decoded['expires_in'] : 3500;
        if ($token !== null) {
            self::cacheToken($token, time() + max(60, $expiresIn - 60));
        }
        return $token;
    }

    /** @return array{client_email:string,private_key:string}|null */
    private static function credentials(): ?array
    {
        $file = trim((string) (getenv('SMF_WEBUI_FCM_CREDENTIALS_FILE') ?: ''));
        if ($file !== '' && is_file($file) && is_readable($file)) {
            try {
                $json = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return null;
            }
            $email = is_string($json['client_email'] ?? null) ? $json['client_email'] : '';
            $key = is_string($json['private_key'] ?? null) ? $json['private_key'] : '';
            if ($email !== '' && $key !== '') {
                return ['client_email' => $email, 'private_key' => $key];
            }
        }
        $email = trim((string) (getenv('SMF_WEBUI_FCM_CLIENT_EMAIL') ?: ''));
        $key = (string) (getenv('SMF_WEBUI_FCM_PRIVATE_KEY') ?: '');
        $key = str_replace(['\\n', "\r"], ["\n", ''], $key);
        if ($email === '' || $key === '') {
            return null;
        }
        return ['client_email' => $email, 'private_key' => $key];
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function cachedToken(): ?string
    {
        $path = self::tokenCachePath();
        if ($path === null || !is_file($path)) {
            return null;
        }
        try {
            $row = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($row) || ($row['expires_at'] ?? 0) < time()) {
            return null;
        }
        return is_string($row['token'] ?? null) ? $row['token'] : null;
    }

    private static function cacheToken(string $token, int $expiresAt): void
    {
        $path = self::tokenCachePath();
        if ($path === null) {
            return;
        }
        @file_put_contents($path, json_encode([
            'token' => $token,
            'expires_at' => $expiresAt,
        ], JSON_THROW_ON_ERROR), LOCK_EX);
        @chmod($path, 0600);
    }

    private static function tokenCachePath(): ?string
    {
        $state = getenv('SMF_WEBUI_STATE_DIR');
        if (!is_string($state) || $state === '' || !is_dir($state)) {
            return null;
        }
        return rtrim($state, '/\\') . '/fcm-access-token.json';
    }
}
