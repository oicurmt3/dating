<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(impersonation_active() ? 'directory.php' : 'admin/users.php');
}
csrf_verify();

$action = (string) ($_POST['action'] ?? '');

if ($action === 'stop') {
    $targetId = impersonation_stop();
    if ($targetId === null) {
        logout_user();
        init_session();
        flash_set('error', 'Admin session ended. Please log in again.');
        redirect('index.php');
    }
    $adminId = (int) $_SESSION['user_id'];
    audit_log($adminId, 'impersonate_stop', 'user', $targetId);
    flash_set('success', 'Switched back to your admin account.');
    redirect('admin/user.php?id=' . $targetId);
}

if ($action === 'start') {
    $admin = require_admin();
    $adminId = (int) $admin['id'];
    $targetId = (int) ($_POST['id'] ?? 0);

    if (!rate_limit_check('impersonate', (string) $adminId, 60, 3600)) {
        flash_set('error', 'Too many switches. Try again later.');
        redirect('admin/users.php');
    }

    $stmt = db()->prepare('SELECT id, is_admin, session_version FROM users WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();

    if (!$target || $targetId === $adminId || (int) $target['is_admin'] === 1) {
        flash_set('error', 'You can only act as an active, non-admin member.');
        redirect($targetId > 0 ? 'admin/user.php?id=' . $targetId : 'admin/users.php');
    }

    audit_log($adminId, 'impersonate_start', 'user', $targetId);
    impersonation_start($targetId, (int) $target['session_version']);
    flash_set('success', 'You are now acting as this member.');
    redirect('directory.php');
}

http_response_code(400);
exit('Bad request.');
