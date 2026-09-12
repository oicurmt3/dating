<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/db_backup.php';
require_once __DIR__ . '/../includes/test_user_seed.php';

$admin = require_admin();
$adminPage = 'dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') !== 'seed_test') {
        redirect('admin/seed_test.php');
    }

    $pdo = db();
    $backupPath = db_backup_dir() . '/' . db_export_filename(DB_NAME);
    if (!is_dir(db_backup_dir())) {
        mkdir(db_backup_dir(), 0755, true);
    }
    if (!db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $backupPath)) {
        $backupPath = db_write_backup_file(db_export_sql($pdo, DB_NAME), DB_NAME);
    }

    try {
        $result = run_test_user_seed($pdo);
        flash_set(
            'success',
            "Test users loaded (+{$result['inserted']}, refreshed {$result['refreshed']}). "
            . "Present: {$result['total']}/200. Backup saved. Password: " . TEST_USER_PASSWORD
        );
    } catch (Throwable $e) {
        flash_set('error', $e->getMessage());
    }
    redirect('admin/seed_test.php');
}

$testCount = test_user_count(db());

ob_start();
?>
<div class="card">
    <h1>Test users</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="muted">Adds or refreshes 100 male + 100 female WA test profiles with dating-style usernames (e.g. <code>adventure_guy87</code>, <code>beachy_keen</code>). Fills every active catalog field, match prefs (incl. Prefer not), relationship intent, and TOTP. Your admin account is never changed.</p>
    <p>Test accounts present: <strong><?= $testCount ?></strong> / 200</p>
    <p class="muted">Password for all test users: <code><?= e(TEST_USER_PASSWORD) ?></code></p>
    <p class="muted">TOTP secret (all test users): <code><?= e(TEST_TOTP_SECRET) ?></code> — add manually in your authenticator app or use any TOTP tool with this secret per username.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="seed_test">
        <button type="submit" class="btn btn-primary" data-confirm="Back up the database and load 200 test users?">Load test users (with backup)</button>
    </form>
    <p style="margin-top:1rem"><a href="<?= e(APP_PATH) ?>/admin/index.php">← Admin</a></p>
</div>
<?php
render_layout('Test users', ob_get_clean(), $admin);
