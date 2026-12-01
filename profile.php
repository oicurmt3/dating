<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_totp_enrolled();
$totpChangeReady = !empty($_SESSION['profile_totp_change']);
$totpNewSecret = $totpChangeReady ? totp_enrollment_secret('profile_totp') : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'update') {
        $result = profile_save_full((int) $user['id'], $user, $_POST, false);
        if (!$result['ok']) {
            flash_set('error', implode(' ', $result['errors']));
        } else {
            $msg = 'Profile updated.';
            if (($result['match_prefs_saved'] ?? true) === false) {
                $msg .= ' Match preferences were not saved — ask the admin to run migration_profile_v3.sql.';
            }
            flash_set('success', $msg);
            redirect('profile.php');
        }
    } elseif ($action === 'totp_verify_current') {
        if (!totp_verify_for_user((int) $user['id'], totp_sanitize_code($_POST['current_totp'] ?? ''))) {
            flash_set('error', 'Current authenticator code is incorrect.');
        } else {
            $_SESSION['profile_totp_change'] = true;
            totp_begin_enrollment_session('profile_totp');
            flash_set('success', 'Scan the new QR code, then confirm with a code from your app.');
        }
        redirect('profile.php#authenticator');
    } elseif ($action === 'totp_save_new') {
        if (empty($_SESSION['profile_totp_change'])) {
            redirect('profile.php');
        }
        $secret = totp_enrollment_secret('profile_totp');
        $code = totp_sanitize_code($_POST['new_totp'] ?? '');
        if ($secret === null || !totp_verify_code($secret, $code)) {
            flash_set('error', 'New authenticator code is incorrect.');
        } else {
            totp_store((int) $user['id'], $secret);
            totp_clear_enrollment_session('profile_totp');
            unset($_SESSION['profile_totp_change']);
            bump_session_version((int) $user['id']);
            logout_user();
            flash_set('success', 'Authenticator updated. Log in again with your new app entry.');
            redirect('index.php');
        }
        redirect('profile.php#authenticator');
    } elseif ($action === 'totp_cancel_change') {
        unset($_SESSION['profile_totp_change']);
        totp_clear_enrollment_session('profile_totp');
        redirect('profile.php');
    } elseif ($action === 'totp_login_setting') {
        $wantEnabled = !empty($_POST['login_totp_required']);
        $code = totp_sanitize_code($_POST['current_totp'] ?? '');
        if (strlen($code) !== 6) {
            flash_set('error', 'Enter your authenticator code to confirm this change.');
        } elseif (!totp_verify_for_user((int) $user['id'], $code)) {
            flash_set('error', 'Authenticator code is incorrect.');
        } elseif (!db_column_exists('users', 'login_totp_required')) {
            flash_set('error', 'Login setting is unavailable — ask the admin to run migration_login_totp_optional.sql.');
        } else {
            try {
                user_set_login_totp_required((int) $user['id'], $wantEnabled);
                flash_set('success', $wantEnabled
                    ? 'Login will now require your authenticator code.'
                    : 'Login no longer requires your authenticator code.');
            } catch (RuntimeException $e) {
                flash_set('error', $e->getMessage());
            }
        }
        redirect('profile.php#authenticator');
    } elseif ($action === 'unlink_identity') {
        $identityId = (string) ($_POST['identity_id'] ?? '');
        try {
            identity_unlink($identityId, (int) $user['id']);
            flash_set('success', 'Login method removed.');
        } catch (RuntimeException $e) {
            flash_set('error', $e->getMessage());
        }
        redirect('profile.php#login-methods');
    } elseif ($action === 'invite_delete') {
        $deleted = invite_delete_code((int) $user['id'], invite_normalise_code((string) ($_POST['invite_code'] ?? '')));
        flash_set($deleted ? 'success' : 'error', $deleted
            ? 'Invitation code deleted.'
            : 'That code could not be deleted. It may already be used or expired.');
        redirect('profile.php#invite-friends');
    } elseif ($action === 'invite_create') {
        $inviteKey = 'u' . (int) $user['id'];
        if (!rate_limit_check('invite_create', $inviteKey, 20, 3600)) {
            flash_set('error', 'Too many new codes. Please try again later.');
        } else {
            rate_limit_hit('invite_create', $inviteKey, 3600);
            try {
                invite_create_code((int) $user['id']);
                flash_set('success', 'New invitation code created.');
            } catch (RuntimeException $e) {
                flash_set('error', $e->getMessage());
            }
        }
        redirect('profile.php#invite-friends');
    } elseif ($action === 'delete') {
        if (identity_table_ready() && !step_up_recent()) {
            flash_set('error', 'Confirm your identity under Login methods before deleting your account.');
            redirect('profile.php#login-methods');
        }
        if (!user_display_name_is_set($user)) {
            flash_set('error', 'Set a display name on your profile before you can delete your account.');
            redirect('profile.php#delete-account');
        }
        $typedUsername = trim((string) ($_POST['delete_confirm_username'] ?? ''));
        $currentUsername = trim((string) ($user['username'] ?? ''));
        if ($typedUsername === '' || !hash_equals($currentUsername, $typedUsername)) {
            flash_set('error', 'Type your exact display name to confirm account deletion.');
            redirect('profile.php#delete-account');
        }
        $pdo = db();
        $userId = (int) $user['id'];
        delete_user_data($userId);
        bump_session_version($userId);
        $pdo->prepare('UPDATE users SET username=?, deleted_at=NOW() WHERE id=?')
            ->execute(['deleted_' . $userId, $userId]);
        logout_user();
        flash_set('success', 'Your account has been deleted.');
        redirect('index.php');
    }
}

