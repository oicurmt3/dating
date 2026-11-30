<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/api_helpers.php';
require_once __DIR__ . '/includes/identity.php';
require_once __DIR__ . '/includes/webauthn.php';

header('Content-Type: application/json; charset=utf-8');

$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body = [];
if ($method === 'POST') {
    csrf_verify();
    $raw = file_get_contents('php://input');
    if ($raw !== false && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $body = $decoded;
        }
    }
}

switch ($action) {
    case 'webauthn_login_options':
        if (!rate_limit_check('wa_login_opt', client_ip(), 20, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_login_opt', client_ip(), 60);
        api_json_ok(webauthn_login_options());

    case 'webauthn_login':
        if ($method !== 'POST') {
            api_json_error('POST required', 405);
        }
        if (!rate_limit_check('wa_login', client_ip(), 15, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_login', client_ip(), 60);
        if (!is_array($body['credential'] ?? null)) {
            api_json_error('credential required', 400);
        }
        try {
            $row = webauthn_login_finish($body['credential']);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            api_json_error($msg !== '' ? $msg : 'Could not verify passkey.', 400);
        }
        identity_complete_session_login($row, 'passkey');
        if (identity_user_needs_link($row['id'])) {
            $redirect = APP_PATH . '/profile.php#login-methods';
        } elseif ((int) ($row['is_admin'] ?? 0)) {
            $redirect = APP_PATH . '/admin/index.php';
        } else {
            $member = current_user();
            $redirect = APP_PATH . '/'
                . ($member !== null && user_profile_is_complete($member) ? 'directory.php' : 'profile_setup.php');
        }
        api_json_ok(['redirect' => $redirect]);

    case 'webauthn_signup_options':
        if (!rate_limit_check('wa_signup_opt', client_ip(), 10, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_signup_opt', client_ip(), 60);
        if (invite_only_enabled() && invite_pending_code_id() === null) {
            api_json_error(INVITE_REQUIRED_MESSAGE, 403, 'invite_required');
        }
        api_json_ok(webauthn_signup_register_options());

    case 'webauthn_signup':
        if ($method !== 'POST') {
            api_json_error('POST required', 405);
        }
        if (!rate_limit_check('wa_signup', client_ip(), 8, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_signup', client_ip(), 60);
        if (!is_array($body['credential'] ?? null)) {
            api_json_error('credential required', 400);
        }
        $row = webauthn_signup_register_finish($body['credential']);
        identity_complete_session_login($row, 'passkey');
        api_json_ok(['redirect' => APP_PATH . '/profile_setup.php']);

    case 'webauthn_setup_options':
        if (!setup_pending() || !setup_token_valid()) {
            api_json_error('Setup is not available.', 403);
        }
        if (!rate_limit_check('wa_setup_opt', client_ip(), 10, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_setup_opt', client_ip(), 60);
        api_json_ok(webauthn_setup_register_options());

    case 'webauthn_setup':
        if ($method !== 'POST') {
            api_json_error('POST required', 405);
        }
        if (!setup_pending() || !setup_token_valid()) {
            api_json_error('Setup is not available.', 403);
        }
        if (!is_array($body['credential'] ?? null)) {
            api_json_error('credential required', 400);
        }
        $row = webauthn_setup_register_finish($body['credential']);
        identity_complete_session_login($row, 'passkey');
        unset(
            $_SESSION['setup_step'],
            $_SESSION['setup_username'],
            $_SESSION['setup_age'],
            $_SESSION['setup_token']
        );
        api_json_ok(['redirect' => APP_PATH . '/admin/index.php']);

    case 'webauthn_register_options':
        $user = api_require_login();
        if (!rate_limit_check('wa_reg_opt', 'user_' . $user['id'], 10, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_reg_opt', 'user_' . $user['id'], 60);
        api_json_ok(webauthn_register_options($user));

    case 'webauthn_register':
        if ($method !== 'POST') {
            api_json_error('POST required', 405);
        }
        $user = api_require_login();
        if (!rate_limit_check('wa_reg', 'user_' . $user['id'], 8, 60)) {
            api_json_error('Too many attempts. Try again later.', 429);
        }
        rate_limit_hit('wa_reg', 'user_' . $user['id'], 60);
        if (!is_array($body['credential'] ?? null)) {
            api_json_error('credential required', 400);
        }
        webauthn_register_finish($user, $body['credential']);
        api_json_ok(['credentials' => webauthn_list((int) $user['id'])]);

    case 'webauthn_list':
        $user = api_require_login();
        api_json_ok(['credentials' => webauthn_list((int) $user['id'])]);

    case 'webauthn_delete':
        if ($method !== 'POST') {
            api_json_error('POST required', 405);
        }
        $user = api_require_login();
        $id = (string) ($body['id'] ?? '');
        if ($id === '') {
            api_json_error('id required', 400);
        }
        webauthn_delete((int) $user['id'], $id);
        api_json_ok(['credentials' => webauthn_list((int) $user['id'])]);

    case 'webauthn_step_up_options':
        $user = api_require_login();
        api_json_ok(webauthn_step_up_options($user));

    case 'webauthn_step_up':
        if ($method !== 'POST') {
            api_json_error('POST required', 405);
        }
        if (!is_array($body['credential'] ?? null)) {
            api_json_error('credential required', 400);
        }
        webauthn_step_up_finish($body['credential']);
        api_json_ok(['step_up' => true]);

    case 'step_up_status':
        api_json_ok(['active' => step_up_recent()]);

    default:
        api_json_error('Unknown action', 404);
}
