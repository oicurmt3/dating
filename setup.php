<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    $u = current_user();
    redirect((int) ($u['is_admin'] ?? 0) ? 'admin/index.php' : ((int) ($u['profile_tier'] ?? 0) < 1 ? 'profile_setup.php' : 'directory.php'));
}

require_setup_access();

$step = (int) ($_GET['step'] ?? $_SESSION['setup_step'] ?? 1);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'credentials') {
        if (!rate_limit_check('setup', client_ip(), REGISTER_RATE_LIMIT, REGISTER_RATE_WINDOW)) {
            $error = 'Setup is temporarily unavailable. Please try again later.';
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $age = (int) ($_POST['age'] ?? 0);
            $confirmAge = !empty($_POST['confirm_age']);

            if (!username_valid($username) || !password_valid($password) || $age < 18 || !$confirmAge) {
                $error = 'Please check your details and try again.';
            } else {
                $stmt = db()->prepare('SELECT 1 FROM users WHERE username = ?');
                $stmt->execute([$username]);
                if ($stmt->fetch()) {
                    $error = 'Please check your details and try again.';
                } else {
                    rate_limit_hit('setup', client_ip(), REGISTER_RATE_WINDOW);
                    $_SESSION['setup_step'] = 2;
                    $_SESSION['setup_username'] = $username;
                    $_SESSION['setup_password'] = $password;
                    $_SESSION['setup_age'] = $age;
                    totp_begin_enrollment_session('setup');
                    redirect('setup.php?step=2');
                }
            }
        }
    } elseif ($action === 'verify_totp') {
        $secret = totp_enrollment_secret('setup');
        $code = totp_sanitize_code($_POST['totp_code'] ?? '');
        if ($secret === null || empty($_SESSION['setup_username'])) {
            redirect('setup.php');
        }
        if (!totp_verify_code($secret, $code)) {
            $error = 'Invalid authenticator code. Check your app and try again.';
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $hash = hash_password($_SESSION['setup_password']);
                $insert = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, age, suburb, interests, gender, looking_for, is_admin)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
                );
                $insert->execute([
                    $_SESSION['setup_username'],
                    $hash,
                    $_SESSION['setup_age'],
                    '',
                    '',
                    'male',
                    'any',
                ]);
                $userId = (int) $pdo->lastInsertId();
                totp_store($userId, $secret);
                $pdo->commit();

                $stmt = $pdo->prepare('SELECT session_version FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $sv = (int) $stmt->fetchColumn();

                unset(
                    $_SESSION['setup_step'],
                    $_SESSION['setup_username'],
                    $_SESSION['setup_password'],
                    $_SESSION['setup_age'],
                    $_SESSION['setup_token']
                );
                totp_clear_enrollment_session('setup');

                login_user($userId, $sv);
                flash_set('success', 'Admin account created. Remove SETUP_TOKEN from config.local.php, then complete your profile when ready.');
                redirect('admin/index.php');
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Setup failed. Please try again.';
            }
        }
    }
}

$step = (int) ($_GET['step'] ?? $_SESSION['setup_step'] ?? 1);
$setupSecret = totp_enrollment_secret('setup');

ob_start();
?>
<div class="auth-page" style="max-width:600px">
    <div class="card">
        <h1>Site setup</h1>
        <p class="muted">Create the first administrator account. This page works only once, before any admin exists.</p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="credentials">
            <div class="form-group">
                <label for="username">Admin username (3–50 chars, letters/numbers/underscore)</label>
                <input type="text" id="username" name="username" required pattern="[a-zA-Z0-9_]{3,50}">
            </div>
            <div class="form-group">
                <label for="password">Password (min 12 characters)</label>
                <input type="password" id="password" name="password" required minlength="12">
            </div>
            <div class="form-group">
                <label for="age">Age</label>
                <input type="number" id="age" name="age" required min="18" max="120">
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="confirm_age" value="1" required> I confirm I am 18 or older</label>
            </div>
            <button type="submit" class="btn btn-primary">Continue</button>
        </form>

        <?php elseif ($step === 2 && $setupSecret && !empty($_SESSION['setup_username'])): ?>
        <?php render_totp_enroll_panel((string) $_SESSION['setup_username'], $setupSecret, 'Set up admin authenticator'); ?>
        <form method="post" style="margin-top:1rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify_totp">
            <?php render_totp_code_field(); ?>
            <button type="submit" class="btn btn-primary">Verify and create admin account</button>
        </form>

        <?php else: ?>
        <p><a href="<?= e(APP_PATH) ?>/setup.php?token=<?= e(urlencode($_SESSION['setup_token'] ?? '')) ?>">Start setup</a></p>
        <?php endif; ?>
    </div>
</div>
<script src="<?= e(APP_PATH) ?>/assets/qrcode.min.js?v=<?= e(ASSET_VERSION) ?>"></script>
<?php
render_layout('Site setup', ob_get_clean(), null);
