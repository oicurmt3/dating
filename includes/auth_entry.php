<?php
declare(strict_types=1);

/** Pre-approved asset: Neutral / pill / Android+Web (Sign in with Google). */
function google_signin_asset_url(): string
{
    $v = defined('ASSET_VERSION') ? ASSET_VERSION : '1';

    return APP_PATH . '/assets/signin/google/btn-neutral-pill.svg?v=' . $v;
}

function render_google_signin_link(string $href, string $label, bool $block = true): void
{
    unset($block);
    ?>
    <a class="google-signin-asset-link" href="<?= e($href) ?>" aria-label="<?= e($label) ?>">
        <img
            src="<?= e(google_signin_asset_url()) ?>"
            alt="Sign in with Google"
            width="180"
            height="40"
            decoding="async"
        >
    </a>
    <?php
}

/** Official f logo (Secondary) from signin-assets/facebook — on #1877F2 pill. */
function facebook_signin_logo_url(): string
{
    $v = defined('ASSET_VERSION') ? ASSET_VERSION : '1';

    return APP_PATH . '/assets/signin/facebook/logo-secondary.png?v=' . $v;
}

/** Linked Google on Profile → Login methods (display only, not a link). */
function render_google_login_method_linked(): void
{
    ?>
    <span class="google-signin-asset-link login-method-linked" role="img" aria-label="Linked with Google">
        <img
            src="<?= e(google_signin_asset_url()) ?>"
            alt=""
            width="180"
            height="40"
            decoding="async"
        >
    </span>
    <?php
}

/** Linked Facebook on Profile → Login methods (display only). */
function render_facebook_login_method_linked(): void
{
    render_facebook_signin_link_static('Linked with Facebook');
}

/** @param non-empty-string $label */
function render_facebook_signin_link_static(string $label): void
{
    ?>
    <span class="facebook-signin-asset-link login-method-linked" role="img" aria-label="<?= e($label) ?>">
        <span class="facebook-signin-btn">
            <img
                class="facebook-signin-f"
                src="<?= e(facebook_signin_logo_url()) ?>"
                alt=""
                width="20"
                height="20"
                decoding="async"
            >
            <span class="facebook-signin-label"><?= e($label) ?></span>
        </span>
    </span>
    <?php
}

function render_passkey_login_method_linked(): void
{
    ?>
    <span class="btn btn-secondary login-method-passkey-linked login-method-linked">
        <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
        Passkey
    </span>
    <?php
}

function login_method_unlink_confirm_message(): string
{
    return 'Remove this login method? You will not be able to sign in with it again unless you link it later. '
        . 'There is no password or email recovery — keep at least one other sign-in method on your account.';
}

function login_provider_phrase(?string $provider): string
{
    return match ($provider) {
        'google' => 'Google',
        'facebook' => 'Facebook',
        'passkey' => 'a passkey',
        default => 'a linked sign-in method',
    };
}

/** Meta brand: #1877F2 pill, approved f logo before label, copy inside the control. */
function render_facebook_signin_link(string $href, string $label): void
{
    ?>
    <a class="facebook-signin-asset-link" href="<?= e($href) ?>" aria-label="<?= e($label) ?>">
        <span class="facebook-signin-btn">
            <img
                class="facebook-signin-f"
                src="<?= e(facebook_signin_logo_url()) ?>"
                alt=""
                width="20"
                height="20"
                decoding="async"
            >
            <span class="facebook-signin-label"><?= e($label) ?></span>
        </span>
    </a>
    <?php
}

