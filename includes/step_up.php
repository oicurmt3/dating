<?php
declare(strict_types=1);

function step_up_grant(): void
{
    init_session();
    $_SESSION['step_up_at'] = time();
}

function step_up_recent(): bool
{
    init_session();
    $at = (int) ($_SESSION['step_up_at'] ?? 0);
    if ($at < 1) {
        return false;
    }
    $ttl = defined('STEP_UP_SEC') ? (int) STEP_UP_SEC : 900;
    return time() - $at <= $ttl;
}

function step_up_require(): void
{
    if (!step_up_recent()) {
        api_json_error('Confirm it\'s you with a passkey or sign-in provider first.', 403, 'step_up');
    }
}

/** App-relative return path for redirect(), e.g. profile.php#login-methods */
function step_up_normalize_return(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    $app = defined('APP_PATH') ? (string) APP_PATH : '';
    if ($app !== '' && str_starts_with($url, $app . '/')) {
        return ltrim(substr($url, strlen($app)), '/');
    }
    if (str_starts_with($url, '/')) {
        return null;
    }
    if (preg_match('#^[a-z0-9_.-]+\.php#i', $url) !== 1) {
        return null;
    }

    return $url;
}

function step_up_return_url(): string
{
    init_session();
    $url = (string) ($_SESSION['step_up_return'] ?? '');
    $normalized = step_up_normalize_return($url);

    return $normalized ?? 'profile.php';
}

function step_up_set_return(string $url): void
{
    init_session();
    $normalized = step_up_normalize_return($url);
    if ($normalized !== null) {
        $_SESSION['step_up_return'] = $normalized;
    }
}