$user = profile_attach_extras(require_totp_enrolled());
$totpChangeReady = !empty($_SESSION['profile_totp_change']);
$totpNewSecret = $totpChangeReady ? totp_enrollment_secret('profile_totp') : null;
$matchPrefs = $user['match_options'];
$modernAuth = identity_table_ready();
$profileExtraScripts = $modernAuth ? auth_entry_script_tags() : null;

ob_start();
?>
<div class="card">
    <h1>Your profile</h1>
    <?php if (!user_profile_is_complete($user)): ?>
    <div class="alert alert-info"><?php if (!user_display_name_is_set($user)): ?>Choose a display name below or in the <a href="<?= e(APP_PATH) ?>/profile_setup.php">profile setup wizard</a><?php else: ?>Complete the <a href="<?= e(APP_PATH) ?>/profile_setup.php">profile setup wizard</a><?php endif; ?> to see matches.</div>
    <?php elseif ((int) $user['profile_tier'] < 2): ?>
    <div class="alert alert-info"><strong>Improve your matches</strong> — add optional details in the section below.</div>
    <?php endif; ?>

    <?php if ((int) ($user['profile_tier'] ?? 0) >= 1 && ($user['suburb'] ?? '') !== ''): ?>
    <?php render_public_profile_preview($user); ?>
    <?php endif; ?>

    <form method="post" class="profile-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="match_options_json" value="">

        <?php profile_collapsible_section_begin('Basics', 'basics'); ?>
            <div class="form-group">
                <label for="username">Display name</label>
                <?php $displayNameLocked = user_display_name_is_set($user); ?>
                <input type="text" id="username" name="username" required
                    minlength="<?= (int) DISPLAY_NAME_MIN_LEN ?>" maxlength="<?= (int) DISPLAY_NAME_MAX_LEN ?>"
                    pattern="<?= e(display_name_html_pattern()) ?>" autocomplete="nickname" spellcheck="false"
                    title="<?= e(display_name_validation_message()) ?>"
                    value="<?= e((string) ($user['username'] ?? '')) ?>"
                    data-original-display-name="<?= e((string) ($user['username'] ?? '')) ?>"
                    placeholder="e.g. SunnyPerth_42"
                    <?= $displayNameLocked ? ' readonly' : '' ?>>
                <div class="display-name-hints">
                    <p>Your public profile name — not your real name. No spaces or hyphens; letters, numbers, and underscores only (<?= (int) DISPLAY_NAME_MIN_LEN ?>–<?= (int) DISPLAY_NAME_MAX_LEN ?> characters).</p>
                    <?php if ($displayNameLocked): ?>
                    <p class="muted">Display name cannot be changed.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="form-group">
                <label for="age">Age</label>
                <input type="number" id="age" name="age" value="<?= (int) $user['age'] ?>" min="18" max="120" required>
            </div>
            <div class="form-group suburb-field">
                <label for="suburb">Town / suburb (WA)</label>
                <div class="suburb-row">
                    <input type="search" id="suburb" name="suburb" list="wa-suburbs-list"
                        value="<?= e($user['suburb']) ?>" required autocomplete="off">
                    <button type="button" class="btn btn-secondary btn-sm" id="detect-suburb-btn"
                        data-api-url="<?= e(APP_PATH) ?>/nearest_suburb.php">Use my location</button>
                </div>
                <datalist id="wa-suburbs-list">
                    <?php foreach (wa_suburbs() as $sub): ?>
                    <option value="<?= e($sub) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <p class="muted suburb-gps-hint" id="suburb-gps-status"></p>
            </div>
            <div class="form-group">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                    <option value="male" <?= $user['gender'] === 'male' ? 'selected' : '' ?>>Male</option>
                    <option value="female" <?= $user['gender'] === 'female' ? 'selected' : '' ?>>Female</option>
                </select>
            </div>
            <div class="form-group">
                <label for="looking_for">Looking for</label>
                <select id="looking_for" name="looking_for">
                    <option value="male" <?= $user['looking_for'] === 'male' ? 'selected' : '' ?>>Male</option>
                    <option value="female" <?= $user['looking_for'] === 'female' ? 'selected' : '' ?>>Female</option>
                    <option value="any" <?= $user['looking_for'] === 'any' ? 'selected' : '' ?>>Any</option>
                </select>
            </div>
        <?php profile_collapsible_section_end(); ?>

        <?php profile_collapsible_section_begin('About me & match preferences', 'about-me'); ?>
            <?php render_match_sliders_section($user); ?>
            <?php render_core_profile_fields($user, $matchPrefs, true); ?>
            <?php render_advanced_profile_fields($user, $matchPrefs, true, true); ?>
        <?php profile_collapsible_section_end(); ?>

        <?php render_messenger_profile_fields($user['messenger'] ?? user_messenger_empty_profile()); ?>

        <?php render_dating_profile_fields(dating_sites_load_for_user((int) $user['id'])); ?>

        <div class="form-actions-sticky">
        <button type="submit" class="btn btn-primary btn-block-mobile">Save profile</button>
        </div>
    </form>
