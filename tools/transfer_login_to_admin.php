<?php
declare(strict_types=1);

/**
 * Move Google/Facebook/passkey identities from a member onto an admin with none.
 *
 * Usage:
 *   php tools/transfer_login_to_admin.php --list
 *   php tools/transfer_login_to_admin.php --admin-username=ADMIN --donor-user-id=ID [--delete-donor]
 *   php tools/transfer_login_to_admin.php --admin-id=1 --donor-user-id=ID [--delete-donor]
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
require_once __DIR__ . '/../includes/admin_link_recovery.php';
require_once __DIR__ . '/../includes/db_backup.php';

function cli_usage(): void
{
    fwrite(STDERR, "Usage:\n");
    fwrite(STDERR, "  php tools/transfer_login_to_admin.php --list\n");
    fwrite(STDERR, "  php tools/transfer_login_to_admin.php --admin-username=NAME --donor-user-id=ID [--delete-donor]\n");
    fwrite(STDERR, "  php tools/transfer_login_to_admin.php --admin-id=ID --donor-user-id=ID [--delete-donor]\n");
}

$opts = getopt('', ['list', 'admin-username:', 'admin-id:', 'donor-user-id:', 'delete-donor', 'help']);

if (isset($opts['help']) || $opts === false) {
    cli_usage();
    exit(isset($opts['help']) ? 0 : 1);
}

if (!identity_table_ready()) {
    fwrite(STDERR, "Abort: user_identities table missing. Run migration_user_identities.sql\n");
    exit(1);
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

$donorId = isset($opts['donor-user-id']) ? (int) $opts['donor-user-id'] : 0;
if ($donorId < 1) {
    fwrite(STDERR, "Missing or invalid --donor-user-id\n");
    cli_usage();
    exit(1);
}

$adminId = 0;
if (isset($opts['admin-id'])) {
    $adminId = (int) $opts['admin-id'];
} elseif (isset($opts['admin-username'])) {
    $admin = admin_link_recovery_find_admin_by_username((string) $opts['admin-username']);
    if ($admin === null) {
        fwrite(STDERR, "No active admin found with that username.\n");
        exit(1);
    }
    $adminId = (int) $admin['id'];
} else {
    fwrite(STDERR, "Provide --admin-username or --admin-id\n");
    cli_usage();
    exit(1);
}

if ($adminId < 1) {
    fwrite(STDERR, "Invalid admin id.\n");
    exit(1);
}

echo "Backup before transfer...\n";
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
    $moved = transfer_login_identities_to_admin($adminId, $donorId);
    if (isset($opts['delete-donor'])) {
        admin_link_recovery_soft_delete_donor($donorId);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Transfer failed: ' . $e->getMessage() . "\n");
    fwrite(STDERR, "Restore from: {$backupPath}\n");
    exit(1);
}

echo "Moved {$moved} identity row(s) to admin user id {$adminId}.\n";
if (isset($opts['delete-donor'])) {
    echo "Donor user id {$donorId} soft-deleted.\n";
}
echo "Sign in with the same Google/Facebook/passkey to open Admin.\n";
