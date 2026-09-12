<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$sql = file_get_contents(__DIR__ . '/../migration_user_messenger_handles.sql');
if ($sql === false) {
    fwrite(STDERR, "Migration file not found.\n");
    exit(1);
}

try {
    db()->exec($sql);
    echo user_messenger_table_exists() ? "OK — user_messenger_handles ready.\n" : "Ran SQL but table still missing.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    exit(1);
}
