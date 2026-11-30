<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/rate_limit.php';
require_once __DIR__ . '/../includes/totp.php';
require_once __DIR__ . '/../includes/totp_ui.php';
require_once __DIR__ . '/../includes/messenger_swap.php';
require_once __DIR__ . '/../includes/dating_sites.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_users.php';
require_once __DIR__ . '/../includes/report_reasons.php';
require_once __DIR__ . '/../includes/user_activity.php';
require_once __DIR__ . '/../includes/layout.php';

init_session();
maintenance_tasks();
