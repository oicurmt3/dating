<?php
declare(strict_types=1);

/**
 * Create a local SQL backup before database changes.
 * Usage: php tools/backup_db.php
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line: php tools/backup_db.php\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_backup.php';

$pdo = db();
$dir = db_backup_dir();
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}

$path = $dir . '/' . db_export_filename(DB_NAME);

if (db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $path)) {
    echo "Backup saved (mysqldump): {$path}\n";
    exit(0);
}

$sql = db_export_sql($pdo, DB_NAME);
$path = db_write_backup_file($sql, DB_NAME);
echo "Backup saved (PHP export): {$path}\n";

$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn();
echo "Active users in backup: {$userCount}\n";
