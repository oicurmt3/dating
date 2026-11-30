<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/admin_link_recovery.php';

if (!identity_table_ready()) {
    http_response_code(503);
    exit('Run migration_user_identities.sql before using recovery.');
}

require_admin_link_recovery_token();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (!rate_limit_check('admin_link_recovery', client_ip(), 5, 3600)) {
        $error = 'Too many attempts. Try again later.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'transfer') {
            $user = current_user();
            if (!$user) {
                $error = 'Create the temporary member account on the home page first (a passkey always works, or Google/Facebook if switched on), then return here.';
            } elseif ((int) $user['is_admin'] === 1 && user_has_login_identity((int) $user['id'])) {
                $error = 'You are already signed in as an admin with linked login methods.';
            } else {
                $adminUsername = trim((string) ($_POST['admin_username'] ?? ''));
                $admin = admin_link_recovery_find_admin_by_username($adminUsername);
                if ($admin === null) {
                    $error = 'No active admin found with that username.';
                } elseif ((int) $user['id'] === (int) $admin['id']) {
                    $error = 'Use a member account created by Google/Facebook login, not the admin row itself.';
                } elseif (!user_has_login_identity((int) $user['id'])) {
                    $error = 'Your current session has no linked login methods.';
                } else {
                    $deleteDonor = !empty($_POST['delete_donor']);
                    $donorId = (int) $user['id'];
                    $adminId = (int) $admin['id'];
                    $pdo = db();
                    try {
                        $pdo->beginTransaction();
                        $moved = transfer_login_identities_to_admin($adminId, $donorId);
                        if ($deleteDonor) {
                            admin_link_recovery_soft_delete_donor($donorId);
                        }
                        $pdo->commit();
                        rate_limit_hit('admin_link_recovery', client_ip(), 3600);
                        logout_user();
                        flash_set(
                            'success',
                            'Moved ' . $moved . ' login method(s) to admin “'
                            . $admin['username'] . '”. Sign in again with the same Google/Facebook/passkey — you should reach Admin.'
                        );
                        redirect('index.php');
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $error = $e->getMessage();
                    }
                }
            }
        }
    }
}

$user = current_user();
$adminsNeedingLink = [];
foreach (admin_link_recovery_user_summary() as $row) {
    if ($row['is_admin'] === 1 && $row['identity_count'] === 0 && $row['username'] !== null) {
        $adminsNeedingLink[] = $row;
    }
}

ob_start();
?>
<div class="auth-page" style="max-width:560px">
    <div class="card">
        <h1>Admin login recovery</h1>
        <p class="muted">One-time: move your current Google/Facebook/passkey login onto an existing admin account that has no linked sign-in yet.</p>
        <p class="auth-hint"><strong>Remove this page from the server after use.</strong> Access requires <code>SETUP_TOKEN</code> in the URL.</p>

        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($adminsNeedingLink === []): ?>
        <div class="alert alert-info">Every admin account already has at least one login method, or no admin username is set. Use normal sign-in or Profile → Login methods.</div>
        <?php elseif (!$user): ?>
        <div class="alert alert-info">
            Step 1: <a href="<?= e(APP_PATH) ?>/index.php">home page</a>: create a short-lived member account with a passkey (or Google or Facebook, if switched on). If invitation codes are on, enter a code first.
            Step 2: Open this recovery page again while still signed in.
        </div>
        <?php elseif ((int) $user['is_admin'] === 1 && user_has_login_identity((int) $user['id'])): ?>
        <div class="alert alert-success">You are signed in as admin with linked login methods. <a href="<?= e(APP_PATH) ?>/admin/index.php">Open Admin</a></div>
        <?php elseif (!user_has_login_identity((int) $user['id'])): ?>
        <div class="alert alert-error">Your session has no linked Google/Facebook/passkey. Sign out, then sign in with your passkey (or Google/Facebook if on) from the home page, and return here.</div>
        <?php else: ?>
        <p class="card-intro">Signed in as temporary user #<?= (int) $user['id'] ?> (not admin). Choose the admin username to receive your login methods.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="transfer">
            <div class="form-group">
                <label for="admin_username">Admin display name</label>
                <input type="text" id="admin_username" name="admin_username" required
                    minlength="<?= (int) DISPLAY_NAME_MIN_LEN ?>" maxlength="<?= (int) DISPLAY_NAME_MAX_LEN ?>"
                    pattern="<?= e(display_name_html_pattern()) ?>" autocomplete="off"
                    list="admin-usernames" placeholder="Exact admin profile name">
                <datalist id="admin-usernames">
                    <?php foreach ($adminsNeedingLink as $a): ?>
                    <option value="<?= e((string) $a['username']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="delete_donor" value="1" checked> Remove this temporary member account after transfer</label>
            </div>
            <button type="submit" class="btn btn-primary" data-confirm="Move your login methods to the admin account? You will be logged out.">Transfer login to admin</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php
render_layout('Admin login recovery', ob_get_clean(), $user);
