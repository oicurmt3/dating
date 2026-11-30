<?php
declare(strict_types=1);

require_once __DIR__ . '/ai_settings.php';

const FEDERATED_SIGNUP_KEY = 'federated_signup';
const FEDERATED_SIGNIN_KEY = 'federated_signin';
const FEDERATED_SIGNUP_OFF_MESSAGE = 'New accounts need a passkey. Google and Facebook sign-up is switched off.';
const FEDERATED_SIGNIN_OFF_MESSAGE = 'Google and Facebook sign-in is switched off. Please sign in with your passkey.';

/** Missing table or row means on, so existing sites keep working until an admin switches it off. */
function federated_setting_enabled(string $key): bool
{
    if (!app_settings_table_exists()) {
        return true;
    }
    $st = db()->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
    $st->execute([$key]);
    $value = $st->fetchColumn();
    return $value === false || (int) $value !== 0;
}

function federated_set_setting(string $key, bool $on): void
{
    if (!in_array($key, [FEDERATED_SIGNUP_KEY, FEDERATED_SIGNIN_KEY], true)) {
        throw new InvalidArgumentException('Unknown setting.');
    }
    db()->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute([$key, $on ? 1 : 0]);
}

/** Can a brand-new account be created with Google or Facebook? */
function federated_signup_enabled(): bool
{
    return federated_setting_enabled(FEDERATED_SIGNUP_KEY);
}

/** Can existing members sign in with Google or Facebook? Admins are always allowed. */
function federated_signin_enabled(): bool
{
    return federated_setting_enabled(FEDERATED_SIGNIN_KEY);
}

/** Show the public Google/Facebook buttons only while at least one of the two switches is on. */
function federated_public_buttons_visible(): bool
{
    return federated_signup_enabled() || federated_signin_enabled();
}
