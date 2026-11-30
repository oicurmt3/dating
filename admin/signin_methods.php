<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/identity.php';
require_once __DIR__ . '/../includes/signin_methods.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'signin_methods';
$settingsReady = app_settings_table_exists();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (!$settingsReady) {
        flash_set('error', 'The app_settings table is missing. Run migration_invitations.sql first.');
        redirect('admin/signin_methods.php');
    }
    if (($_POST['action'] ?? '') === 'save_signin_methods') {
        $signup = !empty($_POST['federated_signup']);
        $signin = !empty($_POST['federated_signin']);
        federated_set_setting(FEDERATED_SIGNUP_KEY, $signup);
        federated_set_setting(FEDERATED_SIGNIN_KEY, $signin);
        audit_log(
            $adminId,
            'signin_methods_update',
            'app_settings',
            ($signup ? 1 : 0) * 10 + ($signin ? 1 : 0)
        );
        flash_set('success', 'Sign-in settings saved.');
        redirect('admin/signin_methods.php');
    }
    flash_set('error', 'Unknown action.');
    redirect('admin/signin_methods.php');
}

$signupOn = federated_signup_enabled();
$signinOn = federated_signin_enabled();

$members = 0;
$noPasskey = 0;
if (function_exists('identity_table_ready') && identity_table_ready()) {
    $members = (int) db()->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn();
    $noPasskey = (int) db()->query(
        "SELECT COUNT(*) FROM users u
         WHERE u.deleted_at IS NULL
           AND NOT EXISTS (SELECT 1 FROM user_identities i WHERE i.user_id = u.id AND i.provider = 'passkey')"
    )->fetchColumn();
}

ob_start();
?>
<div class="card">
    <h1>Sign-in methods</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="card-intro muted">
        Control whether Google and Facebook can be used to create accounts or sign in. Passkeys always work.
        Admins can always sign in with Google or Facebook.
    </p>

    <?php if (!$settingsReady): ?>
    <div class="alert alert-error">Run <code>migration_invitations.sql</code> to create the <code>app_settings</code> table.</div>
    <?php else: ?>

    <div class="stats-grid">
        <div class="stat-card"><div class="number"><?= $members ?></div><div class="label">Active members</div></div>
        <div class="stat-card"><div class="number"><?= $noPasskey ?></div><div class="label">Members with no passkey</div></div>
    </div>
    <p class="muted">
        Members with no passkey would be locked out if you switch off Google and Facebook sign-in.
        Wait until this number is at or near zero.
    </p>

    <div class="matching-settings-panel">
        <h2>Google and Facebook</h2>
        <form method="post" class="profile-admin-form matching-settings-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_signin_methods">
            <input type="hidden" name="federated_signup" value="0">
            <input type="hidden" name="federated_signin" value="0">
            <label class="matching-settings-toggle">
                <input type="checkbox" name="federated_signup" value="1"<?= $signupOn ? ' checked' : '' ?>>
                Allow new Google/Facebook sign-ups
            </label>
            <p class="admin-field-hint admin-field-hint--below">
                When off, new accounts can only be created with a passkey.
            </p>
            <label class="matching-settings-toggle">
                <input type="checkbox" name="federated_signin" value="1"<?= $signinOn ? ' checked' : '' ?>>
                Allow Google/Facebook sign-in for existing members
            </label>
            <p class="admin-field-hint admin-field-hint--below">
                When off, existing members must use a passkey. Admins are not affected. Members also cannot link
                a new Google or Facebook login.
            </p>
            <button type="submit" class="btn btn-primary btn-sm">Save</button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
render_layout('Sign-in methods', $content, $admin);
