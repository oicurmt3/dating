<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_admin();

$type = $_GET['type'] ?? 'all';
if (!in_array($type, ['all', 'blocks', 'reports', 'open'], true)) {
    $type = 'all';
}
redirect('admin/safety.php' . ($type === 'all' ? '' : '?type=' . urlencode($type)));
