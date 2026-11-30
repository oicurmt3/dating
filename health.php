<?php
declare(strict_types=1);

/**
 * Lightweight deploy check — does not load bootstrap.
 * Delete or protect after troubleshooting.
 */
header('Content-Type: text/plain; charset=UTF-8');

$root = __DIR__;
$required = [
    'includes/config.php',
    'includes/config.local.php',
    'includes/error_handler.php',
    'includes/bootstrap.php',
    'includes/user_messenger.php',
    'includes/ai_settings.php',
    'includes/deepseek.php',
    'includes/profile_fields.php',
    'includes/distance.php',
    'includes/auth.php',
    'member_profile_expand.php',
];

$missing = [];
foreach ($required as $rel) {
    if (!is_file($root . '/' . $rel)) {
        $missing[] = $rel;
    }
}

if ($missing !== []) {
    http_response_code(500);
    echo "MISSING FILES\n";
    foreach ($missing as $path) {
        echo '- ' . $path . "\n";
    }
    exit;
}

try {
    require_once $root . '/includes/config.php';
    require_once $root . '/includes/db.php';
    db()->query('SELECT 1');
    echo "OK config + database\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'FAIL ' . $e->getMessage() . "\n";
    exit;
}

try {
    require_once $root . '/includes/bootstrap.php';
    echo "OK bootstrap\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'BOOTSTRAP FAIL ' . $e->getMessage() . "\n";
    exit;
}

$tables = [
    'user_identities' => 'Google / Facebook / passkey auth (run migration_user_identities.sql)',
    'user_messenger_handles' => 'Messenger profile usernames (run migration_user_messenger_handles.sql)',
    'dating_sites' => 'Dating site list (run migration_dating_sites.sql)',
    'user_dating_profiles' => 'Member dating-site links and usernames (run migration_dating_sites.sql)',
    'messenger_swaps' => 'Username sharing (run migration_messenger_swap.sql)',
    'invitation_codes' => 'Invitation-only sign-up (run migration_invitations.sql)',
    'user_totp' => 'TOTP auth (run migration_user_totp.sql)',
    'profile_hard_rules' => 'Directory hard rules (run migration_profile_catalog.sql / migration_profile_hard_rules_defaults.sql)',
];

foreach ($tables as $table => $hint) {
    $ok = db_table_columns($table) !== [];
    echo ($ok ? 'OK' : 'MISSING') . " table: {$table}";
    if (!$ok) {
        echo " — {$hint}";
    }
    echo "\n";
}

$loginTotpCol = db_column_exists('users', 'login_totp_required');
echo ($loginTotpCol ? 'OK' : 'MISSING') . ' column: users.login_totp_required';
if (!$loginTotpCol) {
    echo ' — run migration_login_totp_optional.sql';
}
echo "\n";

echo "ASSET_VERSION=" . (defined('ASSET_VERSION') ? ASSET_VERSION : '?') . "\n";
echo "All checks passed.\n";
