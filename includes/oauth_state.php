<?php
declare(strict_types=1);

function oauth_state_put(string $purpose, array $extra = []): string
{
    init_session();
    $state = bin2hex(random_bytes(24));
    $ttl = defined('OAUTH_STATE_TTL') ? (int) OAUTH_STATE_TTL : 600;
    $_SESSION['oauth_state'] = array_merge([
        'state' => $state,
        'purpose' => $purpose,
        'exp' => time() + $ttl,
    ], $extra);
    return $state;
}

/** @return array<string, mixed> */
function oauth_state_take(string $expectedPurpose): array
{
    init_session();
    $bag = $_SESSION['oauth_state'] ?? null;
    unset($_SESSION['oauth_state']);
    if (!is_array($bag) || ($bag['purpose'] ?? '') !== $expectedPurpose) {
        flash_set('error', 'Sign-in expired. Please try again.');
        redirect('index.php');
    }
    if (($bag['exp'] ?? 0) < time()) {
        flash_set('error', 'Sign-in expired. Please try again.');
        redirect('index.php');
    }
    return $bag;
}

function oauth_state_consume(string $state): array
{
    init_session();
    $bag = $_SESSION['oauth_state'] ?? null;
    unset($_SESSION['oauth_state']);
    if (!is_array($bag)) {
        flash_set('error', 'Sign-in expired. Please try again.');
        redirect('index.php');
    }
    if (!hash_equals((string) ($bag['state'] ?? ''), $state)) {
        flash_set('error', 'Sign-in could not be verified. Please try again.');
        redirect('index.php');
    }
    if (($bag['exp'] ?? 0) < time()) {
        flash_set('error', 'Sign-in expired. Please try again.');
        redirect('index.php');
    }
    return $bag;
}
