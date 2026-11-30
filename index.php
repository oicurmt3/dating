<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/oauth_callback_debug.php';

oauth_callback_debug_index_landing();

if (current_user()) {
    $u = current_user();
    redirect(user_profile_is_complete($u) ? 'directory.php' : 'profile_setup.php');
}

$error = '';
$modernAuth = identity_table_ready();
$extraScripts = $modernAuth ? auth_entry_script_tags() : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'invite_code') {
        invite_handle_entry_post();
    }
    $error = generic_auth_error();
}

$inviteOn = invite_only_enabled();
$inviteAccepted = $inviteOn && invite_pending_code_id() !== null;
$invitePrefill = $inviteOn && !$inviteAccepted
    ? invite_format_code(invite_normalise_code((string) ($_GET['invite'] ?? '')))
    : '';

ob_start();
?>
<div class="auth-page">
    <div class="card">
        <h1>Welcome</h1>
        <p class="card-intro">Find your match here and connect anonymously using your WhatsApp or Signal Messenger.</p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if (!$modernAuth): ?>
        <div class="alert alert-error">Sign-in is not configured on this server yet. The site admin must run <code>migration_user_identities.sql</code> and set OAuth keys in config.local.php.</div>
        <?php else: ?>
        <h2 class="auth-section-title">Sign in</h2>
        <p class="muted">Already a member? Sign in here. No invitation code needed.</p>
        <?php render_auth_signin_section(); ?>

        <h2 class="auth-section-title">Create account</h2>
        <?php if ($inviteOn && !$inviteAccepted): ?>
        <form method="post" class="auth-invite-form stack-tight">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="invite_code">
            <div class="form-group">
                <label for="invite-code">Invitation code</label>
                <input type="text" id="invite-code" name="invite_code" required maxlength="16"
                    value="<?= e($invitePrefill) ?>" autocomplete="off" autocapitalize="characters"
                    spellcheck="false" class="invite-code-input">
                <p class="muted">Sign-up is by invitation only. Ask a member for their code. Members who already have an account can sign in above without one.</p>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Use code</button>
        </form>
        <?php elseif ($inviteAccepted): ?>
        <div class="alert alert-success">Invitation code accepted. Sign up below, or sign in above if you already have an account.</div>
        <?php endif; ?>
        <?php render_auth_signup_section(); ?>
        <?php endif; ?>
    </div>
</div>
<?php
render_layout('Login', ob_get_clean(), null, null, $extraScripts);
