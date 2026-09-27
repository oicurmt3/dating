<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

require_admin();

$status = $_GET['status'] ?? '';
$type = match ($status) {
    'open' => 'open',
    'dismissed', 'all' => 'reports',
    default => 'all',
};
redirect('admin/safety.php' . ($type === 'all' ? '' : '?type=' . $type));
