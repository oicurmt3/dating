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
    } elseif ($action === 'block') {
        $username = trim($_POST['username'] ?? '');
        $stmt = db()->prepare('SELECT id FROM users WHERE username = ? AND deleted_at IS NULL AND id != ?');
        $stmt->execute([$username, $user['id']]);
        $target = $stmt->fetch();
        if ($target) {
            user_block((int) $user['id'], (int) $target['id']);
            flash_set('success', 'User blocked. Manage your list on Dashboard → Blocked.');
        } else {
            flash_set('error', 'User not found.');
        }
        redirect('profile.php#block-user');
    } elseif ($action === 'report') {
        $username = trim($_POST['username'] ?? '');
        $reason = $_POST['reason'] ?? 'other';
        if (!in_array($reason, ['harassment', 'fake', 'other'], true)) {
            $reason = 'other';
        }
        $stmt = db()->prepare('SELECT id FROM users WHERE username = ? AND deleted_at IS NULL AND id != ?');
        $stmt->execute([$username, $user['id']]);
        $target = $stmt->fetch();
        if ($target) {
            db()->prepare('INSERT INTO reports (reporter_id, reported_id, reason) VALUES (?, ?, ?)')
                ->execute([$user['id'], $target['id'], $reason]);
            flash_set('success', 'Report submitted.');
        } else {
            flash_set('error', 'User not found.');
        }
        redirect('profile.php');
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
    } elseif ($action === 'delete') {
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

ob_start();
?>
<div class="card">
    <h1>Your profile</h1>
    <?php if ((int) ($user['profile_tier'] ?? 0) < 1): ?>
    <div class="alert alert-info">Complete the <a href="<?= e(APP_PATH) ?>/profile_setup.php">profile setup wizard</a> to see matches.</div>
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

        <section class="profile-section">
            <h2 class="section-title">Basics</h2>
            <div class="form-group">
                <label>Username</label>
                <input type="text" value="<?= e($user['username']) ?>" disabled>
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
        </section>

        <section class="profile-section">
            <h2 class="section-title">About me &amp; match preferences</h2>
            <p class="muted match-legend">
                <strong>Me</strong> = describes you.
                <strong>Match</strong> = what you prefer in your match.
                Button cycles:
                <span class="match-legend-ignore">No preference</span> →
                <span class="match-legend-prefer">Prefer</span> →
                <span class="match-legend-hard">Essential</span> →
                <span class="match-legend-prefer-not">Prefer not</span> →
                <span class="match-legend-never">Deal breaker</span>.
            </p>
            <?php render_match_sliders_section($user); ?>
            <?php render_core_profile_fields($user, $matchPrefs, true); ?>
        </section>

        <section class="profile-section">
            <?php render_advanced_profile_fields($user, $matchPrefs, (int) ($user['profile_tier'] ?? 0) < 2, true); ?>
        </section>

        <?php render_messenger_profile_fields($user['messenger'] ?? user_messenger_empty_profile()); ?>

        <div class="form-actions-sticky">
        <button type="submit" class="btn btn-primary btn-block-mobile">Save profile</button>
        </div>
    </form>
</div>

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
    <hr class="section-divider">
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

<div class="card" id="block-user">
    <h2>Block a user</h2>
    <p class="muted">Blocked people disappear from your Directory. Unblock them from <a href="<?= e(APP_PATH) ?>/matches.php?tab=blocks">Dashboard → Blocked</a>.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="block">
        <div class="form-group">
            <label for="block_username">Username to block</label>
            <input type="text" id="block_username" name="username" required>
        </div>
        <button type="submit" class="btn btn-secondary">Block</button>
    </form>
</div>

<div class="card">
    <h2>Report a user</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="report">
        <div class="form-group">
            <label for="report_username">Username to report</label>
            <input type="text" id="report_username" name="username" required>
        </div>
        <div class="form-group">
            <label for="reason">Reason</label>
            <select id="reason" name="reason">
                <option value="harassment">Harassment</option>
                <option value="fake">Fake profile</option>
                <option value="other">Other</option>
            </select>
        </div>
        <button type="submit" class="btn btn-secondary" data-confirm="Submit this report to the admin?">Report</button>
    </form>
</div>

<div class="card">
    <h2>Delete account</h2>
    <p class="muted">This permanently removes your profile and matches.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <button type="submit" class="btn btn-danger" data-confirm="Delete your account permanently?">Delete account</button>
    </form>
</div>
<?php
render_layout('Profile', ob_get_clean(), $user);