/** @param 'login'|'join'|'setup' $mode */
function render_auth_entry(string $mode = 'login'): void
{
    $isSetup = $mode === 'setup';
    $oauthMode = $isSetup ? 'setup' : 'login';
    $googleOk = auth_oauth_configured('google');
    $facebookOk = auth_oauth_configured('facebook');
    $hasFederated = $googleOk || $facebookOk;
    $signupOn = $isSetup || federated_signup_enabled();
    $signinOn = $isSetup || federated_signin_enabled();
    // Both switches on: buttons inline, as before. Either off: hint + dialog (setup always inline).
    $inlineFederated = $hasFederated && $signupOn && $signinOn;
    $dialogFederated = $hasFederated && !$inlineFederated && !$isSetup;
    $fbLabel = $isSetup ? 'Finish with Facebook' : 'Continue with Facebook';
    ?>
    <?php if ($inlineFederated): ?>
    <div class="auth-federated stack-tight">
        <?php if ($googleOk): ?>
        <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=' . $oauthMode, 'Sign in with Google', true); ?>
        <?php endif; ?>
        <?php if ($facebookOk): ?>
        <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=' . $oauthMode, $fbLabel); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($dialogFederated): ?>
    <div class="auth-federated-hint stack-tight">
        <?php if ($signinOn): ?>
        <p class="auth-hint">Existing users with Google or Facebook sign in</p>
        <button type="button" class="btn btn-secondary btn-sm" data-auth-dialog-open="auth-existing-dialog">Show Google or Facebook sign-in</button>
        <?php else: ?>
        <p class="auth-hint">Google and Facebook sign-in is switched off. Please sign in with your passkey.</p>
        <button type="button" class="btn btn-secondary btn-sm" data-auth-dialog-open="auth-admin-dialog">Admin sign-in</button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="auth-passkey-block" hidden>
        <?php if ($inlineFederated): ?>
        <p class="auth-or">or</p>
        <?php endif; ?>
        <?php if ($isSetup): ?>
        <button type="button" class="btn btn-primary btn-block" id="btn-passkey-setup-admin">
            <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
            Create admin with passkey
        </button>
        <?php else: ?>
        <div class="auth-passkey-actions stack-tight">
            <button type="button" class="btn btn-primary btn-block" id="btn-passkey-login">
                <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
                Sign in with passkey
            </button>
            <hr class="auth-passkey-divider" aria-hidden="true">
            <button type="button" class="btn btn-secondary btn-sm" id="btn-passkey-signup">
                <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
                Create account with passkey
            </button>
        </div>
        <p class="auth-hint">Use Face ID, fingerprint, or your device screen lock. We do not store your name or email<?= $inlineFederated ? ' from Google or Facebook' : '' ?>.</p>
        <?php endif; ?>
    </div>

    <?php if ($dialogFederated && $signinOn): ?>
    <dialog id="auth-existing-dialog" class="auth-dialog" aria-labelledby="auth-existing-title">
        <h2 id="auth-existing-title">Existing members</h2>
        <p class="muted">Sign in with the Google or Facebook login you already use.</p>
        <div class="auth-federated stack-tight">
            <?php if ($googleOk): ?>
            <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=login', 'Sign in with Google', true); ?>
            <?php endif; ?>
            <?php if ($facebookOk): ?>
            <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=login', 'Continue with Facebook'); ?>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-secondary btn-block" data-auth-dialog-close>Cancel</button>
    </dialog>
    <?php endif; ?>

    <?php if ($dialogFederated && !$signinOn): ?>
    <dialog id="auth-admin-dialog" class="auth-dialog" aria-labelledby="auth-admin-title">
        <h2 id="auth-admin-title">Admin sign-in</h2>
        <p class="muted">Google and Facebook sign-in is off for members. Admins can still use them.</p>
        <div class="auth-federated stack-tight">
            <?php if ($googleOk): ?>
            <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=login', 'Sign in with Google', true); ?>
            <?php endif; ?>
            <?php if ($facebookOk): ?>
            <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=login', 'Continue with Facebook'); ?>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-secondary btn-block" data-auth-dialog-close>Cancel</button>
    </dialog>
    <?php endif; ?>

    <?php if (!$hasFederated): ?>
    <p class="auth-hint">Passkey sign-in appears here when your browser supports it. Configure Google or Facebook login in config.local.php if buttons are missing.</p>
    <?php endif; ?>
    <?php
}

