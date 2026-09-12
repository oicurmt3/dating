<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    $u = current_user();
    if (!totp_user_has((int) $u['id'])) {
        redirect('totp_enroll.php');
    }
    redirect((int) ($u['profile_tier'] ?? 0) < 1 ? 'profile_setup.php' : 'directory.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $totpCode = totp_sanitize_code($_POST['totp_code'] ?? '');

    if ($username === '' || $password === '' || strlen($totpCode) !== 6) {
        $error = generic_auth_error();
    } elseif (!rate_limit_check('login', $username, LOGIN_RATE_LIMIT, LOGIN_RATE_WINDOW)) {
        $error = generic_auth_error();
    } else {
        rate_limit_hit('login', $username, LOGIN_RATE_WINDOW);
        $loginCols = ['id', 'password_hash', 'session_version'];
        if (db_column_exists('users', 'profile_tier')) {
            $loginCols[] = 'profile_tier';
        }
        if (db_column_exists('users', 'is_admin')) {
            $loginCols[] = 'is_admin';
        }
        $stmt = db()->prepare(
            'SELECT ' . implode(', ', $loginCols) . ' FROM users WHERE username = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && verify_password($password, $user['password_hash'])) {
            if (!totp_user_has((int) $user['id'])) {
                login_user((int) $user['id'], (int) $user['session_version']);
                redirect('totp_enroll.php');
            }
            if (!rate_limit_check('totp_login', 'user_' . $user['id'], TOTP_RATE_LIMIT, TOTP_RATE_WINDOW)) {
                $error = generic_auth_error();
            } elseif (!totp_verify_for_user((int) $user['id'], $totpCode)) {
                rate_limit_hit('totp_login', 'user_' . $user['id'], TOTP_RATE_WINDOW);
                $error = generic_auth_error();
            } else {
                login_user((int) $user['id'], (int) $user['session_version']);
                if ((int) ($user['is_admin'] ?? 0)) {
                    redirect('admin/index.php');
                }
                redirect((int) ($user['profile_tier'] ?? 0) < 1 ? 'profile_setup.php' : 'directory.php');
            }
        } else {
            $error = generic_auth_error();
        }
    }
}

ob_start();
?>
<div class="auth-page">
    <div class="card">
        <h1>Welcome</h1>
        <p class="muted">A free, private, no-email way to find your match and connect using your anonymous WhatsApp or Signal Messenger username. <a href="<?= e(APP_PATH) ?>/faq.php">Read more</a></p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autocomplete="username">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>
            <?php render_totp_code_field('Authenticator code (6 digits)'); ?>
            <button type="submit" class="btn btn-primary">Log in</button>
        </form>
        <p style="margin-top:1rem">
            <?php if (!setup_pending()): ?>
            <a href="<?= e(APP_PATH) ?>/register.php">Create account</a> ·
            <?php endif; ?>
            <a href="<?= e(APP_PATH) ?>/recover.php">Reset password</a> ·
            <a href="<?= e(APP_PATH) ?>/faq.php">FAQ &amp; help</a>
        </p>
    </div>
</div>
<?php
render_layout('Login', ob_get_clean(), null);
