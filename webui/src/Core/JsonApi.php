<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Uniform JSON envelopes for API-like WebUI routes. */
final class JsonApi
{
    /** @param array<string,mixed> $extra */
    public static function fail(string $code, int $status = 400, ?string $message = null, array $extra = []): never
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        http_response_code($status);
        $error = $message ?? t($code);
        echo json_encode(
            ['success' => false, 'code' => $code, 'error' => $error] + $extra,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    public static function ok(mixed $data): never
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo json_encode(
            ['success' => true, 'data' => $data],
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    /** Map known RuntimeException messages to HTTP status + stable code. */
    public static function fromThrowable(\Throwable $error): never
    {
        $code = $error->getMessage();
        $status = match ($code) {
            'login_required', 'authentication_required' => 401,
            'csrf_failed', 'action_forbidden', 'sync_scope_required', 'sync_plaintext_forbidden', 'sync_device_forbidden', 'read_only_notice' => 403,
            'sync_device_required', 'sync_device_invalid', 'sync_crypto_unavailable', 'idempotency_required', 'resource_target_invalid', 'action_state_unavailable', 'device_invalid' => 400,
            'sync_provider_disabled', 'device_not_found', 'sync_device_not_found', 'sse_disabled', 'api_token_not_found' => 404,
            'method_unavailable' => 405,
            'rate_limited' => 429,
            'layout_revision_conflict', 'confirmation_required', 'layout_template_missing', 'layout_template_limit', 'idempotency_conflict' => 409,
            default => http_response_code() >= 400 ? http_response_code() : 400,
        };
        if ($code === 'authentication_required') {
            $code = 'login_required';
        }
        if ($code === 'confirmation_required') {
            $status = 400;
        }
        $known = in_array($code, ['login_required', 'csrf_failed', 'action_forbidden', 'method_unavailable', 'read_only_notice', 'provider_not_found', 'ui_state_invalid', 'request_failed', 'layout_revision_conflict', 'confirmation_required', 'layout_template_missing', 'layout_template_limit', 'api_not_found', 'api_token_invalid', 'api_token_scopes_required', 'api_token_not_found', 'database_unavailable', 'sync_scope_required', 'sync_device_required', 'sync_revision_unchanged', 'sync_plaintext_forbidden', 'sync_provider_disabled', 'sync_device_invalid', 'sync_device_forbidden', 'sync_device_not_found', 'sync_crypto_unavailable', 'idempotency_required', 'idempotency_conflict', 'rate_limited', 'resource_target_invalid', 'action_state_unavailable', 'provider_error', 'device_invalid', 'device_not_found', 'sse_disabled'], true);
        self::fail($known ? $code : 'request_failed', $status, $known ? t($code) : View::error($error));
    }
}
