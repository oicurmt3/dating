<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/db_backup.php';
require_once __DIR__ . '/../includes/demo_user_seed.php';

$admin = require_admin();
$adminPage = 'dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') !== 'seed_demo') {
        redirect('admin/seed_demo.php');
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
        $result = run_demo_user_seed($pdo);
        flash_set(
            'success',
            "Demo users loaded (+{$result['inserted']}, refreshed {$result['refreshed']}). "
            . "Present: {$result['total']}/20. Backup saved. Password: DemoProfile2026!"
        );
    } catch (Throwable $e) {
        flash_set('error', $e->getMessage());
    }
    redirect('admin/seed_demo.php');
}

$demoCount = demo_user_count(db());

ob_start();
?>
<div class="card">
    <h1>Demo users</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="muted">Adds or refreshes 10 male + 10 female WA demo profiles with dating-style usernames (no suburbs in handles), full About me, and rich match prefs. Re-run renames legacy <code>name_suburb</code> demo accounts automatically. TOTP included. Your admin account is not changed.</p>
    <p>Demo accounts present: <strong><?= $demoCount ?></strong> / 20</p>
    <p class="muted">Password for all demo users: <code>DemoProfile2026!</code></p>
    <p class="muted">TOTP secret (all demo users): <code><?= e(TEST_TOTP_SECRET) ?></code></p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="seed_demo">
        <button type="submit" class="btn btn-primary" data-confirm="Back up the database and load demo users?">Load demo users (with backup)</button>
    </form>
    <p style="margin-top:1rem"><a href="<?= e(APP_PATH) ?>/admin/index.php">← Admin</a></p>
</div>
<?php
render_layout('Demo users', ob_get_clean(), $admin);