</div>

<?php render_login_methods_panel((int) $user['id']); ?>
<?php render_invite_panel((int) $user['id']); ?>

<?php if (!$modernAuth): ?>
<div class="card" id="authenticator">
    <h2>Authenticator app</h2>
    <p class="muted">Your authenticator is required to register, reset your password, reveal a match&apos;s messenger username, and change this app. If you lose it, your account cannot be recovered.</p>
    <?php if (db_column_exists('users', 'login_totp_required')): ?>
    <?php $loginTotpOn = (int) ($user['login_totp_required'] ?? 0) === 1; ?>
    <form method="post" class="totp-login-setting-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_login_setting">
        <input type="hidden" name="login_totp_required" value="0">
        <div class="form-group">
            <label>
                <input type="checkbox" name="login_totp_required" value="1"<?= $loginTotpOn ? ' checked' : '' ?>>
                Require authenticator code when logging in
            </label>
            <p class="muted" style="margin-top:0.35rem">Off by default. Turn on for extra protection — you will enter a code after your password each time you log in.</p>
        </div>
        <?php render_totp_code_field('Authenticator code to confirm'); ?>
        <button type="submit" class="btn btn-secondary">Save login setting</button>
    </form>
    <hr>
    <?php endif; ?>
    <?php if ($totpChangeReady && $totpNewSecret): ?>
    <?php render_totp_enroll_panel((string) $user['username'], $totpNewSecret, 'Scan new authenticator'); ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_save_new">
        <?php render_totp_code_field('Code from new authenticator'); ?>
        <button type="submit" class="btn btn-primary">Save new authenticator</button>
    </form>
    <form method="post" style="margin-top:0.75rem">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_cancel_change">
        <button type="submit" class="btn btn-secondary">Cancel</button>
    </form>
    <?php else: ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_verify_current">
        <?php render_totp_code_field('Current authenticator code'); ?>
        <button type="submit" class="btn btn-secondary">Change authenticator</button>
    </form>
    <?php endif; ?>
</div>
<script src="<?= e(APP_PATH) ?>/assets/qrcode.min.js?v=<?= e(ASSET_VERSION) ?>"></script>
<?php endif; ?>

<div class="card" id="delete-account">
    <h2>Delete account</h2>
    <p class="muted">This permanently removes your profile and matches.</p>
    <?php if (!user_display_name_is_set($user)): ?>
    <p class="auth-hint">Set a display name under <strong>Basics</strong> before you can delete your account.</p>
    <?php else: ?>
    <form method="post" class="delete-account-form" id="delete-account-form"
        data-expected-username="<?= e((string) $user['username']) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <div class="delete-account-step" id="delete-account-step-1">
            <button type="button" class="btn btn-danger" id="delete-account-begin">Delete account</button>
        </div>
        <div class="delete-account-step" id="delete-account-step-2" hidden>
            <p class="auth-hint">Type your display name <strong><?= e((string) $user['username']) ?></strong> exactly as shown, then confirm again.</p>
            <div class="form-group">
                <label for="delete_confirm_username">Display name</label>
                <input type="text" id="delete_confirm_username" name="delete_confirm_username" required
                    autocomplete="off" spellcheck="false" inputmode="verbatim"
                    minlength="<?= (int) DISPLAY_NAME_MIN_LEN ?>" maxlength="<?= (int) DISPLAY_NAME_MAX_LEN ?>"
                    pattern="<?= e(display_name_html_pattern()) ?>">
            </div>
            <div class="btn-row">
                <button type="submit" class="btn btn-danger" id="delete-account-submit" disabled
                    data-confirm="This cannot be undone. Delete your account permanently?">Delete account permanently</button>
                <button type="button" class="btn btn-secondary" id="delete-account-cancel">Cancel</button>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>
<?php
render_layout('Profile', ob_get_clean(), $user, null, $profileExtraScripts);
