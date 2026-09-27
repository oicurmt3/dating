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

function step_up_return_url(): string
{
    init_session();
    $url = (string) ($_SESSION['step_up_return'] ?? '');
    if ($url === '' || !str_starts_with($url, APP_PATH . '/')) {
        return APP_PATH . '/profile.php';
    }
    return $url;
}

function step_up_set_return(string $url): void
{
    init_session();
    if (str_starts_with($url, APP_PATH . '/')) {
        $_SESSION['step_up_return'] = $url;
    }
}
