<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (setup_pending()) {
    http_response_code(503);
    exit('Registration is not available until site setup is complete.');
}

redirect('index.php');
