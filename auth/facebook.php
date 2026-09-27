<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/facebook_oauth.php';
require_once dirname(__DIR__) . '/includes/step_up.php';

$mode = (string) ($_GET['mode'] ?? 'login');
if (!in_array($mode, ['login', 'link', 'step_up', 'setup'], true)) {
    $mode = 'login';
}
if ($mode === 'setup') {
    require_setup_access();
} elseif ($mode === 'link' || $mode === 'step_up') {
    require_login();
}
if ($mode === 'step_up') {
    step_up_set_return((string) ($_GET['return'] ?? ''));
}
header('Location: ' . facebook_auth_url($mode));
exit;
