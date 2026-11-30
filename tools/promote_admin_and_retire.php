<?php
declare(strict_types=1);

/**
 * Promote a member (e.g. admin2) to admin and soft-retire the old admin row.
 *
 *   php tools/promote_admin_and_retire.php --list
 *   php tools/promote_admin_and_retire.php --new-admin-username=admin2 --retire-admin-id=1
 *   php tools/promote_admin_and_retire.php --new-admin-id=251 --retire-admin-id=1 --move-identities-from=250 --cleanup-user-id=250
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line only.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/identity.php';
require_once __DIR__ . '/../includes/promote_admin.php';
require_once __DIR__ . '/../includes/admin_link_recovery.php';
require_once __DIR__ . '/../includes/totp.php';
require_once __DIR__ . '/../includes/db_backup.php';

function promote_cli_usage(): void
{
    fwrite(STDERR, "Usage:\n");
    fwrite(STDERR, "  php tools/promote_admin_and_retire.php --list\n");
    fwrite(STDERR, "  php tools/promote_admin_and_retire.php --new-admin-username=NAME --retire-admin-id=ID [options]\n");
    fwrite(STDERR, "  php tools/promote_admin_and_retire.php --new-admin-id=ID --retire-admin-id=ID [options]\n");
    fwrite(STDERR, "Options:\n");
    fwrite(STDERR, "  --move-identities-from=ID   If new admin has no login methods, move from this user (repeatable)\n");
    fwrite(STDERR, "  --cleanup-user-id=ID        Soft-delete empty member after move (repeatable)\n");
    fwrite(STDERR, "  --dry-run                   Show plan only\n");
}

$opts = getopt('', [
    'list',
    'new-admin-username:',
    'new-admin-id:',
    'retire-admin-id:',
    'move-identities-from:',
    'cleanup-user-id:',
    'dry-run',
    'help',
]);

if (isset($opts['help']) || $opts === false) {
    promote_cli_usage();
    exit(isset($opts['help']) ? 0 : 1);
}

if (isset($opts['list'])) {
    echo "Users (id | admin | identities | username)\n";
    echo str_repeat('-', 60) . "\n";
    foreach (admin_link_recovery_user_summary() as $row) {
        $name = $row['username'] ?? '(no username)';
        echo sprintf(
            "%4d | %5s | %10d | %s\n",
            $row['id'],
            $row['is_admin'] ? 'yes' : 'no',
            $row['identity_count'],
            $name
        );
    }
    exit(0);
}

$newAdminId = 0;
if (isset($opts['new-admin-id'])) {
    $newAdminId = (int) $opts['new-admin-id'];
} elseif (isset($opts['new-admin-username'])) {
    $u = promote_admin_find_by_username((string) $opts['new-admin-username']);
    if ($u === null) {
        fwrite(STDERR, "No active user with that username.\n");
        exit(1);
    }
    $newAdminId = $u['id'];
} else {
    fwrite(STDERR, "Provide --new-admin-id or --new-admin-username\n");
    promote_cli_usage();
    exit(1);
}

$retireId = isset($opts['retire-admin-id']) ? (int) $opts['retire-admin-id'] : 0;
if ($retireId < 1) {
    fwrite(STDERR, "Provide --retire-admin-id (current admin user id)\n");
    exit(1);
}

$moveFrom = [];
if (isset($opts['move-identities-from'])) {
    $raw = $opts['move-identities-from'];
    $moveFrom = is_array($raw) ? array_map('intval', $raw) : [(int) $raw];
}

$cleanup = [];
if (isset($opts['cleanup-user-id'])) {
    $raw = $opts['cleanup-user-id'];
    $cleanup = is_array($raw) ? array_map('intval', $raw) : [(int) $raw];
}

$newRow = promote_admin_load_user($newAdminId);
$oldRow = promote_admin_load_user($retireId);
if ($newRow === null || $oldRow === null) {
    fwrite(STDERR, "Could not load user rows.\n");
    exit(1);
}

echo "Plan:\n";
echo "  Promote: #{$newAdminId} " . ($newRow['username'] ?? '(no username)') . " (identities: {$newRow['identity_count']})\n";
echo "  Retire:  #{$retireId} " . ($oldRow['username'] ?? '(no username)') . " (admin: {$oldRow['is_admin']}, identities: {$oldRow['identity_count']})\n";
if ($moveFrom !== []) {
    echo '  Move identities from user id(s): ' . implode(', ', $moveFrom) . "\n";
}
if ($cleanup !== []) {
    echo '  Cleanup user id(s): ' . implode(', ', $cleanup) . "\n";
}

if (isset($opts['dry-run'])) {
    echo "Dry run — no changes made.\n";
    exit(0);
}

echo "Backup...\n";
$backupPath = db_backup_dir() . '/' . db_export_filename(DB_NAME);
if (!is_dir(db_backup_dir())) {
    mkdir(db_backup_dir(), 0755, true);
}
$pdo = db();
if (!db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $backupPath)) {
    $backupPath = db_write_backup_file(db_export_sql($pdo, DB_NAME), DB_NAME);
}
echo "Backup: {$backupPath}\n";

$pdo->beginTransaction();
try {
    $result = promote_admin_replace($newAdminId, $retireId, $moveFrom, $cleanup);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Failed: ' . $e->getMessage() . "\n");
    fwrite(STDERR, "Restore from: {$backupPath}\n");
    exit(1);
}

echo 'Moved ' . $result['moved_identities'] . " identity row(s).\n";
echo "Promoted user id {$result['promoted_id']} to admin.\n";
echo "Retired admin user id {$result['retired_id']}.\n";
if ($result['cleaned'] !== []) {
    echo 'Cleaned up user id(s): ' . implode(', ', $result['cleaned']) . ".\n";
}
echo "Sign in with the promoted account login (passkey, or Google/Facebook if on), then open Admin.\n";
