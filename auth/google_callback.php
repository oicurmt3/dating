<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/oauth_callback_debug.php';
require_once dirname(__DIR__) . '/includes/google_oauth.php';
require_once dirname(__DIR__) . '/includes/identity.php';
require_once dirname(__DIR__) . '/includes/step_up.php';

oauth_callback_debug_response('google');

$state = (string) ($_GET['state'] ?? '');
$code = (string) ($_GET['code'] ?? '');
if ($code === '') {
    flash_set('error', 'Google sign-in was cancelled.');
    redirect('index.php');
}

$bag = oauth_state_consume($state);
$purpose = (string) ($bag['purpose'] ?? 'login');

try {
    $tokens = google_exchange_code($code);
    $sub = $tokens['sub'];
} catch (Throwable $e) {
    flash_set('error', 'Google sign-in failed. Please try again.');
    redirect('index.php');
}

try {
    if ($purpose === 'setup') {
        setup_admin_finish_oauth('google', $sub);
    }
    if ($purpose === 'link') {
        $user = require_login();
        if (!federated_signin_enabled() && !(int) $user['is_admin']) {
            throw new RuntimeException(FEDERATED_SIGNIN_OFF_MESSAGE);
        }
        identity_link_oauth((int) $user['id'], 'google', $sub);
        flash_set('success', 'Google account linked.');
        redirect('profile.php#login-methods');
    }
    if ($purpose === 'step_up') {
        require_login();
        $row = identity_find_oauth('google', $sub);
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        if ($row === null || (int) $row['user_id'] !== $uid) {
            flash_set('error', 'That Google account is not linked to this user.');
            redirect(step_up_return_url());
        }
        step_up_grant();
        flash_set('success', 'Confirmed.');
        redirect(step_up_return_url());
    }
    $loginRow = identity_login_or_register_oauth('google', $sub);
    identity_redirect_after_login($loginRow, 'google');
} catch (RuntimeException $e) {
    flash_set('error', $e->getMessage());
    redirect($purpose === 'link' ? 'profile.php#login-methods' : 'index.php');
}