/** Welcome page, "Sign in" section: existing members. No invitation code needed. */
function render_auth_signin_section(): void
{
    $googleOk = auth_oauth_configured('google');
    $facebookOk = auth_oauth_configured('facebook');
    $hasFederated = $googleOk || $facebookOk;
    $signinOn = federated_signin_enabled();
    $inline = $hasFederated && federated_signup_enabled() && $signinOn;
    $dialog = $hasFederated && !$inline;
    ?>
    <?php if ($inline): ?>
    <div class="auth-federated stack-tight">
        <?php if ($googleOk): ?>
        <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=login', 'Sign in with Google', true); ?>
        <?php endif; ?>
        <?php if ($facebookOk): ?>
        <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=login', 'Continue with Facebook'); ?>
        <?php endif; ?>
    </div>
    <?php elseif ($dialog && !$signinOn): ?>
    <div class="auth-federated-hint stack-tight">
        <p class="auth-hint">Google and Facebook sign-in is switched off. Please sign in with your passkey.</p>
        <button type="button" class="btn btn-secondary btn-sm" data-auth-dialog-open="auth-admin-dialog">Admin sign-in</button>
    </div>
    <?php endif; ?>

    <div class="auth-passkey-block" hidden>
        <?php if ($inline): ?>
        <p class="auth-or">or</p>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-block" id="btn-passkey-login">
            <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
            Sign in with passkey
        </button>
    </div>

    <?php if ($dialog && $signinOn): ?>
    <p class="auth-hint auth-hint--center">
        <button type="button" class="auth-hint-link" data-auth-dialog-open="auth-existing-dialog">Existing users with Google or Facebook sign in</button>
    </p>
    <?php endif; ?>

    <?php if ($dialog && $signinOn): ?>
    <dialog id="auth-existing-dialog" class="auth-dialog" aria-labelledby="auth-existing-title">
        <h2 id="auth-existing-title">Existing members</h2>
        <p class="muted">Sign in with the Google or Facebook login you already use.</p>
        <div class="auth-federated stack-tight">
            <?php if ($googleOk): ?>
            <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=login', 'Sign in with Google', true); ?>
            <?php endif; ?>
            <?php if ($facebookOk): ?>
            <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=login', 'Continue with Facebook'); ?>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-secondary btn-block" data-auth-dialog-close>Cancel</button>
    </dialog>
    <?php endif; ?>

    <?php if ($dialog && !$signinOn): ?>
    <dialog id="auth-admin-dialog" class="auth-dialog" aria-labelledby="auth-admin-title">
        <h2 id="auth-admin-title">Admin sign-in</h2>
        <p class="muted">Google and Facebook sign-in is off for members. Admins can still use them.</p>
        <div class="auth-federated stack-tight">
            <?php if ($googleOk): ?>
            <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=login', 'Sign in with Google', true); ?>
            <?php endif; ?>
            <?php if ($facebookOk): ?>
            <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=login', 'Continue with Facebook'); ?>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-secondary btn-block" data-auth-dialog-close>Cancel</button>
    </dialog>
    <?php endif; ?>

    <?php if (!$hasFederated): ?>
    <p class="auth-hint">Passkey sign-in appears here when your browser supports it. Configure Google or Facebook login in config.local.php if buttons are missing.</p>
    <?php endif; ?>
    <?php
}

/** Welcome page, "Create account" section: new members. Invitation code box (if any) goes above this. */
function render_auth_signup_section(): void
{
    $googleOk = auth_oauth_configured('google');
    $facebookOk = auth_oauth_configured('facebook');
    $hasFederated = $googleOk || $facebookOk;
    $inline = $hasFederated && federated_signup_enabled() && federated_signin_enabled();
    ?>
    <?php if ($inline): ?>
    <div class="auth-federated stack-tight">
        <?php if ($googleOk): ?>
        <?php render_google_signin_link(APP_PATH . '/auth/google.php?mode=login', 'Sign in with Google', true); ?>
        <?php endif; ?>
        <?php if ($facebookOk): ?>
        <?php render_facebook_signin_link(APP_PATH . '/auth/facebook.php?mode=login', 'Continue with Facebook'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="auth-passkey-block" hidden>
        <?php if ($inline): ?>
        <p class="auth-or">or</p>
        <?php endif; ?>
        <button type="button" class="btn btn-secondary btn-sm" id="btn-passkey-signup">
            <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
            Create account with passkey
        </button>
        <p class="auth-hint">Use Face ID, fingerprint, or your device screen lock. We do not store your name or email<?= $inline ? ' from Google or Facebook' : '' ?>.</p>
    </div>
    <?php
}

/** Branded step-up controls (profile, matches) — same layout as welcome sign-in. */
function render_step_up_confirm_actions(
    string $returnPath,
    bool $showGoogle,
    bool $showFacebook,
    bool $showPasskey = true
): void {
    $returnEnc = rawurlencode($returnPath);
    $hasFederated = $showGoogle || $showFacebook;
    if (!$hasFederated && !$showPasskey) {
        return;
    }
    ?>
    <?php if ($hasFederated): ?>
    <div class="auth-federated stack-tight">
        <?php if ($showGoogle): ?>
        <?php render_google_signin_link(
            APP_PATH . '/auth/google.php?mode=step_up&return=' . $returnEnc,
            'Confirm with Google',
            true
        ); ?>
        <?php endif; ?>
        <?php if ($showFacebook): ?>
        <?php render_facebook_signin_link(
            APP_PATH . '/auth/facebook.php?mode=step_up&return=' . $returnEnc,
            'Confirm with Facebook'
        ); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($showPasskey): ?>
    <div class="auth-passkey-block">
        <?php if ($hasFederated): ?>
        <p class="auth-or">or</p>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-block" data-step-up-passkey>
            <span class="material-symbols-outlined" aria-hidden="true">passkey</span>
            Confirm with passkey
        </button>
    </div>
    <?php endif; ?>
    <?php
}

function auth_entry_script_tags(): array
{
    return ['assets/webauthn.js', 'assets/auth.js'];
}
