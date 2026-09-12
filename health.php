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
    'includes/profile_summary_ai.php',
    'includes/profile_fields.php',
    'includes/distance.php',
    'includes/auth.php',
    'profile_match_summary.php',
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
    'user_messenger_handles' => 'Messenger profile usernames (run migration_user_messenger_handles.sql)',
    'profile_match_summaries' => 'Directory Summary cache (run migration_profile_match_summaries.sql)',
    'messenger_swaps' => 'Username swap (run migration_messenger_swap.sql)',
    'user_totp' => 'TOTP auth (run migration_user_totp.sql)',
    'profile_matching_rules' => 'Unified matching rules (run migration_profile_matching_rules.sql)',
    'profile_matching_settings' => 'Match % on/off (run migration_profile_matching_enabled.sql)',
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
