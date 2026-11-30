<?php
declare(strict_types=1);

/**
 * RFC 6238 TOTP (SHA1, 6 digits, 30s). Plain PHP, no dependencies.
 */

function totp_base32_alphabet(): string
{
    return 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
}

function totp_base32_encode(string $data): string
{
    if ($data === '') {
        return '';
    }
    $alphabet = totp_base32_alphabet();
    $bits = '';
    foreach (str_split($data) as $char) {
        $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }
    $encoded = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $encoded .= $alphabet[bindec($chunk)];
    }
    return $encoded;
}

function totp_base32_decode(string $b32): string
{
    $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32) ?? '');
    if ($b32 === '') {
        return '';
    }
    $alphabet = totp_base32_alphabet();
    $bits = '';
    foreach (str_split($b32) as $char) {
        $pos = strpos($alphabet, $char);
        if ($pos === false) {
            continue;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $data = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) < 8) {
            break;
        }
        $data .= chr(bindec($chunk));
    }
    return $data;
}

function totp_generate_secret(int $bytes = 20): string
{
    return totp_base32_encode(random_bytes($bytes));
}

function totp_issuer(): string
{
    return 'SandgroperDate';
}

function totp_provisioning_uri(string $username, string $secretBase32): string
{
    $label = rawurlencode(totp_issuer() . ':' . $username);
    $params = http_build_query([
        'secret' => strtoupper(preg_replace('/\s+/', '', $secretBase32) ?? $secretBase32),
        'issuer' => totp_issuer(),
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);
    return 'otpauth://totp/' . $label . '?' . $params;
}

function totp_hotp(string $secretBinary, int $counter): string
{
    $binCounter = pack('N*', 0, $counter);
    $hash = hash_hmac('sha1', $binCounter, $secretBinary, true);
    $offset = ord($hash[19]) & 0x0f;
    $code = (
        ((ord($hash[$offset]) & 0x7f) << 24)
        | ((ord($hash[$offset + 1]) & 0xff) << 16)
        | ((ord($hash[$offset + 2]) & 0xff) << 8)
        | (ord($hash[$offset + 3]) & 0xff)
    ) % 1000000;
    return str_pad((string) $code, 6, '0', STR_PAD_LEFT);
}

function totp_code_for_secret(string $secretBase32, ?int $timestamp = null): string
{
    $timestamp ??= time();
    $counter = intdiv($timestamp, 30);
    $secretBinary = totp_base32_decode($secretBase32);
    if ($secretBinary === '') {
        return '000000';
    }
    return totp_hotp($secretBinary, $counter);
}

function totp_verify_code(string $secretBase32, string $code, ?int $window = null): bool
{
    $code = preg_replace('/\D/', '', $code) ?? '';
    if (strlen($code) !== 6) {
        return false;
    }
    $window ??= defined('TOTP_WINDOW_STEPS') ? (int) TOTP_WINDOW_STEPS : 1;
    $timestamp = time();
    for ($i = -$window; $i <= $window; $i++) {
        $counter = intdiv($timestamp, 30) + $i;
        $secretBinary = totp_base32_decode($secretBase32);
        if ($secretBinary === '') {
            return false;
        }
        if (hash_equals(totp_hotp($secretBinary, $counter), $code)) {
            return true;
        }
    }
    return false;
}

function totp_table_exists(): bool
{
    return db_table_columns('user_totp') !== [];
}

function totp_encrypt_secret(string $secretBase32, int $userId): array
{
    return encrypt_handoff($secretBase32, handoff_aad_totp($userId));
}

function totp_decrypt_secret(string $encrypted, string $iv, string $tag, int $userId): ?string
{
    return decrypt_handoff($encrypted, $iv, $tag, handoff_aad_totp($userId));
}

function totp_user_has(int $userId): bool
{
    if (!totp_table_exists() || $userId < 1) {
        return false;
    }
    $stmt = db()->prepare('SELECT 1 FROM user_totp WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    return (bool) $stmt->fetchColumn();
}

function totp_load_secret(int $userId): ?string
{
    if (!totp_table_exists() || $userId < 1) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT secret_encrypted, secret_iv, secret_tag FROM user_totp WHERE user_id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return totp_decrypt_secret($row['secret_encrypted'], $row['secret_iv'], $row['secret_tag'], $userId);
}

function totp_store(int $userId, string $secretBase32): void
{
    if (!totp_table_exists()) {
        throw new RuntimeException('user_totp table is missing. Run migration_user_totp.sql.');
    }
    $enc = totp_encrypt_secret(strtoupper(preg_replace('/\s+/', '', $secretBase32) ?? $secretBase32), $userId);
    $pdo = db();
    $pdo->prepare('DELETE FROM user_totp WHERE user_id = ?')->execute([$userId]);
    $pdo->prepare(
        'INSERT INTO user_totp (user_id, secret_encrypted, secret_iv, secret_tag, enabled_at)
         VALUES (?, ?, ?, ?, NOW())'
    )->execute([$userId, $enc['encrypted'], $enc['iv'], $enc['tag']]);
}

function totp_verify_for_user(int $userId, string $code): bool
{
    $secret = totp_load_secret($userId);
    if ($secret === null || $secret === '') {
        return false;
    }
    return totp_verify_code($secret, $code);
}

function totp_delete_for_user(int $userId): void
{
    if (!totp_table_exists() || $userId < 1) {
        return;
    }
    db()->prepare('DELETE FROM user_totp WHERE user_id = ?')->execute([$userId]);
}

function totp_delete_recovery_words(int $userId): void
{
    if (db_table_columns('recovery_words') === []) {
        return;
    }
    db()->prepare('DELETE FROM recovery_words WHERE user_id = ?')->execute([$userId]);
}

function totp_sanitize_code(string $code): string
{
    return substr(preg_replace('/\D/', '', $code) ?? '', 0, 6);
}

function totp_begin_enrollment_session(string $sessionKey): string
{
    init_session();
    $secret = totp_generate_secret();
    $_SESSION[$sessionKey . '_secret'] = $secret;
    return $secret;
}

function totp_enrollment_secret(string $sessionKey): ?string
{
    init_session();
    $secret = $_SESSION[$sessionKey . '_secret'] ?? null;
    return is_string($secret) && $secret !== '' ? $secret : null;
}

function totp_clear_enrollment_session(string $sessionKey): void
{
    init_session();
    unset($_SESSION[$sessionKey . '_secret']);
}

function totp_reveal_session_key(int $swapId): string
{
    return 'swap_revealed_' . $swapId;
}

function totp_swap_reveal_granted(int $swapId): bool
{
    init_session();
    $until = (int) ($_SESSION[totp_reveal_session_key($swapId) . '_until'] ?? 0);
    return $until > time();
}

function totp_grant_swap_reveal(int $swapId): void
{
    init_session();
    $ttl = defined('TOTP_REVEAL_SESSION_SEC') ? (int) TOTP_REVEAL_SESSION_SEC : 900;
    $_SESSION[totp_reveal_session_key($swapId) . '_until'] = time() + $ttl;
}

function user_login_totp_required(int $userId): bool
{
    if ($userId < 1 || !db_column_exists('users', 'login_totp_required')) {
        return false;
    }
    $stmt = db()->prepare('SELECT login_totp_required FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$userId]);
    $val = $stmt->fetchColumn();
    return $val !== false && (int) $val === 1;
}

function user_set_login_totp_required(int $userId, bool $required): void
{
    if ($userId < 1 || !db_column_exists('users', 'login_totp_required')) {
        throw new RuntimeException('login_totp_required column is missing. Run migration_login_totp_optional.sql.');
    }
    db()->prepare('UPDATE users SET login_totp_required = ? WHERE id = ? AND deleted_at IS NULL')
        ->execute([$required ? 1 : 0, $userId]);
}
