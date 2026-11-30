<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

function init_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => APP_PATH . '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function login_user(int $userId, int $sessionVersion, ?string $loginProvider = null): void
{
    init_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['session_version'] = $sessionVersion;
    $_SESSION['login_at'] = time();
    $_SESSION['last_activity'] = time();
    if ($loginProvider !== null && in_array($loginProvider, ['google', 'facebook', 'passkey'], true)) {
        $_SESSION['login_provider'] = $loginProvider;
    }
    unset($_SESSION['last_active_touch']);
    if (function_exists('activity_ack_hydrate_session')) {
        activity_ack_hydrate_session($userId);
    }
}

function login_pending_clear(): void
{
    init_session();
    unset($_SESSION['login_pending']);
}

function session_login_provider(): ?string
{
    init_session();
    $provider = $_SESSION['login_provider'] ?? null;

    return is_string($provider) ? $provider : null;
}

/** @return array{id:int,session_version:int,profile_tier:int,is_admin:int,started_at:int}|null */
function login_pending_get(): ?array
{
    init_session();
    $pending = $_SESSION['login_pending'] ?? null;
    if (!is_array($pending)) {
        return null;
    }
    $started = (int) ($pending['started_at'] ?? 0);
    $ttl = defined('LOGIN_PENDING_SEC') ? (int) LOGIN_PENDING_SEC : 300;
    if ($started < 1 || time() - $started > $ttl) {
        login_pending_clear();
        return null;
    }
    $id = (int) ($pending['id'] ?? 0);
    if ($id < 1) {
        login_pending_clear();
        return null;
    }
    return [
        'id' => $id,
        'session_version' => (int) ($pending['session_version'] ?? 0),
        'profile_tier' => (int) ($pending['profile_tier'] ?? 0),
        'is_admin' => (int) ($pending['is_admin'] ?? 0),
        'started_at' => $started,
    ];
}

function login_pending_set(int $userId, int $sessionVersion, int $profileTier, int $isAdmin): void
{
    init_session();
    $_SESSION['login_pending'] = [
        'id' => $userId,
        'session_version' => $sessionVersion,
        'profile_tier' => $profileTier,
        'is_admin' => $isAdmin,
        'started_at' => time(),
    ];
}

function login_redirect_for_user(int $profileTier, int $isAdmin, ?array $userRow = null): never
{
    if ($isAdmin) {
        redirect('admin/index.php');
    }
    if ($userRow !== null && user_profile_is_complete($userRow)) {
        redirect('directory.php');
    }
    redirect('profile_setup.php');
}

