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
    $error = generic_auth_error();
}

ob_start();
?>
<div class="auth-page">
    <div class="card">
        <h1>Welcome</h1>
        <p class="card-intro">Find your match here and connect with them anonymously using your WhatsApp or Signal Messenger username (no email or phone number swapping). Sign in or create an account with Google, Facebook, or a passkey — you&apos;ll pick a username in the next step.</p>
        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if (!$modernAuth): ?>
        <div class="alert alert-error">Sign-in is not configured on this server yet. The site admin must run <code>migration_user_identities.sql</code> and set OAuth keys in config.local.php.</div>
        <?php else: ?>
        <?php render_auth_entry('login'); ?>
        <?php endif; ?>
    </div>
</div>
<?php
render_layout('Login', ob_get_clean(), null, null, $extraScripts);
