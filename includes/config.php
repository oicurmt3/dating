<?php
declare(strict_types=1);

define('APP_PATH', '/date');
define('ASSET_VERSION', '207');
define('ADMIN_PAGE_SIZE', 25);
define('SESSION_NAME', 'SGDATESESSID');
define('BCRYPT_COST', 12);
define('SESSION_IDLE_SEC', 1800);
define('SESSION_MAX_SEC', 1800);
define('LAST_ACTIVE_THROTTLE_SEC', 300);
define('TOTP_WINDOW_STEPS', 1);
define('TOTP_RATE_LIMIT', 10);
define('TOTP_RATE_WINDOW', 900);
define('TOTP_REVEAL_SESSION_SEC', 900);
define('SWAP_VISIBLE_HOURS', 24);
define('SWAP_STALE_HOURS', 48);
define('SWAP_SUBMIT_LIMIT', 5);
define('SWAP_SUBMIT_WINDOW', 3600);
define('LOGIN_RATE_LIMIT', 5);
define('LOGIN_RATE_WINDOW', 900);
define('LOGIN_PENDING_SEC', 300);
define('LEGACY_PASSWORD_LOGIN', false);
define('OAUTH_STATE_TTL', 600);
define('STEP_UP_SEC', 900);
define('WEBAUTHN_LOGIN_RATE_LIMIT', 15);
define('WEBAUTHN_LOGIN_RATE_WINDOW', 60);
define('REGISTER_RATE_LIMIT', 3);
define('REGISTER_RATE_WINDOW', 3600);
define('REQUEST_RATE_LIMIT', 10);
define('REQUEST_RATE_WINDOW', 86400);
define('PREF_DISTANCE_MIN_KM', 5);
define('PREF_DISTANCE_MAX_KM', 5000);
define('DISPLAY_NAME_MIN_LEN', 3);
define('DISPLAY_NAME_MAX_LEN', 16);
define('DIRECTORY_PAGE_SIZE', 20);
define('POLL_INTERVAL_MS', 5000);
define('POLL_BACKOFF_MS', 10000);
define('POLL_BACKOFF_AFTER_MS', 60000);
define('INACTIVE_HIDE_DAYS', 30);
define('TEST_TOTP_SECRET', 'JBSWY3DPEHPK3PXP');
define('ADMIN_IMPORT_RATE_LIMIT', 10);
define('ADMIN_IMPORT_RATE_WINDOW', 3600);
define('ADMIN_IMPORT_MAX_BYTES', 8388608);
define('ADMIN_FIELD_AI_RATE_LIMIT', 20);
define('ADMIN_FIELD_AI_RATE_WINDOW', 3600);
define('DECLINE_COOLDOWN_DAYS', 7);
define('MAINTENANCE_THROTTLE_SEC', 600);

if (php_sapi_name() !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '0');
}
error_reporting(E_ALL);

require_once __DIR__ . '/error_handler.php';
app_register_error_handlers();

$configLocal = __DIR__ . '/config.local.php';
if (!file_exists($configLocal)) {
    if (php_sapi_name() === 'cli') {
        define('DB_HOST', 'localhost');
        define('DB_NAME', 'dating_app');
        define('DB_USER', 'root');
        define('DB_PASS', '');
        define('HANDOFF_ENCRYPTION_KEY', base64_encode(random_bytes(32)));
        define('RECOVERY_HMAC_SECRET', bin2hex(random_bytes(32)));
    } else {
        http_response_code(500);
        exit('Configuration missing. Copy includes/config.local.php.example to includes/config.local.php');
    }
} else {
    require $configLocal;
}

if (!defined('SITE_BASE_URL')) {
    define('SITE_BASE_URL', 'https://sandgroper.net/date');
}
