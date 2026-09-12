<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$admin = require_admin();
$adminPage = 'dashboard';

$stats = admin_dashboard_stats();

ob_start();
?>
<div class="card">
    <h1>Admin dashboard</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <?php if (!empty($stats['error'])): ?>
    <div class="alert alert-error"><?= e($stats['error']) ?></div>
    <?php endif; ?>
    <div class="stats-grid">
        <div class="stat-card"><div class="number"><?= $stats['users'] ?></div><div class="label">Active users</div></div>
        <div class="stat-card"><div class="number"><?= $stats['directory_visible'] ?></div><div class="label">Directory visible</div></div>
        <div class="stat-card"><div class="number"><?= $stats['matches'] ?></div><div class="label">Matches</div></div>
        <div class="stat-card"><div class="number"><?= $stats['pending_swaps'] ?></div><div class="label">Pending swaps</div></div>
        <div class="stat-card"><div class="number"><?= $stats['reports'] ?></div><div class="label">Open reports</div></div>
    </div>
    <?php if ($stats['users'] > 0 && $stats['directory_visible'] === 0): ?>
    <div class="alert alert-warning">
        Active users exist but none appear in the Directory. This usually means profiles need completing
        (<code>profile_tier</code> is 0). Run in phpMyAdmin:
        <code>UPDATE users SET profile_tier = 1 WHERE deleted_at IS NULL AND suburb != '' AND profile_tier = 0;</code>
    </div>
    <?php elseif ($stats['users'] === 0 && $stats['suspended'] === 0): ?>
    <div class="alert alert-error">
        No users in the database. If you re-imported <code>schema.sql</code>, all accounts were wiped.
        Restore from backup or use <code>setup.php</code> / <code>seed_profiles.sql</code> to recreate accounts.
    </div>
    <?php endif; ?>
    <?php if ($stats['incomplete_profile'] > 0): ?>
    <p class="muted"><?= $stats['incomplete_profile'] ?> active user(s) have incomplete profiles (hidden from Directory).</p>
    <?php endif; ?>
    <div class="btn-row btn-row--spaced">
        <a href="<?= e(APP_PATH) ?>/admin/users.php" class="btn btn-primary">Manage users</a>
        <a href="<?= e(APP_PATH) ?>/admin/reports.php" class="btn btn-secondary">View reports</a>
        <a href="<?= e(APP_PATH) ?>/admin/audit.php" class="btn btn-secondary">Audit log</a>
        <a href="<?= e(APP_PATH) ?>/admin/backup.php" class="btn btn-secondary">Download backup</a>
        <a href="<?= e(APP_PATH) ?>/admin/seed_demo.php" class="btn btn-secondary">Demo users</a>
        <a href="<?= e(APP_PATH) ?>/admin/seed_test.php" class="btn btn-secondary">Test users (200)</a>
        <a href="<?= e(APP_PATH) ?>/admin/logout.php" class="btn btn-secondary">Logout</a>
    </div>
</div>
<?php
render_layout('Admin', ob_get_clean(), $admin);
