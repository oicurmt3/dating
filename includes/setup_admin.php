<?php
declare(strict_types=1);

function setup_admin_basics_valid(): bool
{
    $username = trim((string) ($_SESSION['setup_username'] ?? ''));
    $age = (int) ($_SESSION['setup_age'] ?? 0);
    return username_valid($username) && $age >= 18;
}

function setup_admin_redirect_if_basics_missing(): void
{
    if (setup_admin_basics_valid()) {
        return;
    }
    flash_set('error', 'Enter your admin username and age on the setup page first.');
    $token = (string) ($_SESSION['setup_token'] ?? '');
    redirect($token !== '' ? 'setup.php?token=' . urlencode($token) : 'setup.php');
}

function setup_admin_finish_oauth(string $provider, string $providerUserId): never
{
    if (!setup_pending()) {
        flash_set('error', 'An administrator account already exists.');
        redirect('index.php');
    }
    setup_admin_redirect_if_basics_missing();
    if (identity_find_oauth($provider, $providerUserId) !== null) {
        flash_set('error', 'That sign-in is already linked to another account.');
        redirect('setup.php?step=2&token=' . urlencode((string) ($_SESSION['setup_token'] ?? '')));
    }
    $username = trim((string) $_SESSION['setup_username']);
    $age = (int) $_SESSION['setup_age'];
    $userId = identity_create_admin_user($username, $age);
    identity_link_oauth($userId, $provider, $providerUserId);
    setup_admin_complete_session($userId, $provider);
}

function setup_admin_complete_session(int $userId, ?string $loginProvider = null): never
{
    $st = db()->prepare('SELECT session_version FROM users WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$userId]);
    $sv = (int) $st->fetchColumn();
    unset(
        $_SESSION['setup_step'],
        $_SESSION['setup_username'],
        $_SESSION['setup_age'],
        $_SESSION['setup_token']
    );
    login_user($userId, $sv, $loginProvider);
    flash_set('success', 'Administrator account created. Remove SETUP_TOKEN from config.local.php when you are ready.');
    redirect('admin/index.php');
}
