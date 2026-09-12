<?php
declare(strict_types=1);

/**
 * Insert 100 male + 100 female test profiles with diverse ages and field values.
 * Skips existing test usernames. Never modifies admin (is_admin=1).
 * Usage: php tools/seed_test_users.php
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line: php tools/seed_test_users.php\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db_backup.php';
require_once __DIR__ . '/../includes/test_user_seed.php';

$pdo = db();

echo "Creating backup before seeding test users...\n";
$backupPath = db_backup_dir() . '/' . db_export_filename(DB_NAME);
if (!is_dir(db_backup_dir())) {
    mkdir(db_backup_dir(), 0755, true);
}
if (!db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $backupPath)) {
    $backupPath = db_write_backup_file(db_export_sql($pdo, DB_NAME), DB_NAME);
}
echo "Backup: {$backupPath}\n";

$before = test_user_count($pdo);

try {
    $result = run_test_user_seed($pdo);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, "Restore from: {$backupPath}\n");
    exit(1);
}

echo "Done. Inserted: {$result['inserted']}, skipped: {$result['skipped']}\n";
echo "Test accounts present: {$before} -> {$result['total']} / 200\n";
echo "Password for all test users: " . TEST_USER_PASSWORD . "\n";
