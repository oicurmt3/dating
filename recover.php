<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (identity_table_ready()) {
    flash_set('info', 'Password reset is no longer used. Sign in with Google, Facebook, or a passkey, or link a method from Profile after signing in.');
    redirect('index.php');
}

if (current_user()) {
    redirect('directory.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim($_POST['username'] ?? '');
    $totpCode = totp_sanitize_code($_POST['totp_code'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if ($username === '' || strlen($totpCode) !== 6 || !password_valid($password) || $password !== $confirm) {
        $error = 'Please check your details and try again.';
    } elseif (!rate_limit_check('recover', $username, LOGIN_RATE_LIMIT, LOGIN_RATE_WINDOW)) {
        $error = generic_auth_error();
    } else {
        rate_limit_hit('recover', $username, LOGIN_RATE_WINDOW);
        $stmt = db()->prepare('SELECT id FROM users WHERE username = ? AND deleted_at IS NULL');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !totp_user_has((int) $user['id'])) {
            usleep(random_int(100000, 300000));
            $error = generic_auth_error();
        } elseif (!rate_limit_check('totp_recover', 'user_' . $user['id'], TOTP_RATE_LIMIT, TOTP_RATE_WINDOW)) {
            $error = generic_auth_error();
        } elseif (!totp_verify_for_user((int) $user['id'], $totpCode)) {
            rate_limit_hit('totp_recover', 'user_' . $user['id'], TOTP_RATE_WINDOW);
            usleep(random_int(100000, 300000));
            $error = generic_auth_error();
        } else {
            $userId = (int) $user['id'];
            $hash = hash_password($password);
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $userId]);
            bump_session_version($userId);
            flash_set('success', 'Password reset complete. Log in with your new password.');
            redirect('index.php');
        }
    }
}

ob_start();
?>
<div class="auth-page" style="max-width:600px">
    <div class="card">
        <h1>Reset password</h1>
        <p class="card-intro">Enter your username, authenticator code, and a new password. If you lose your authenticator app, your account cannot be recovered.</p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autocomplete="username">
            </div>
            <?php render_totp_code_field(); ?>
            <div class="form-group">
                <label for="password">New password (min 12 characters)</label>
                <input type="password" id="password" name="password" required minlength="12" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirm new password</label>
                <input type="password" id="password_confirm" name="password_confirm" required minlength="12" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary">Reset password</button>
        </form>
        <p style="margin-top:1rem"><a href="<?= e(APP_PATH) ?>/index.php">Back to login</a></p>
    </div>
</div>
<?php
render_layout('Reset password', ob_get_clean(), null);
