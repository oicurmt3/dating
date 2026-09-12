<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/ai_settings.php';
require_once __DIR__ . '/../includes/profile_summary_ai.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_ai_settings') {
    csrf_verify();
    $result = ai_settings_update([
        'ai_profile_summary' => !empty($_POST['ai_profile_summary']),
        'ai_field_suggestions' => !empty($_POST['ai_field_suggestions']),
    ]);
    if ($result['ok']) {
        audit_log($adminId, 'ai_settings_update', 'app_settings', 0);
        flash_set('success', 'AI feature settings saved.');
    } else {
        flash_set('error', $result['error'] ?? 'Could not save AI settings.');
    }
    redirect('admin/index.php#ai-settings');
}

$stats = admin_dashboard_stats();
$aiSettingsReady = app_settings_table_exists();
$aiSettings = ai_settings_all();
$deepseekReady = deepseek_configured();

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

    <div class="section-divider matching-settings-panel" id="ai-settings">
        <h2>AI features</h2>
        <?php if (!$aiSettingsReady): ?>
        <div class="alert alert-info">Run <code>migration_ai_settings.sql</code> to enable these toggles.</div>
        <?php else: ?>
        <p class="admin-field-hint admin-field-hint--below">
            <?php if ($deepseekReady): ?>
            DeepSeek API key is configured. Turn each feature off to skip API calls and use built-in fallbacks instead.
            <?php else: ?>
            No <code>DEEPSEEK_API_KEY</code> in config — toggles are saved but API calls are already skipped until a key is set.
            <?php endif; ?>
        </p>
        <form method="post" class="profile-admin-form matching-settings-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_ai_settings">
            <div class="matching-settings-row matching-settings-row--stack">
                <label class="matching-settings-toggle">
                    <input type="checkbox" name="ai_profile_summary" value="1"<?= $aiSettings['ai_profile_summary'] ? ' checked' : '' ?>>
                    Directory profile Summary (DeepSeek)
                </label>
                <p class="admin-field-hint admin-field-hint--below">Members see a Summary button on expanded profiles. When off, PHP template text is used instead.</p>
            </div>
            <div class="matching-settings-row matching-settings-row--stack">
                <label class="matching-settings-toggle">
                    <input type="checkbox" name="ai_field_suggestions" value="1"<?= $aiSettings['ai_field_suggestions'] ? ' checked' : '' ?>>
                    Profile fields matching suggestions (DeepSeek)
                </label>
                <p class="admin-field-hint admin-field-hint--below">Admin → Profile fields shows AI suggestions after save. When off, heuristic suggestions are used instead.</p>
            </div>
            <div class="matching-settings-row">
                <button type="submit" class="btn btn-primary btn-sm">Save AI settings</button>
            </div>
        </form>
        <?php if ($deepseekReady && (!$aiSettings['ai_profile_summary'] || !$aiSettings['ai_field_suggestions'])): ?>
        <div class="alert alert-warning">One or more AI features are <strong>off</strong> — fallbacks are active for those features.</div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="btn-row btn-row--spaced">
        <a href="<?= e(APP_PATH) ?>/admin/users.php" class="btn btn-primary">Manage users</a>
        <a href="<?= e(APP_PATH) ?>/admin/profile_matching.php" class="btn btn-secondary">Matching</a>
        <a href="<?= e(APP_PATH) ?>/admin/reports.php" class="btn btn-secondary">View reports</a>
        <a href="<?= e(APP_PATH) ?>/admin/audit.php" class="btn btn-secondary">Audit log</a>
        <a href="<?= e(APP_PATH) ?>/admin/backup.php" class="btn btn-secondary">Download backup</a>
        <a href="<?= e(APP_PATH) ?>/admin/seed_demo.php" class="btn btn-secondary">Demo users</a>
        <a href="<?= e(APP_PATH) ?>/admin/seed_test.php" class="btn btn-secondary">Test users (200)</a>
        <a href="<?= e(APP_PATH) ?>/admin/logout.php" class="btn btn-secondary">Logout</a>
    </div>
    <?php
    $ieSection = 'all';
    $ieTitle = 'Import / export — all admin data';
    require __DIR__ . '/_import_export_panel.php';
    ?>
</div>
<?php
render_layout('Admin', ob_get_clean(), $admin);
