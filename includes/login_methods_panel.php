<?php
declare(strict_types=1);

function render_login_methods_panel(int $userId): void
{
    if (!identity_table_ready()) {
        return;
    }
    $identities = identity_list_for_user($userId);
    $identityCount = identity_count_for_user($userId);
    $canUnlink = $identityCount >= 2;
    $unlinkConfirm = login_method_unlink_confirm_message();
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
        <?php $provider = (string) $row['provider']; ?>
        <li class="login-methods-item">
            <div class="login-methods-item-row">
                <div class="login-methods-linked">
                    <?php if ($provider === 'google'): ?>
                    <?php render_google_login_method_linked(); ?>
                    <?php elseif ($provider === 'facebook'): ?>
                    <?php render_facebook_login_method_linked(); ?>
                    <?php elseif ($provider === 'passkey'): ?>
                    <?php render_passkey_login_method_linked(); ?>
                    <?php else: ?>
                    <span class="login-methods-label"><?= e(ucfirst($provider)) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($canUnlink): ?>
                <?php if ($provider === 'passkey'): ?>
                <button type="button" class="btn btn-secondary btn-sm" data-passkey-remove="<?= e((string) $row['id']) ?>"
                    data-confirm="<?= e($unlinkConfirm) ?>">Remove</button>
                <?php else: ?>
                <form method="post" class="inline-form login-methods-remove-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unlink_identity">
                    <input type="hidden" name="identity_id" value="<?= e((string) $row['id']) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm" data-confirm="<?= e($unlinkConfirm) ?>">Remove</button>
                </form>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php if (!$canUnlink && $identityCount === 1): ?>
    <p class="auth-hint login-methods-keep-one">Link another sign-in method before you can remove the one above. There is no password or email recovery.</p>
    <?php endif; ?>

    <div class="login-methods-add stack-tight">
        <?php if (($googleOk && !$hasGoogle) || ($facebookOk && !$hasFacebook)): ?>
        <div class="auth-federated stack-tight">
            <?php if ($googleOk && !$hasGoogle): ?>
            <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=link', 'Sign in with Google', false); ?>
            <?php endif; ?>
            <?php if ($facebookOk && !$hasFacebook): ?>
            <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=link', 'Continue with Facebook'); ?>
            <?php endif; ?>
        </div>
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
    <p class="auth-hint">To delete your account or reveal a match&apos;s WhatsApp/Signal messenger username, confirm it&apos;s you:</p>
    <div class="step-up-actions stack-tight">
        <?php render_step_up_confirm_actions(
            'profile.php#login-methods',
            $googleOk && $hasGoogle,
            $facebookOk && $hasFacebook,
            true
        ); ?>
    </div>
    <?php endif; ?>
</div>
    <?php
}
