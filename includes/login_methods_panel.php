<?php
declare(strict_types=1);

function render_login_methods_panel(int $userId): void
{
    if (!identity_table_ready()) {
        return;
    }
    $identities = identity_list_for_user($userId);
    $googleOk = auth_oauth_configured('google');
    $facebookOk = auth_oauth_configured('facebook');
    $hasGoogle = false;
    $hasFacebook = false;
    foreach ($identities as $row) {
        if ($row['provider'] === 'google') {
            $hasGoogle = true;
        }
        if ($row['provider'] === 'facebook') {
            $hasFacebook = true;
        }
    }
    $needsLink = identity_user_needs_link($userId);
    ?>
<div class="card" id="login-methods">
    <h2>Login methods</h2>
    <?php if ($needsLink && defined('LEGACY_PASSWORD_LOGIN') && LEGACY_PASSWORD_LOGIN): ?>
    <div class="alert alert-info">Your account still uses a password only. Link Google, Facebook, or a passkey below before password login is removed.</div>
    <?php else: ?>
    <p class="auth-hint">Sign in with any linked method. We only store anonymous provider IDs, not your email or profile name.</p>
    <?php endif; ?>

    <ul class="login-methods-list">
        <?php foreach ($identities as $row): ?>
        <?php
        $provider = (string) $row['provider'];
        $label = match ($provider) {
            'google' => 'Google',
            'facebook' => 'Facebook',
            'passkey' => 'Passkey',
            default => ucfirst($provider),
        };
        ?>
        <li class="login-methods-item">
            <span class="login-methods-label"><?= e($label) ?></span>
            <?php if ($provider === 'passkey'): ?>
            <button type="button" class="btn btn-secondary btn-sm" data-passkey-remove="<?= e((string) $row['id']) ?>">Remove</button>
            <?php else: ?>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="unlink_identity">
                <input type="hidden" name="identity_id" value="<?= e((string) $row['id']) ?>">
                <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Remove this login method?">Remove</button>
            </form>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>

    <div class="login-methods-add stack-tight">
        <?php if ($googleOk && !$hasGoogle): ?>
        <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=link', 'Sign in with Google', false); ?>
        <?php endif; ?>
        <?php if ($facebookOk && !$hasFacebook): ?>
        <a class="btn btn-secondary btn-sm" href="<?= e(APP_PATH) ?>/auth/facebook.php?mode=link">Link Facebook</a>
        <?php endif; ?>
        <div class="auth-passkey-block">
            <button type="button" class="btn btn-primary btn-block" id="btn-passkey-register">
                <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
                Add passkey
            </button>
        </div>
    </div>

    <?php if (step_up_recent()): ?>
    <p class="auth-hint step-up-ok">Identity confirmed for sensitive actions (about <?= (int) (STEP_UP_SEC / 60) ?> minutes).</p>
    <?php else: ?>
    <p class="auth-hint">To delete your account or reveal a match&apos;s username, confirm it&apos;s you:</p>
    <div class="step-up-actions stack-tight">
        <?php render_step_up_confirm_actions(
            APP_PATH . '/profile.php#login-methods',
            $googleOk && $hasGoogle,
            $facebookOk && $hasFacebook,
            true
        ); ?>
    </div>
    <?php endif; ?>
</div>
    <?php
}
