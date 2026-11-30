<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never
{
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        header('Location: ' . $path);
        exit;
    }
    $app = defined('APP_PATH') ? (string) APP_PATH : '';
    if ($app !== '' && (str_starts_with($path, $app . '/') || $path === $app)) {
        header('Location: ' . $path);
        exit;
    }
    header('Location: ' . ($app !== '' ? $app . '/' : '/') . ltrim($path, '/'));
    exit;
}

function json_response(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function db_table_columns(string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) {
        try {
            $cache[$table] = db()->query(
                'SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '`'
            )->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            $cache[$table] = [];
        }
    }
    return $cache[$table];
}

function db_column_exists(string $table, string $column): bool
{
    return in_array($column, db_table_columns($table), true);
}

/** Whether a member account may appear in Directory / matching (admin accounts never). */
function user_is_matchable_member(array $user): bool
{
    $id = (int) ($user['id'] ?? 0);
    if ($id <= 0) {
        return false;
    }
    if (array_key_exists('is_admin', $user)) {
        return (int) $user['is_admin'] !== 1;
    }
    return user_id_is_matchable($id);
}

function user_id_is_matchable(int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    if (!db_column_exists('users', 'is_admin')) {
        return true;
    }
    static $cache = [];
    if (array_key_exists($userId, $cache)) {
        return $cache[$userId];
    }
    $stmt = db()->prepare('SELECT is_admin FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    $ok = $row && (int) ($row['is_admin'] ?? 0) !== 1;
    $cache[$userId] = $ok;
    return $ok;
}

/** SQL AND clause excluding admin users, e.g. AND u.is_admin = 0 (pass '' for unaliased users table). */
function sql_exclude_admin_users(string $tableAlias = 'u'): string
{
    if (!db_column_exists('users', 'is_admin')) {
        return '';
    }
    if ($tableAlias === '') {
        return ' AND is_admin = 0';
    }
    $alias = preg_replace('/[^a-z_]/', '', strtolower($tableAlias)) ?: 'u';
    return " AND {$alias}.is_admin = 0";
}

function user_profile_column_defaults(): array
{
    return [
        'lat' => null,
        'lng' => null,
        'children_current' => 'prefer_not_say',
        'children_future' => 'prefer_not_say',
        'smoking' => 'prefer_not_say',
        'alcohol' => 'prefer_not_say',
        'activity_level' => 'prefer_not_say',
        'lifestyle_pattern' => 'prefer_not_say',
        'personality' => 'prefer_not_say',
        'education' => 'prefer_not_say',
        'occupation_category' => 'prefer_not_say',
        'religion' => 'prefer_not_say',
        'politics' => 'prefer_not_say',
        'diet' => 'prefer_not_say',
        'pets' => 'prefer_not_say',
        'communication_style' => 'prefer_not_say',
        'transport' => 'prefer_not_say',
        'profile_tier' => 0,
        'pref_age_min' => 18,
        'pref_age_max' => 99,
        'pref_distance_km' => 50,
    ];
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function generic_auth_error(): string
{
    return 'Invalid credentials or authenticator code.';
}

function hash_password(string $password): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($password, PASSWORD_ARGON2ID);
    }
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
}

function verify_password(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

function bump_session_version(int $userId): void
{
    $stmt = db()->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?');
    $stmt->execute([$userId]);
}

/**
 * Raw 32-byte encryption keys, current key first, then older keys kept for rotation.
 * Current key: env SANDGROPER_HANDOFF_KEY, then HANDOFF_KEY_FILE (outside the web root),
 * then HANDOFF_ENCRYPTION_KEY from config.local.php.
 * Older keys: HANDOFF_KEY_PREVIOUS_FILE (one per line) and HANDOFF_ENCRYPTION_KEY_PREVIOUS (array).
 *
 * @return list<string>
 */
function handoff_key_ring(): array
{
    static $ring = null;
    if ($ring !== null) {
        return $ring;
    }

    $encodedKeys = [];
    $envKey = getenv('SANDGROPER_HANDOFF_KEY');
    if (is_string($envKey) && $envKey !== '') {
        $encodedKeys[] = $envKey;
    }
    if (defined('HANDOFF_KEY_FILE') && is_string(HANDOFF_KEY_FILE) && HANDOFF_KEY_FILE !== '' && is_readable(HANDOFF_KEY_FILE)) {
        $encodedKeys[] = (string) file_get_contents(HANDOFF_KEY_FILE);
    }
    if (defined('HANDOFF_ENCRYPTION_KEY')) {
        $encodedKeys[] = (string) HANDOFF_ENCRYPTION_KEY;
    }
    if (defined('HANDOFF_KEY_PREVIOUS_FILE') && is_string(HANDOFF_KEY_PREVIOUS_FILE) && HANDOFF_KEY_PREVIOUS_FILE !== '' && is_readable(HANDOFF_KEY_PREVIOUS_FILE)) {
        foreach (preg_split('/\R/', (string) file_get_contents(HANDOFF_KEY_PREVIOUS_FILE)) ?: [] as $line) {
            $encodedKeys[] = $line;
        }
    }
    if (defined('HANDOFF_ENCRYPTION_KEY_PREVIOUS') && is_array(HANDOFF_ENCRYPTION_KEY_PREVIOUS)) {
        foreach (HANDOFF_ENCRYPTION_KEY_PREVIOUS as $line) {
            $encodedKeys[] = (string) $line;
        }
    }

    $ring = [];
    foreach ($encodedKeys as $encoded) {
        $raw = base64_decode(trim($encoded), true);
        if ($raw !== false && strlen($raw) === 32 && !in_array($raw, $ring, true)) {
            $ring[] = $raw;
        }
    }
    return $ring;
}

/** Binds a swap entry to its swap and user, so it cannot be moved to another row. */
function handoff_aad_swap(int $swapId, int $userId): string
{
    return 'swap:' . $swapId . ':user:' . $userId;
}

/** Binds a sent-request entry to its request. */
function handoff_aad_request(int $requestId): string
{
    return 'request:' . $requestId;
}

/** Binds a profile username to its user and platform. */
function handoff_aad_profile(int $userId, string $platform): string
{
    return 'profile:' . $userId . ':' . $platform;
}

/** Binds a TOTP secret to its user. */
function handoff_aad_totp(int $userId): string
{
    return 'totp:' . $userId;
}

/** Binds a dating-site profile link or username to its user and site. */
function handoff_aad_dating(int $userId, string $siteSlug): string
{
    return 'dating:' . $userId . ':' . $siteSlug;
}

/**
 * Encrypts with the current key. $aad ties the ciphertext to its row; the same value is required to decrypt.
 *
 * @return array{encrypted:string,iv:string,tag:string}
 */
function encrypt_handoff(string $plaintext, string $aad = ''): array
{
    $ring = handoff_key_ring();
    if ($ring === []) {
        throw new RuntimeException('Invalid encryption key.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $encrypted = openssl_encrypt($plaintext, 'aes-256-gcm', $ring[0], OPENSSL_RAW_DATA, $iv, $tag, $aad);
    if ($encrypted === false) {
        throw new RuntimeException('Encryption failed.');
    }
    return ['encrypted' => $encrypted, 'iv' => $iv, 'tag' => $tag];
}

/**
 * Tries every key in the ring with the bound $aad. Rows written before binding existed
 * (no AAD) are still readable through the fallback at the end.
 */
function decrypt_handoff(string $encrypted, string $iv, string $tag, string $aad = ''): ?string
{
    $ring = handoff_key_ring();
    foreach ($ring as $key) {
        $plaintext = openssl_decrypt($encrypted, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
        if ($plaintext !== false) {
            return $plaintext;
        }
    }
    if ($aad !== '') {
        foreach ($ring as $key) {
            $plaintext = openssl_decrypt($encrypted, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '');
            if ($plaintext !== false) {
                return $plaintext;
            }
        }
    }
    return null;
}

function canonical_pair(int $a, int $b): array
{
    return [$a < $b ? $a : $b, $a < $b ? $b : $a];
}

function create_match(int $userA, int $userB): int
{
    if (!user_id_is_matchable($userA) || !user_id_is_matchable($userB)) {
        throw new InvalidArgumentException('Cannot create a match involving an admin account.');
    }
    [$low, $high] = canonical_pair($userA, $userB);
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM matches WHERE user_a_id = ? AND user_b_id = ?');
    $stmt->execute([$low, $high]);
    $existing = $stmt->fetch();
    if ($existing) {
        return (int) $existing['id'];
    }
    $insert = $pdo->prepare('INSERT INTO matches (user_a_id, user_b_id) VALUES (?, ?)');
    $insert->execute([$low, $high]);
    return (int) $pdo->lastInsertId();
}

function is_blocked(int $userA, int $userB): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM blocks WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?) LIMIT 1'
    );
    $stmt->execute([$userA, $userB, $userB, $userA]);
    return (bool) $stmt->fetch();
}

function viewer_has_blocked(int $blockerId, int $blockedId): bool
{
    if ($blockerId <= 0 || $blockedId <= 0 || $blockerId === $blockedId) {
        return false;
    }
    $stmt = db()->prepare('SELECT 1 FROM blocks WHERE blocker_id = ? AND blocked_id = ? LIMIT 1');
    $stmt->execute([$blockerId, $blockedId]);
    return (bool) $stmt->fetch();
}

function user_block(int $blockerId, int $blockedId): bool
{
    if ($blockerId <= 0 || $blockedId <= 0 || $blockerId === $blockedId) {
        return false;
    }
    $stmt = db()->prepare('INSERT IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?, ?)');
    $stmt->execute([$blockerId, $blockedId]);
    return $stmt->rowCount() > 0 || viewer_has_blocked($blockerId, $blockedId);
}

function user_unblock(int $blockerId, int $blockedId): bool
{
    if ($blockerId <= 0 || $blockedId <= 0) {
        return false;
    }
    $stmt = db()->prepare('DELETE FROM blocks WHERE blocker_id = ? AND blocked_id = ?');
    $stmt->execute([$blockerId, $blockedId]);
    return $stmt->rowCount() > 0;
}

/** @return list<array{id:int,username:string,age:int,suburb:string,blocked_at:?string}> */
function user_blocked_list(int $blockerId): array
{
    if ($blockerId <= 0) {
        return [];
    }
    $sql = 'SELECT u.id, u.username, u.age, u.suburb, b.created_at AS blocked_at
        FROM blocks b
        JOIN users u ON u.id = b.blocked_id
        WHERE b.blocker_id = ? AND u.deleted_at IS NULL'
        . sql_exclude_admin_users('u')
        . ' ORDER BY b.created_at DESC, u.username ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$blockerId]);
    $rows = [];
    foreach ($stmt->fetchAll() ?: [] as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'age' => (int) ($row['age'] ?? 0),
            'suburb' => (string) ($row['suburb'] ?? ''),
            'blocked_at' => isset($row['blocked_at']) ? (string) $row['blocked_at'] : null,
        ];
    }
    return $rows;
}

/**
 * @param list<int> $targetIds
 * @return array<int, string> target_id => status
 */
function directory_outgoing_request_map(int $viewerId, array $targetIds): array
{
    $targetIds = array_values(array_unique(array_filter(array_map('intval', $targetIds))));
    if ($viewerId <= 0 || $targetIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
    $stmt = db()->prepare(
        "SELECT target_id, status FROM match_requests
         WHERE requester_id = ? AND target_id IN ($placeholders)
         AND status IN ('pending', 'accepted')"
    );
    $stmt->execute(array_merge([$viewerId], $targetIds));

    $map = [];
    while ($row = $stmt->fetch()) {
        $map[(int) $row['target_id']] = (string) $row['status'];
    }

    $matched = db()->prepare(
        "SELECT CASE WHEN user_a_id = ? THEN user_b_id ELSE user_a_id END AS partner_id
         FROM matches
         WHERE (user_a_id = ? AND user_b_id IN ($placeholders))
            OR (user_b_id = ? AND user_a_id IN ($placeholders))"
    );
    $matched->execute(array_merge([$viewerId, $viewerId], $targetIds, [$viewerId], $targetIds));
    while ($row = $matched->fetch()) {
        $partnerId = (int) $row['partner_id'];
        if (!isset($map[$partnerId])) {
            $map[$partnerId] = 'accepted';
        }
    }

    return $map;
}

/**
 * @param list<int> $targetIds
 * @return array<int, true> target_ids blocked by viewer
 */
function directory_viewer_block_map(int $viewerId, array $targetIds): array
{
    $targetIds = array_values(array_unique(array_filter(array_map('intval', $targetIds))));
    if ($viewerId <= 0 || $targetIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
    $stmt = db()->prepare(
        "SELECT blocked_id FROM blocks WHERE blocker_id = ? AND blocked_id IN ($placeholders)"
    );
    $stmt->execute(array_merge([$viewerId], $targetIds));

    $map = [];
    while ($row = $stmt->fetch()) {
        $map[(int) $row['blocked_id']] = true;
    }
    return $map;
}

function audit_log(int $adminId, string $action, string $targetType, int $targetId = 0): void
{
    $stmt = db()->prepare(
        'INSERT INTO audit_log (admin_id, action, target_type, target_id) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$adminId, $action, $targetType, $targetId]);
}

function messenger_looks_like_phone(string $value): bool
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return false;
    }
    $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
    $digitLen = strlen($digits);
    if ($digitLen >= 8 && $digitLen >= (int) (strlen($trimmed) * 0.7)) {
        return true;
    }
    if (preg_match('/^\+?\d[\d\s().-]{6,}\d$/', $trimmed)) {
        return true;
    }
    return false;
}

function messenger_username_valid(string $platform, string $username): bool
{
    $username = trim($username);
    if ($username === '' || messenger_looks_like_phone($username)) {
        return false;
    }
    if ($platform === 'whatsapp') {
        return (bool) preg_match('/^[a-z0-9._]{3,35}$/', $username);
    }
    if ($platform === 'signal') {
        return (bool) preg_match('/^[a-zA-Z0-9._-]+\.[0-9]{2}$/', $username);
    }
    return false;
}

function messenger_share_link_valid(string $platform, string $link): bool
{
    $link = trim($link);
    if ($link === '') {
        return true;
    }
    if (messenger_looks_like_phone($link)) {
        return false;
    }
    if ($platform === 'signal') {
        return (bool) preg_match('~^https://signal\.me/#eu/[A-Za-z0-9_-]+/?$~', $link);
    }
    if ($platform === 'whatsapp') {
        if (preg_match('#^https://wa\.me/(\d+)/?$#', $link)) {
            return false;
        }
        if (preg_match('#^https://wa\.me/([a-z0-9._]+)/?$#i', $link, $m)) {
            return !messenger_looks_like_phone($m[1]);
        }
        if (preg_match('#^https://api\.whatsapp\.com/send/\?phone=(\d+)#', $link, $m)) {
            return false;
        }
        return (bool) preg_match('#^https://api\.whatsapp\.com/#i', $link);
    }
    return false;
}

function handoff_payload_encode(string $username, ?string $link): string
{
    $payload = ['u' => trim($username), 'l' => null];
    $link = trim((string) $link);
    if ($link !== '') {
        $payload['l'] = $link;
    }
    return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function handoff_payload_decode(string $plain): array
{
    $plain = trim($plain);
    if ($plain === '') {
        return ['username' => '', 'link' => null];
    }
    try {
        $data = json_decode($plain, true, 2, JSON_THROW_ON_ERROR);
        if (is_array($data) && isset($data['u'])) {
            $link = isset($data['l']) && is_string($data['l']) && $data['l'] !== '' ? $data['l'] : null;
            return ['username' => (string) $data['u'], 'link' => $link];
        }
    } catch (Throwable $e) {
        // Legacy plain-string handoff.
    }
    return ['username' => $plain, 'link' => null];
}

function messenger_qr_target(string $platform, string $username, ?string $link): string
{
    if ($link !== null && $link !== '' && messenger_share_link_valid($platform, $link)) {
        return $link;
    }
    return $username;
}

function messenger_platform_label(string $platform): string
{
    return match ($platform) {
        'whatsapp' => 'WhatsApp',
        'signal' => 'Signal',
        default => ucfirst($platform),
    };
}

function looking_for_compatible(string $userGender, string $userLooking, string $otherGender, string $otherLooking): bool
{
    $userWantsOther = $userLooking === 'any' || $userLooking === $otherGender;
    $otherWantsUser = $otherLooking === 'any' || $otherLooking === $userGender;
    return $userWantsOther && $otherWantsUser;
}

/** Hide when candidate age is outside viewer pref_age_min–pref_age_max (inclusive). */
function age_range_blocks_candidate(array $viewer, array $candidate): bool
{
    $min = max(18, (int) ($viewer['pref_age_min'] ?? 18));
    $max = min(99, (int) ($viewer['pref_age_max'] ?? 99));
    if ($min > $max) {
        [$min, $max] = [$max, $min];
    }
    $age = (int) ($candidate['age'] ?? 0);
    if ($age < 18) {
        return false;
    }
    return $age < $min || $age > $max;
}

function excerpt(string $text, int $len = 120): string
{
    $text = trim($text);
    if (mb_strlen($text) <= $len) {
        return $text;
    }
    return mb_substr($text, 0, $len) . '…';
}

function format_datetime(string $dt): string
{
    return date('j M Y, g:ia', strtotime($dt));
}

function get_match_partner(int $matchId, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT m.id, m.user_a_id, m.user_b_id,
                ua.username AS username_a, ub.username AS username_b
         FROM matches m
         JOIN users ua ON ua.id = m.user_a_id
         JOIN users ub ON ub.id = m.user_b_id
         WHERE m.id = ? AND (m.user_a_id = ? OR m.user_b_id = ?)'
    );
    $stmt->execute([$matchId, $userId, $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $partnerId = (int) $row['user_a_id'] === $userId ? (int) $row['user_b_id'] : (int) $row['user_a_id'];
    $partnerName = (int) $row['user_a_id'] === $userId ? $row['username_b'] : $row['username_a'];
    return ['id' => $partnerId, 'username' => $partnerName];
}

function delete_user_data(int $userId): void
{
    $pdo = db();
    if (db_table_columns('recovery_words') !== []) {
        $pdo->prepare('DELETE FROM recovery_words WHERE user_id = ?')->execute([$userId]);
    }
    if (totp_table_exists()) {
        totp_delete_for_user($userId);
    }
    $pdo->prepare('DELETE FROM match_requests WHERE requester_id = ? OR target_id = ?')->execute([$userId, $userId]);
    $pdo->prepare('DELETE FROM blocks WHERE blocker_id = ? OR blocked_id = ?')->execute([$userId, $userId]);
    $pdo->prepare('DELETE FROM reports WHERE reporter_id = ?')->execute([$userId]);

    $matchStmt = $pdo->prepare('SELECT id FROM matches WHERE user_a_id = ? OR user_b_id = ?');
    $matchStmt->execute([$userId, $userId]);
    $matchIds = $matchStmt->fetchAll(PDO::FETCH_COLUMN);
    user_messenger_delete_for_user($userId);
    dating_sites_delete_for_user($userId);
    if (db_table_columns('invitation_codes') !== []) {
        // Unused codes this member issued. Used codes stay as the admin record (used_by is cleared on delete).
        $pdo->prepare('DELETE FROM invitation_codes WHERE owner_user_id = ? AND used_at IS NULL')->execute([$userId]);
    }
    foreach ($matchIds as $matchId) {
        if (db_table_columns('messenger_swaps') !== []) {
            $pdo->prepare('DELETE FROM messenger_swaps WHERE match_id = ?')->execute([$matchId]);
        }
        if (db_table_columns('match_messages') !== []) {
            $pdo->prepare('DELETE FROM match_messages WHERE match_id = ?')->execute([$matchId]);
        }
        $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$matchId]);
    }
}

function display_name_validation_message(): string
{
    return 'Display name must be ' . DISPLAY_NAME_MIN_LEN . '–' . DISPLAY_NAME_MAX_LEN
        . ' characters: letters, numbers, and underscores only. No spaces or hyphens.';
}

function display_name_html_pattern(): string
{
    return '[a-zA-Z0-9_]{' . DISPLAY_NAME_MIN_LEN . ',' . DISPLAY_NAME_MAX_LEN . '}';
}

function username_valid(string $username): bool
{
    $min = (int) DISPLAY_NAME_MIN_LEN;
    $max = (int) DISPLAY_NAME_MAX_LEN;

    return (bool) preg_match('/^[a-zA-Z0-9_]{' . $min . ',' . $max . '}$/', $username);
}

function user_display_name_is_set(array $user): bool
{
    return trim((string) ($user['username'] ?? '')) !== '';
}

/** Directory / matching: display name chosen and core profile wizard finished. */
function user_profile_is_complete(array $user): bool
{
    return (int) ($user['profile_tier'] ?? 0) >= 1 && user_display_name_is_set($user);
}

/**
 * Save public display name (stored in users.username). User id is unchanged.
 *
 * @return array{ok:bool,errors?:list<string>}
 */
function user_save_display_name(int $userId, string $username): array
{
    $username = trim($username);
    if (!username_valid($username)) {
        return ['ok' => false, 'errors' => [display_name_validation_message()]];
    }
    $cur = db()->prepare('SELECT username FROM users WHERE id = ? AND deleted_at IS NULL');
    $cur->execute([$userId]);
    $row = $cur->fetch();
    if (!$row) {
        return ['ok' => false, 'errors' => ['Account not found.']];
    }
    $current = trim((string) ($row['username'] ?? ''));
    if ($current === $username) {
        return ['ok' => true];
    }
    if ($current !== '') {
        return ['ok' => false, 'errors' => ['Display name cannot be changed.']];
    }
    $taken = db()->prepare('SELECT 1 FROM users WHERE username = ? AND deleted_at IS NULL AND id != ?');
    $taken->execute([$username, $userId]);
    if ($taken->fetch()) {
        return ['ok' => false, 'errors' => ['That display name is already taken.']];
    }
    db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$username, $userId]);

    return ['ok' => true];
}

/** @return array{ok:bool,errors?:list<string>} */
function user_claim_username(int $userId, string $username): array
{
    return user_save_display_name($userId, $username);
}

function password_valid(string $password): bool
{
    return strlen($password) >= 12;
}

