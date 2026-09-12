<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    $u = current_user();
    redirect((int) ($u['profile_tier'] ?? 0) < 1 ? 'profile_setup.php' : 'directory.php');
}

$error = '';
$totpStep = login_pending_get() !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? 'login';

    if ($action === 'totp') {
        $pending = login_pending_get();
        $totpCode = totp_sanitize_code($_POST['totp_code'] ?? '');
        if ($pending === null || strlen($totpCode) !== 6) {
            $error = generic_auth_error();
            $totpStep = $pending !== null;
        } elseif (!rate_limit_check('totp_login', 'user_' . $pending['id'], TOTP_RATE_LIMIT, TOTP_RATE_WINDOW)) {
            $error = generic_auth_error();
            $totpStep = true;
        } elseif (!totp_verify_for_user($pending['id'], $totpCode)) {
            rate_limit_hit('totp_login', 'user_' . $pending['id'], TOTP_RATE_WINDOW);
            $error = generic_auth_error();
            $totpStep = true;
        } else {
            login_pending_clear();
            login_user($pending['id'], $pending['session_version']);
            login_redirect_for_user($pending['profile_tier'], $pending['is_admin']);
        }
    } elseif ($action === 'cancel_totp') {
        login_pending_clear();
        redirect('index.php');
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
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
                $userId = (int) $user['id'];
                $sessionVersion = (int) $user['session_version'];
                $profileTier = (int) ($user['profile_tier'] ?? 0);
                $isAdmin = (int) ($user['is_admin'] ?? 0);
                if (user_login_totp_required($userId)) {
                    login_pending_set($userId, $sessionVersion, $profileTier, $isAdmin);
                    $totpStep = true;
                } else {
                    login_user($userId, $sessionVersion);
                    login_redirect_for_user($profileTier, $isAdmin);
                }
            } else {
                $error = generic_auth_error();
            }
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
        <?php if ($totpStep): ?>
        <p class="muted">Enter the 6-digit code from your authenticator app to finish logging in.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="totp">
            <?php render_totp_code_field('Authenticator code (6 digits)'); ?>
            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
        <form method="post" style="margin-top:0.75rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_totp">
            <button type="submit" class="btn btn-secondary">Back</button>
        </form>
        <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autocomplete="username">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary">Log in</button>
        </form>
        <?php endif; ?>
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
