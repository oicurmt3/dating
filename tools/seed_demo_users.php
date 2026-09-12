<?php
declare(strict_types=1);

/**
 * Insert demo users (10 male + 10 female). Skips existing usernames. Backs up DB first.
 * Usage: php tools/seed_demo_users.php
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line: php tools/seed_demo_users.php\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db_backup.php';
require_once __DIR__ . '/../includes/demo_user_seed.php';

$pdo = db();

echo "Creating backup before seeding...\n";
$backupPath = db_backup_dir() . '/' . db_export_filename(DB_NAME);
if (!is_dir(db_backup_dir())) {
    mkdir(db_backup_dir(), 0755, true);
}
if (!db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $backupPath)) {
    $backupPath = db_write_backup_file(db_export_sql($pdo, DB_NAME), DB_NAME);
}
echo "Backup: {$backupPath}\n";

$before = demo_user_count($pdo);

try {
    $demo = run_demo_user_seed($pdo);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, "Restore from: {$backupPath}\n");
    exit(1);
}

echo "Done. Demo accounts present: {$before} -> {$demo}\n";
echo "Demo password for all seed users: DemoProfile2026!\n";
