<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (setup_pending()) {
    http_response_code(503);
    exit('Registration is not available until site setup is complete.');
}

if (current_user()) {
    $u = current_user();
    redirect((int) ($u['profile_tier'] ?? 0) < 1 ? 'profile_setup.php' : 'directory.php');
}

$step = (int) ($_GET['step'] ?? $_SESSION['reg_step'] ?? 1);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'credentials') {
        if (!rate_limit_check('register', client_ip(), REGISTER_RATE_LIMIT, REGISTER_RATE_WINDOW)) {
            $error = 'Registration is temporarily unavailable. Please try again later.';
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
                    rate_limit_hit('register', client_ip(), REGISTER_RATE_WINDOW);
                    $_SESSION['reg_step'] = 2;
                    $_SESSION['reg_username'] = $username;
                    $_SESSION['reg_password'] = $password;
                    $_SESSION['reg_age'] = $age;
                    totp_begin_enrollment_session('reg');
                    redirect('register.php?step=2');
                }
            }
        }
    } elseif ($action === 'verify_totp') {
        $secret = totp_enrollment_secret('reg');
        $code = totp_sanitize_code($_POST['totp_code'] ?? '');
        if ($secret === null || empty($_SESSION['reg_username'])) {
            redirect('register.php');
        }
        if (!totp_verify_code($secret, $code)) {
            $error = 'Invalid authenticator code. Check your app and try again.';
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $hash = hash_password($_SESSION['reg_password']);
                $insert = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, age, suburb, interests, gender, looking_for)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute([
                    $_SESSION['reg_username'],
                    $hash,
                    $_SESSION['reg_age'],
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

                unset($_SESSION['reg_step'], $_SESSION['reg_username'], $_SESSION['reg_password'], $_SESSION['reg_age']);
                totp_clear_enrollment_session('reg');

                login_user($userId, $sv);
                flash_set('success', 'Account created. Please complete your profile.');
                redirect('profile_setup.php');
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}

$step = (int) ($_GET['step'] ?? $_SESSION['reg_step'] ?? 1);
$regSecret = totp_enrollment_secret('reg');

ob_start();
?>
<div class="auth-page" style="max-width:600px">
    <div class="card">
        <h1>Register</h1>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="credentials">
            <div class="form-group">
                <label for="username">Username (3–50 chars, letters/numbers/underscore)</label>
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

        <?php elseif ($step === 2 && $regSecret && !empty($_SESSION['reg_username'])): ?>
        <?php render_totp_enroll_panel((string) $_SESSION['reg_username'], $regSecret); ?>
        <form method="post" style="margin-top:1rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify_totp">
            <?php render_totp_code_field(); ?>
            <button type="submit" class="btn btn-primary">Verify and create account</button>
        </form>

        <?php else: ?>
        <p><a href="<?= e(APP_PATH) ?>/register.php">Start registration</a></p>
        <?php endif; ?>

        <p style="margin-top:1rem"><a href="<?= e(APP_PATH) ?>/index.php">Back to login</a> · <a href="<?= e(APP_PATH) ?>/faq.php">FAQ &amp; help</a></p>
    </div>
</div>
<script src="<?= e(APP_PATH) ?>/assets/qrcode.min.js?v=<?= e(ASSET_VERSION) ?>"></script>
<?php
render_layout('Register', ob_get_clean(), null);
