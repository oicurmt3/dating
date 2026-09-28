<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    $u = current_user();
    redirect((int) ($u['is_admin'] ?? 0) ? 'admin/index.php' : (user_profile_is_complete($u) ? 'directory.php' : 'profile_setup.php'));
}

require_setup_access();

if (!identity_table_ready()) {
    http_response_code(503);
    exit('Run migration_user_identities.sql and configure OAuth before site setup.');
}

$step = (int) ($_GET['step'] ?? $_SESSION['setup_step'] ?? 1);
$error = '';
$extraScripts = auth_entry_script_tags();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'basics') {
        if (!rate_limit_check('setup', client_ip(), REGISTER_RATE_LIMIT, REGISTER_RATE_WINDOW)) {
            $error = 'Setup is temporarily unavailable. Please try again later.';
        } else {
            $username = trim($_POST['username'] ?? '');
            $age = (int) ($_POST['age'] ?? 0);
            $confirmAge = !empty($_POST['confirm_age']);

            if (!username_valid($username) || $age < 18 || !$confirmAge) {
                $error = 'Please check your details and try again.';
            } else {
                $stmt = db()->prepare('SELECT 1 FROM users WHERE username = ? AND deleted_at IS NULL');
                $stmt->execute([$username]);
                if ($stmt->fetch()) {
                    $error = 'That username is already taken.';
                } else {
                    rate_limit_hit('setup', client_ip(), REGISTER_RATE_WINDOW);
                    $_SESSION['setup_step'] = 2;
                    $_SESSION['setup_username'] = $username;
                    $_SESSION['setup_age'] = $age;
                    $token = (string) ($_SESSION['setup_token'] ?? '');
                    redirect('setup.php?step=2' . ($token !== '' ? '&token=' . urlencode($token) : ''));
                }
            }
        }
    }
}

$step = (int) ($_GET['step'] ?? $_SESSION['setup_step'] ?? 1);

ob_start();
?>
<div class="auth-page" style="max-width:600px">
    <div class="card">
        <h1>Site setup</h1>
        <p class="muted">Create the first administrator account. This page works only once, before any admin exists. Sign in with Google, Facebook, or a passkey — we store only anonymous provider IDs, not your email or name.</p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="basics">
            <div class="form-group">
                <label for="username">Admin display name</label>
                <input type="text" id="username" name="username" required
                    minlength="<?= (int) DISPLAY_NAME_MIN_LEN ?>" maxlength="<?= (int) DISPLAY_NAME_MAX_LEN ?>"
                    pattern="<?= e(display_name_html_pattern()) ?>" autocomplete="nickname" spellcheck="false"
                    title="<?= e(display_name_validation_message()) ?>">
                <p class="muted">No spaces or hyphens; letters, numbers, and underscores only (<?= (int) DISPLAY_NAME_MIN_LEN ?>–<?= (int) DISPLAY_NAME_MAX_LEN ?> characters).</p>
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

        <?php elseif ($step === 2 && setup_admin_basics_valid()): ?>
        <p class="auth-hint">Display name <strong><?= e((string) $_SESSION['setup_username']) ?></strong> — choose how you will sign in as admin:</p>
        <?php render_auth_entry('setup'); ?>

        <?php else: ?>
        <?php
        $token = (string) ($_SESSION['setup_token'] ?? $_GET['token'] ?? '');
        ?>
        <p><a href="<?= e(APP_PATH) ?>/setup.php<?= $token !== '' ? '?token=' . e(urlencode($token)) : '' ?>">Start setup</a></p>
        <?php endif; ?>
    </div>
</div>
<?php
render_layout('Site setup', ob_get_clean(), null, null, $extraScripts);
