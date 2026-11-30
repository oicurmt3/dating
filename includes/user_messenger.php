<?php
declare(strict_types=1);

function user_messenger_table_exists(): bool
{
    return db_table_columns('user_messenger_handles') !== [];
}

function user_messenger_post_has_input(array $post): bool
{
    foreach (['whatsapp', 'signal'] as $platform) {
        if (trim((string) ($post['messenger_' . $platform . '_username'] ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($post['messenger_' . $platform . '_link'] ?? '')) !== '') {
            return true;
        }
    }
    return false;
}

function user_messenger_empty_profile(): array
{
    return [
        'whatsapp' => ['username' => '', 'link' => ''],
        'signal' => ['username' => '', 'link' => ''],
    ];
}

function user_messenger_from_post(array $post, ?array $fallback = null): array
{
    $out = $fallback ?? user_messenger_empty_profile();
    foreach (['whatsapp', 'signal'] as $platform) {
        $uKey = 'messenger_' . $platform . '_username';
        $lKey = 'messenger_' . $platform . '_link';
        if (array_key_exists($uKey, $post)) {
            $out[$platform]['username'] = trim((string) $post[$uKey]);
        }
        if (array_key_exists($lKey, $post)) {
            $out[$platform]['link'] = trim((string) $post[$lKey]);
        }
    }
    return $out;
}

function user_messenger_load(int $userId): array
{
    $out = user_messenger_empty_profile();
    if (!user_messenger_table_exists() || $userId < 1) {
        return $out;
    }
    $stmt = db()->prepare('SELECT platform, value_encrypted, value_iv, value_tag FROM user_messenger_handles WHERE user_id = ?');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $row) {
        $platform = (string) $row['platform'];
        if (!isset($out[$platform])) {
            continue;
        }
        $plain = decrypt_handoff($row['value_encrypted'], $row['value_iv'], $row['value_tag'], handoff_aad_profile($userId, $platform));
        if ($plain === null) {
            continue;
        }
        $decoded = handoff_payload_decode($plain);
        $out[$platform] = [
            'username' => (string) ($decoded['username'] ?? ''),
            'link' => (string) ($decoded['link'] ?? ''),
        ];
    }
    return $out;
}

function messenger_looks_like_email(string $value): bool
{
    $value = trim($value);
    if ($value === '' || !str_contains($value, '@')) {
        return false;
    }
    return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $value);
}

function user_messenger_validate_platform(string $platform, string $username, string $shareLink): ?string
{
    $username = trim($username);
    $shareLink = trim($shareLink);
    if ($platform === 'whatsapp') {
        $username = strtolower($username);
    }
    if ($username === '' && $shareLink === '') {
        return null;
    }
    if ($username === '') {
        return ucfirst($platform) . ': enter a username or leave both fields empty.';
    }
    if (messenger_looks_like_phone($username)) {
        return 'Phone numbers are not allowed — use your messenger username only.';
    }
    if (messenger_looks_like_email($username)) {
        return 'Email addresses are not allowed — use your messenger username only.';
    }
    if (!messenger_username_valid($platform, $username)) {
        if ($platform === 'whatsapp') {
            return 'WhatsApp username must be 3–35 lowercase letters, numbers, dots or underscores (not a phone number).';
        }
        return 'Signal username must look like nickname.01 (not a phone number).';
    }
    if ($shareLink !== '') {
        if (messenger_looks_like_phone($shareLink)) {
            return 'Share links cannot contain phone numbers.';
        }
        if (messenger_looks_like_email($shareLink)) {
            return 'Share links cannot be email addresses.';
        }
        if (!messenger_share_link_valid($platform, $shareLink)) {
            return $platform === 'signal'
                ? 'Paste a valid Signal link (https://signal.me/#eu/…).'
                : 'Paste a valid WhatsApp share link (not a wa.me phone link).';
        }
    }
    return null;
}

/**
 * @return array{ok: bool, errors: list<string>}
 */
function user_messenger_validate_from_post(array $post): array
{
    $errors = [];
    foreach (['whatsapp', 'signal'] as $platform) {
        $username = trim((string) ($post['messenger_' . $platform . '_username'] ?? ''));
        $link = trim((string) ($post['messenger_' . $platform . '_link'] ?? ''));
        $err = user_messenger_validate_platform($platform, $username, $link);
        if ($err !== null) {
            $errors[] = $err;
        }
    }
    return ['ok' => $errors === [], 'errors' => $errors];
}

/**
 * @return array{ok: bool, errors: list<string>}
 */
function user_messenger_save_from_post(int $userId, array $post): array
{
    if ($userId < 1) {
        return ['ok' => true, 'errors' => [], 'saved' => false, 'skipped' => true];
    }

    if (!user_messenger_table_exists()) {
        if (user_messenger_post_has_input($post)) {
            return [
                'ok' => false,
                'errors' => ['Messenger usernames could not be saved — the database table is missing. Run migration_user_messenger_handles.sql.'],
                'saved' => false,
                'skipped' => true,
            ];
        }
        return ['ok' => true, 'errors' => [], 'saved' => false, 'skipped' => true];
    }

    $validation = user_messenger_validate_from_post($post);
    if (!$validation['ok']) {
        return $validation + ['saved' => false, 'skipped' => false];
    }

    $pdo = db();
    foreach (['whatsapp', 'signal'] as $platform) {
        $username = trim((string) ($post['messenger_' . $platform . '_username'] ?? ''));
        $link = trim((string) ($post['messenger_' . $platform . '_link'] ?? ''));
        if ($platform === 'whatsapp') {
            $username = strtolower($username);
        }
        if ($username === '') {
            $pdo->prepare('DELETE FROM user_messenger_handles WHERE user_id = ? AND platform = ?')
                ->execute([$userId, $platform]);
            continue;
        }
        $payload = handoff_payload_encode($username, $link !== '' ? $link : null);
        $enc = encrypt_handoff($payload, handoff_aad_profile($userId, $platform));
        $pdo->prepare(
            'INSERT INTO user_messenger_handles (user_id, platform, value_encrypted, value_iv, value_tag)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE value_encrypted = VALUES(value_encrypted),
             value_iv = VALUES(value_iv), value_tag = VALUES(value_tag), updated_at = NOW()'
        )->execute([$userId, $platform, $enc['encrypted'], $enc['iv'], $enc['tag']]);
    }

    return ['ok' => true, 'errors' => [], 'saved' => true, 'skipped' => false];
}

function user_messenger_delete_for_user(int $userId): void
{
    if (!user_messenger_table_exists() || $userId < 1) {
        return;
    }
    db()->prepare('DELETE FROM user_messenger_handles WHERE user_id = ?')->execute([$userId]);
}

function user_messenger_swap_defaults(array $messengers, ?string $preferredPlatform = null): array
{
    $order = $preferredPlatform && isset($messengers[$preferredPlatform])
        ? [$preferredPlatform, $preferredPlatform === 'whatsapp' ? 'signal' : 'whatsapp']
        : ['whatsapp', 'signal'];
    foreach ($order as $platform) {
        $username = trim((string) ($messengers[$platform]['username'] ?? ''));
        if ($username !== '') {
            return [
                'platform' => $platform,
                'username' => $username,
                'link' => (string) ($messengers[$platform]['link'] ?? ''),
            ];
        }
    }
    return ['platform' => 'whatsapp', 'username' => '', 'link' => ''];
}
