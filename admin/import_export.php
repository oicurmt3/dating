<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/admin_import_export.php';

$admin = require_admin();
$adminId = (int) $admin['id'];

$section = trim((string) ($_REQUEST['section'] ?? ''));
if (!admin_ie_section_valid($section)) {
    flash_set('error', 'Unknown import / export section.');
    redirect('admin/index.php');
}

$returnPath = admin_ie_return_path($section);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (empty($_POST['confirm_import'])) {
        flash_set('error', 'Tick the confirmation box before importing.');
        redirect($returnPath);
    }
    if (!rate_limit_check('admin_import', client_ip(), ADMIN_IMPORT_RATE_LIMIT, ADMIN_IMPORT_RATE_WINDOW)) {
        flash_set('error', 'Too many imports. Try again later.');
        redirect($returnPath);
    }
    rate_limit_hit('admin_import', client_ip(), ADMIN_IMPORT_RATE_WINDOW);
    $result = admin_ie_import_from_upload($section, $_FILES['import_file'] ?? [], $adminId);
    if (!empty($result['ok'])) {
        flash_set('success', $result['message'] ?? 'Import complete.');
    } else {
        flash_set('error', $result['error'] ?? 'Import failed.');
    }
    redirect($returnPath);
}

admin_ie_send_export($section, $adminId);
