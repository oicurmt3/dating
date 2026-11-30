<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/oauth_callback_debug.php';
require_once dirname(__DIR__) . '/includes/facebook_oauth.php';
require_once dirname(__DIR__) . '/includes/identity.php';
require_once dirname(__DIR__) . '/includes/step_up.php';

oauth_callback_debug_response('facebook');

$state = (string) ($_GET['state'] ?? '');
$code = (string) ($_GET['code'] ?? '');
if ($code === '') {
    $fbError = trim((string) ($_GET['error'] ?? ''));
    if ($fbError !== '') {
        $desc = trim((string) ($_GET['error_description'] ?? ''));
        $msg = 'Facebook sign-in failed: ' . $fbError;
        if ($desc !== '') {
            $msg .= ' — ' . $desc;
        }
        flash_set('error', $msg);
    } else {
        flash_set('error', 'Facebook sign-in was cancelled or the callback had no authorization code.');
    }
    redirect('index.php');
}

$bag = oauth_state_consume($state);
$purpose = (string) ($bag['purpose'] ?? 'login');

try {
    $tokens = facebook_exchange_code($code);
    $fbId = $tokens['id'];
} catch (Throwable $e) {
    flash_set('error', 'Facebook sign-in failed. Please try again.');
    redirect('index.php');
}

try {
    if ($purpose === 'setup') {
        setup_admin_finish_oauth('facebook', $fbId);
    }
    if ($purpose === 'link') {
        $user = require_login();
        if (!federated_signin_enabled() && !(int) $user['is_admin']) {
            throw new RuntimeException(FEDERATED_SIGNIN_OFF_MESSAGE);
        }
        identity_link_oauth((int) $user['id'], 'facebook', $fbId);
        flash_set('success', 'Facebook account linked.');
        redirect('profile.php#login-methods');
    }
    if ($purpose === 'step_up') {
        require_login();
        $row = identity_find_oauth('facebook', $fbId);
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        if ($row === null || (int) $row['user_id'] !== $uid) {
            flash_set('error', 'That Facebook account is not linked to this user.');
            redirect(step_up_return_url());
        }
        step_up_grant();
        flash_set('success', 'Confirmed.');
        redirect(step_up_return_url());
    }
    $loginRow = identity_login_or_register_oauth('facebook', $fbId);
    identity_redirect_after_login($loginRow, 'facebook');
} catch (RuntimeException $e) {
    flash_set('error', $e->getMessage());
    redirect($purpose === 'link' ? 'profile.php#login-methods' : 'index.php');
}