function logout_user(): void
{
    init_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function is_logged_in(): bool
{
    init_session();
    return !empty($_SESSION['user_id']);
}

function impersonation_active(): bool
{
    init_session();

    return !empty($_SESSION['impersonator_id']) && !empty($_SESSION['user_id']);
}

/** Per-user session keys that must not leak between the admin and the impersonated user. */
function impersonation_clear_user_session_state(): void
{
    unset(
        $_SESSION['activity_ack_at'],
        $_SESSION['step_up_at'],
        $_SESSION['step_up_return'],
        $_SESSION['login_provider'],
        $_SESSION['login_pending'],
        $_SESSION['last_active_touch']
    );
}

/** Admin (current session) takes on a member's profile. Caller must have verified admin + target. */
function impersonation_start(int $targetId, int $targetSessionVersion): void
{
    init_session();
    $adminId = (int) ($_SESSION['user_id'] ?? 0);
    if ($adminId < 1 || impersonation_active()) {
        return;
    }
    session_regenerate_id(true);
    $_SESSION['impersonator_id'] = $adminId;
    $_SESSION['impersonator_session_version'] = (int) ($_SESSION['session_version'] ?? 0);
    $_SESSION['user_id'] = $targetId;
    $_SESSION['session_version'] = $targetSessionVersion;
    impersonation_clear_user_session_state();
}

/**
 * Return to the admin account. Returns the impersonated user's id on success,
 * or null if the admin session is no longer valid (caller should log out).
 */
function impersonation_stop(): ?int
{
    init_session();
    if (!impersonation_active()) {
        return null;
    }
    $targetId = (int) $_SESSION['user_id'];
    $adminId = (int) $_SESSION['impersonator_id'];
    $adminVersion = (int) ($_SESSION['impersonator_session_version'] ?? 0);

    $stmt = db()->prepare('SELECT session_version, is_admin FROM users WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$adminId]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['is_admin'] !== 1 || (int) $row['session_version'] !== $adminVersion) {
        return null;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $adminId;
    $_SESSION['session_version'] = $adminVersion;
    unset($_SESSION['impersonator_id'], $_SESSION['impersonator_session_version']);
    impersonation_clear_user_session_state();

    return $targetId;
}

function touch_last_active(int $userId): void
{
    if (impersonation_active()) {
        return;
    }
    $now = time();
    $lastTouch = $_SESSION['last_active_touch'] ?? 0;
    if ($now - $lastTouch < LAST_ACTIVE_THROTTLE_SEC) {
        return;
    }
    $stmt = db()->prepare('UPDATE users SET last_active = NOW() WHERE id = ?');
    $stmt->execute([$userId]);
    $_SESSION['last_active_touch'] = $now;
}

function current_user(): ?array
{
    init_session();
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $wanted = [
        'id', 'username', 'age', 'suburb', 'lat', 'lng', 'interests', 'gender', 'looking_for',
        'children_current', 'children_future', 'smoking', 'alcohol',
        'activity_level', 'lifestyle_pattern', 'personality',
        'education', 'occupation_category', 'religion', 'politics', 'diet', 'pets',
        'communication_style', 'transport', 'profile_tier',
        'pref_age_min', 'pref_age_max', 'pref_distance_km',
        'is_admin', 'session_version', 'login_totp_required', 'created_at', 'last_active', 'deleted_at',
    ];
    $columns = array_values(array_filter($wanted, static fn(string $c): bool => db_column_exists('users', $c)));
    if ($columns === []) {
        $columns = ['id', 'username', 'session_version', 'is_admin', 'deleted_at'];
    }
    $sql = 'SELECT ' . implode(', ', $columns) . ' FROM users WHERE id = ? AND deleted_at IS NULL';
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        logout_user();
        return null;
    }
    if (!$user) {
        logout_user();
        return null;
    }
    foreach (user_profile_column_defaults() as $key => $default) {
        if (!array_key_exists($key, $user)) {
            $user[$key] = $default;
        }
    }
    foreach (['is_admin', 'profile_tier', 'session_version', 'login_totp_required', 'age'] as $intKey) {
        if (array_key_exists($intKey, $user)) {
            $user[$intKey] = (int) $user[$intKey];
        }
    }
    if ((int) ($user['session_version'] ?? 0) !== (int) ($_SESSION['session_version'] ?? 0)) {
        logout_user();
        return null;
    }
    touch_last_active((int) $user['id']);
    return $user;
}

function session_is_valid(): bool
{
    init_session();
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    $now = time();
    if (!empty($_SESSION['last_activity']) && $now - (int) $_SESSION['last_activity'] > SESSION_IDLE_SEC) {
        return false;
    }
    if (!empty($_SESSION['login_at']) && $now - (int) $_SESSION['login_at'] > SESSION_MAX_SEC) {
        return false;
    }
    return true;
}

function enforce_session_limits(): void
{
    init_session();
    if (!session_is_valid()) {
        logout_user();
        flash_set('error', 'Session expired. Please log in again.');
        redirect('index.php');
    }
    $_SESSION['last_activity'] = time();
}

function require_login(): array
{
    enforce_session_limits();
    $user = current_user();
    if (!$user) {
        redirect('index.php');
    }
    return $user;
}

function require_login_identity_or_legacy(array $user): array
{
    if (impersonation_active()) {
        return $user;
    }
    if (!function_exists('identity_table_ready') || !identity_table_ready()) {
        return $user;
    }
    if (user_has_login_identity((int) $user['id'])) {
        return $user;
    }
    if (!identity_user_needs_link((int) $user['id'])) {
        return $user;
    }
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $allowed = ['profile.php', 'logout.php', 'index.php', 'register.php', 'api.php'];
    $inAuth = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/auth/');
    if (!in_array($script, $allowed, true) && !$inAuth) {
        flash_set('error', 'Add Google, Facebook, or a passkey under Login methods to continue.');
        redirect('profile.php#login-methods');
    }
    return $user;
}

function require_totp_enrolled(): array
{
    $user = require_login();
    if (impersonation_active()) {
        return $user;
    }
    if (function_exists('identity_table_ready') && identity_table_ready()) {
        return require_login_identity_or_legacy($user);
    }
    if (!totp_user_has((int) $user['id'])) {
        $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if (!in_array($script, ['totp_enroll.php', 'logout.php'], true)) {
            redirect('totp_enroll.php');
        }
    }
    return $user;
}

function require_profile_complete(): array
{
    $user = require_totp_enrolled();
    if (!user_profile_is_complete($user)) {
        $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if ($script !== 'profile_setup.php' && $script !== 'profile.php' && $script !== 'logout.php' && $script !== 'faq.php') {
            flash_set('error', user_display_name_is_set($user)
                ? 'Please complete your profile first.'
                : 'Choose a display name and finish profile setup.');
            redirect('profile_setup.php');
        }
    }
    return $user;
}

function require_admin(): array
{
    $user = require_totp_enrolled();
    if (impersonation_active()) {
        flash_set('error', 'Switch back to your admin account first.');
        redirect('directory.php');
    }
    if (!(int) $user['is_admin']) {
        http_response_code(403);
        exit('Access denied.');
    }
    return $user;
}

function admin_exists(): bool
{
    return (int) db()->query(
        'SELECT COUNT(*) FROM users WHERE is_admin = 1 AND deleted_at IS NULL'
    )->fetchColumn() > 0;
}

function setup_pending(): bool
{
    return !admin_exists();
}

function setup_token_valid(?string $token = null): bool
{
    if (!defined('SETUP_TOKEN') || SETUP_TOKEN === '') {
        return false;
    }
    if ($token === null) {
        $token = $_GET['token'] ?? $_POST['setup_token'] ?? $_SESSION['setup_token'] ?? '';
    }
    return $token !== '' && hash_equals(SETUP_TOKEN, $token);
}

function deny_setup_access(): void
{
    http_response_code(404);
    exit('Not found.');
}

function require_setup_access(): void
{
    if (!setup_pending()) {
        deny_setup_access();
    }
    if (isset($_GET['token']) && setup_token_valid((string) $_GET['token'])) {
        $_SESSION['setup_token'] = $_GET['token'];
    }
    if (!setup_token_valid()) {
        deny_setup_access();
    }
}

function user_in_match(int $userId, int $matchId): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM matches WHERE id = ? AND (user_a_id = ? OR user_b_id = ?) LIMIT 1'
    );
    $stmt->execute([$matchId, $userId, $userId]);
    return (bool) $stmt->fetch();
}

function maintenance_lock_path(): string
{
    if (function_exists('app_log_dir')) {
        return app_log_dir() . '/maintenance.last';
    }

    return dirname(__DIR__) . '/logs/maintenance.last';
}

function maintenance_should_run(bool $force = false): bool
{
    if ($force) {
        return true;
    }

    $lock = maintenance_lock_path();
    if (!is_file($lock)) {
        return true;
    }

    $last = (int) @file_get_contents($lock);
    return $last <= 0 || (time() - $last) >= MAINTENANCE_THROTTLE_SEC;
}

function maintenance_mark_ran(): void
{
    $lock = maintenance_lock_path();
    $dir = dirname($lock);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($lock, (string) time(), LOCK_EX);
}

function maintenance_tasks(bool $force = false): void
{
    if (!maintenance_should_run($force)) {
        return;
    }

    try {
        if (function_exists('purge_expired_swaps')) {
            purge_expired_swaps();
        }
        rate_limit_cleanup();
        maintenance_mark_ran();
    } catch (Throwable $e) {
        if (function_exists('app_log_error')) {
            app_log_error('Maintenance skipped: ' . $e->getMessage(), [
                'type' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }
}
