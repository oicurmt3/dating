<?php
declare(strict_types=1);

/**
 * Delete all non-admin users (hard delete). Keeps admin account only. Backs up DB first.
 * Usage: php tools/wipe_non_admin_users.php
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line: php tools/wipe_non_admin_users.php\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_backup.php';

$pdo = db();

if (!admin_exists()) {
    fwrite(STDERR, "Abort: no admin user (is_admin=1) found.\n");
    exit(1);
}

$toDelete = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 0')->fetchColumn();
$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1 AND deleted_at IS NULL')->fetchColumn();

echo "Users to delete (non-admin): {$toDelete}\n";
echo "Admin accounts (kept): {$adminCount}\n";
echo "Note: CASCADE removes their user_identities, matches, TOTP rows, etc.\n";

if ($toDelete === 0) {
    echo "Nothing to delete.\n";
    exit(0);
}

echo "Creating backup before wipe...\n";
$backupPath = db_backup_dir() . '/' . db_export_filename(DB_NAME);
if (!is_dir(db_backup_dir())) {
    mkdir(db_backup_dir(), 0755, true);
}
if (!db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $backupPath)) {
    $backupPath = db_write_backup_file(db_export_sql($pdo, DB_NAME), DB_NAME);
}
echo "Backup: {$backupPath}\n";

$pdo->beginTransaction();
try {
    $deleted = $pdo->exec('DELETE FROM users WHERE is_admin = 0');
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Wipe failed: ' . $e->getMessage() . "\n");
    fwrite(STDERR, "Restore from: {$backupPath}\n");
    exit(1);
}

$remaining = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$recoveryRows = 0;
if (db_table_columns('recovery_words') !== []) {
    $recoveryRows = (int) $pdo->query('SELECT COUNT(*) FROM recovery_words')->fetchColumn();
}

echo "Done. Deleted {$deleted} user row(s). Remaining users: {$remaining}\n";
echo "Recovery word rows remaining: {$recoveryRows}\n";
