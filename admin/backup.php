<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/db_backup.php';

$admin = require_admin();

$sql = db_export_sql(db(), DB_NAME);
$filename = db_export_filename(DB_NAME);

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
echo $sql;
exit;
