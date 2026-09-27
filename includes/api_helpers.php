<?php
declare(strict_types=1);

require_once __DIR__ . '/seo.php';

/** JSON API error (WebAuthn / api.php). */
function api_json_error(string $message, int $httpCode = 400, ?string $errorCode = null): never
{
    $payload = ['ok' => false, 'message' => $message];
    if ($errorCode !== null) {
        $payload['error'] = $errorCode;
    }
    json_response($payload, $httpCode);
}

/** JSON API success. */
function api_json_ok(array $data = []): never
{
    json_response(array_merge(['ok' => true], $data));
}

function auth_oauth_configured(string $provider): bool
{
    return match ($provider) {
        'google' => defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== ''
            && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== '',
        'facebook' => defined('FACEBOOK_APP_ID') && FACEBOOK_APP_ID !== ''
            && defined('FACEBOOK_APP_SECRET') && FACEBOOK_APP_SECRET !== '',
        default => false,
    };
}

function auth_app_base_url(): string
{
    $base = site_base_url();
    if ($base === '') {
        api_json_error('Site base URL is not configured.', 500, 'config');
    }
    return $base;
}

/** @deprecated Loyalty webauthn.php compatibility */
function app_url(): string
{
    return auth_app_base_url();
}

/** @deprecated Loyalty webauthn.php compatibility */
function json_error(string $code, string $message, int $http = 400): never
{
    api_json_error($message, $http, $code);
}

function api_require_login(): array
{
    enforce_session_limits();
    $user = current_user();
    if (!$user) {
        api_json_error('Login required.', 401, 'auth');
    }
    return $user;
}
