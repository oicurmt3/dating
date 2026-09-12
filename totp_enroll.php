<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

if (totp_user_has($userId)) {
    redirect((int) ($user['is_admin'] ?? 0) ? 'admin/index.php' : 'directory.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $code = totp_sanitize_code($_POST['totp_code'] ?? '');

    if ($action === 'verify') {
        $secret = totp_enrollment_secret('enroll');
        if ($secret === null) {
            $secret = totp_begin_enrollment_session('enroll');
        }
        if (!totp_verify_code($secret, $code)) {
            $error = 'Invalid authenticator code. Check your app and try again.';
        } else {
            totp_store($userId, $secret);
            totp_delete_recovery_words($userId);
            totp_clear_enrollment_session('enroll');
            flash_set('success', 'Authenticator enrolled. You will need a code on every login.');
            redirect((int) ($user['is_admin'] ?? 0) ? 'admin/index.php' : 'directory.php');
        }
    }
}

$secret = totp_enrollment_secret('enroll');
if ($secret === null) {
    $secret = totp_begin_enrollment_session('enroll');
}

ob_start();
?>
<div class="auth-page" style="max-width:600px">
    <div class="card">
        <h1>Enroll authenticator</h1>
        <p class="muted">Your account needs an authenticator app before you can continue.</p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php render_totp_enroll_panel((string) $user['username'], $secret); ?>
        <form method="post" style="margin-top:1rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify">
            <?php render_totp_code_field(); ?>
            <button type="submit" class="btn btn-primary">Verify and continue</button>
        </form>
    </div>
</div>
<script src="<?= e(APP_PATH) ?>/assets/qrcode.min.js?v=<?= e(ASSET_VERSION) ?>"></script>
<?php
render_layout('Enroll authenticator', ob_get_clean(), $user);
