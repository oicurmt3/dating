<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/perth_suburbs.php';
require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/profile_storage.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

init_session();
