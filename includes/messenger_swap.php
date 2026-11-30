<?php
declare(strict_types=1);

require_once __DIR__ . '/totp.php';

function messenger_swap_table_exists(): bool
{
    return db_table_columns('messenger_swaps') !== [];
}

function messenger_swap_for_match(int $matchId): ?array
{
    if (!messenger_swap_table_exists() || $matchId < 1) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM messenger_swaps WHERE match_id = ? LIMIT 1');
    $stmt->execute([$matchId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** @param list<int> $matchIds @return array<int, array> */
function messenger_swaps_for_matches(array $matchIds): array
{
    if (!messenger_swap_table_exists() || $matchIds === []) {
        return [];
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $matchIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT * FROM messenger_swaps WHERE match_id IN ($placeholders)");
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int) $row['match_id']] = $row;
    }
    return $map;
}

/** @return array<int, list<array>> */
function &messenger_swap_entries_request_cache(): array
{
    static $cache = [];
    return $cache;
}

/** @param list<int> $swapIds */
function messenger_swap_entries_prefetch(array $swapIds): void
{
    if (!messenger_swap_table_exists()) {
        return;
    }
    $swapIds = array_values(array_unique(array_filter(
        array_map('intval', $swapIds),
        static fn (int $id): bool => $id > 0
    )));
    if ($swapIds === []) {
        return;
    }
    $cache = &messenger_swap_entries_request_cache();
    $missing = [];
    foreach ($swapIds as $swapId) {
        if (!array_key_exists($swapId, $cache)) {
            $missing[] = $swapId;
        }
    }
    if ($missing === []) {
        return;
    }
    foreach ($missing as $swapId) {
        $cache[$swapId] = [];
    }
    $placeholders = implode(',', array_fill(0, count($missing), '?'));
    $stmt = db()->prepare(
        "SELECT * FROM messenger_swap_entries
         WHERE swap_id IN ($placeholders)
         ORDER BY swap_id, user_id ASC, platform ASC, submitted_at ASC"
    );
    $stmt->execute($missing);
    foreach ($stmt->fetchAll() as $row) {
        $cache[(int) $row['swap_id']][] = $row;
    }
}

function messenger_swap_entries(int $swapId): array
{
    if (!messenger_swap_table_exists() || $swapId < 1) {
        return [];
    }
    messenger_swap_entries_prefetch([$swapId]);
    $cache = &messenger_swap_entries_request_cache();
    return $cache[$swapId] ?? [];
}

function messenger_swap_entries_cache_forget(int $swapId): void
{
    if ($swapId < 1) {
        return;
    }
    $cache = &messenger_swap_entries_request_cache();
    unset($cache[$swapId]);
}

/** @return list<array> */
function messenger_swap_entries_for_user(int $swapId, int $userId): array
{
    $out = [];
    foreach (messenger_swap_entries($swapId) as $entry) {
        if ((int) $entry['user_id'] === $userId) {
            $out[] = $entry;
        }
    }
    return $out;
}

/** @return list<array> */
function messenger_swap_partner_entries(int $swapId, int $userId): array
{
    $out = [];
    foreach (messenger_swap_entries($swapId) as $entry) {
        if ((int) $entry['user_id'] !== $userId) {
            $out[] = $entry;
        }
    }
    return $out;
}

function messenger_swap_user_has_submitted(int $swapId, int $userId): bool
{
    return messenger_swap_entries_for_user($swapId, $userId) !== [];
}

function messenger_swap_partner_has_submitted(int $swapId, int $userId): bool
{
    return messenger_swap_partner_entries($swapId, $userId) !== [];
}

/** @deprecated Use messenger_swap_user_has_submitted or messenger_swap_entries_for_user */
function messenger_swap_entry_for_user(int $swapId, int $userId): ?array
{
    $rows = messenger_swap_entries_for_user($swapId, $userId);
    return $rows[0] ?? null;
}

/** @deprecated Use messenger_swap_partner_entries */
function messenger_swap_partner_entry(int $swapId, int $userId): ?array
{
    $rows = messenger_swap_partner_entries($swapId, $userId);
    return $rows[0] ?? null;
}

function messenger_swap_decode_entry(array $entry): array
{
    if (isset($entry['swap_id'], $entry['user_id'])) {
        $aad = handoff_aad_swap((int) $entry['swap_id'], (int) $entry['user_id']);
    } elseif (isset($entry['match_request_id'])) {
        $aad = handoff_aad_request((int) $entry['match_request_id']);
    } else {
        $aad = '';
    }
    $plain = decrypt_handoff($entry['value_encrypted'], $entry['value_iv'], $entry['value_tag'], $aad);
    if ($plain === null) {
        return ['username' => '', 'link' => null];
    }
    return handoff_payload_decode($plain);
}

/** @return list<array{platform:string,username:string,link:?string,qr_target:string}> */
function messenger_swap_handles_from_entries(array $entries): array
{
    $handles = [];
    foreach ($entries as $entry) {
        $decoded = messenger_swap_decode_entry($entry);
        $platform = (string) $entry['platform'];
        $username = trim((string) ($decoded['username'] ?? ''));
        if ($username === '') {
            continue;
        }
        $link = $decoded['link'] ?? null;
        $handles[] = [
            'platform' => $platform,
            'username' => $username,
            'link' => $link,
            'qr_target' => messenger_qr_target($platform, $username, $link),
        ];
    }
    return $handles;
}

function messenger_swap_visible_hours(): int
{
    return defined('SWAP_VISIBLE_HOURS') ? (int) SWAP_VISIBLE_HOURS : 24;
}

/** @return list<int> */
function messenger_swap_match_user_ids(int $swapId): array
{
    if ($swapId < 1) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT m.user_a_id, m.user_b_id
         FROM messenger_swaps s
         JOIN matches m ON m.id = s.match_id
         WHERE s.id = ? LIMIT 1'
    );
    $stmt->execute([$swapId]);
    $row = $stmt->fetch();
    if (!$row) {
        return [];
    }
    return [(int) $row['user_a_id'], (int) $row['user_b_id']];
}

/**
 * Activate the share (no expiry, kept until unmatch) as soon as either member shares a username.
 * Sharing is one-way: the recipient can read it without sharing their own.
 * A share after the window closed reopens it — the caller first resets the swap
 * with messenger_swap_clear_if_closed() so stale usernames are not reused.
 */
function messenger_swap_activate_if_ready(int $swapId): void
{
    $shared = false;
    foreach (messenger_swap_match_user_ids($swapId) as $uid) {
        if (messenger_swap_user_has_submitted($swapId, $uid)) {
            $shared = true;
            break;
        }
    }
    if (!$shared) {
        return;
    }
    db()->prepare(
        "UPDATE messenger_swaps SET status = 'active', visible_until = NULL
         WHERE id = ? AND status = 'pending'"
    )->execute([$swapId]);
}

/** Drop a closed window's entries so only newly shared usernames are visible in the next window. */
function messenger_swap_clear_if_closed(int $swapId): bool
{
    if ($swapId < 1) {
        return false;
    }
    $stmt = db()->prepare('SELECT status, visible_until FROM messenger_swaps WHERE id = ? LIMIT 1');
    $stmt->execute([$swapId]);
    $swap = $stmt->fetch();
    if (!$swap || !messenger_swap_window_closed($swap)) {
        return false;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM messenger_swap_entries WHERE swap_id = ?')->execute([$swapId]);
        if (messenger_swap_history_table_exists()) {
            $pdo->prepare('DELETE FROM messenger_swap_entry_history WHERE swap_id = ?')->execute([$swapId]);
        }
        if (messenger_swap_viewer_reveal_table_exists()) {
            $pdo->prepare('DELETE FROM messenger_swap_viewer_reveals WHERE swap_id = ?')->execute([$swapId]);
        }
        $pdo->prepare(
            "UPDATE messenger_swaps SET status = 'pending', visible_until = NULL WHERE id = ?"
        )->execute([$swapId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    messenger_swap_entries_cache_forget($swapId);
    return true;
}

/** True when the swap opened its window and that window has since closed. */
function messenger_swap_window_closed(?array $swap): bool
{
    if (!$swap || ($swap['status'] ?? '') !== 'active') {
        return false;
    }
    $until = $swap['visible_until'] ?? null;
    return $until !== null && strtotime((string) $until) <= time();
}

/**
 * @param-out string|null $error
 * @return list<array{platform:string,username:string,link:?string}>
 */
function messenger_swap_rows_from_post(?string &$error): array
{
    $error = null;
    $shareWhatsapp = !empty($_POST['share_whatsapp']);
    $shareSignal = !empty($_POST['share_signal']);
    $rows = [];

    if ($shareWhatsapp) {
        $waUser = trim((string) ($_POST['messenger_whatsapp_username'] ?? ''));
        $waLink = trim((string) ($_POST['messenger_whatsapp_link'] ?? ''));
        if ($waUser === '') {
            $error = 'Enter your WhatsApp username or uncheck WhatsApp.';
            return [];
        }
        $validationError = user_messenger_validate_platform('whatsapp', $waUser, $waLink);
        if ($validationError !== null) {
            $error = $validationError;
            return [];
        }
        $rows[] = [
            'platform' => 'whatsapp',
            'username' => strtolower($waUser),
            'link' => $waLink !== '' ? $waLink : null,
        ];
    }

    if ($shareSignal) {
        $sigUser = trim((string) ($_POST['messenger_signal_username'] ?? ''));
        $sigLink = trim((string) ($_POST['messenger_signal_link'] ?? ''));
        if ($sigUser === '') {
            $error = 'Enter your Signal username or uncheck Signal.';
            return [];
        }
        $validationError = user_messenger_validate_platform('signal', $sigUser, $sigLink);
        if ($validationError !== null) {
            $error = $validationError;
            return [];
        }
        $rows[] = [
            'platform' => 'signal',
            'username' => $sigUser,
            'link' => $sigLink !== '' ? $sigLink : null,
        ];
    }

    if ($rows === []) {
        $error = 'Select WhatsApp and/or Signal and enter at least one username.';
    }
    return $rows;
}

function messenger_swap_store_entry(int $swapId, int $userId, string $platform, string $username, ?string $shareLink): void
{
    $payload = handoff_payload_encode($username, $shareLink !== '' && $shareLink !== null ? $shareLink : null);
    $enc = encrypt_handoff($payload, handoff_aad_swap($swapId, $userId));
    db()->prepare(
        'INSERT INTO messenger_swap_entries (swap_id, user_id, platform, value_encrypted, value_iv, value_tag)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE value_encrypted = VALUES(value_encrypted),
         value_iv = VALUES(value_iv), value_tag = VALUES(value_tag), submitted_at = NOW()'
    )->execute([$swapId, $userId, $platform, $enc['encrypted'], $enc['iv'], $enc['tag']]);
}

/**
 * Replace all swap entries for one user (WhatsApp and/or Signal in one submit).
 *
 * @param list<array{platform:string,username:string,link:?string}> $platformRows
 */
function messenger_swap_replace_user_entries(int $swapId, int $userId, array $platformRows): void
{
    if ($platformRows === []) {
        throw new InvalidArgumentException('No messenger usernames to store.');
    }
    if (function_exists('messenger_swap_archive_user_entries_before_replace')) {
        messenger_swap_archive_user_entries_before_replace($swapId, $userId);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM messenger_swap_entries WHERE swap_id = ? AND user_id = ?')
            ->execute([$swapId, $userId]);
        foreach ($platformRows as $row) {
            messenger_swap_store_entry(
                $swapId,
                $userId,
                (string) $row['platform'],
                (string) $row['username'],
                $row['link'] ?? null
            );
        }
        $pdo->commit();
        messenger_swap_entries_cache_forget($swapId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    messenger_swap_activate_if_ready($swapId);
}

/** Active shares stay visible until unmatch (visible_until is NULL); legacy timed rows still expire. */
function messenger_swap_is_visible(array $swap): bool
{
    if (($swap['status'] ?? '') !== 'active') {
        return false;
    }
    $until = $swap['visible_until'] ?? null;
    if ($until === null) {
        return true;
    }
    return strtotime((string) $until) > time();
}

function purge_expired_swaps(): void
{
    if (function_exists('purge_legacy_unmatch_retention')) {
        purge_legacy_unmatch_retention();
    }
    if (!messenger_swap_table_exists()) {
        return;
    }
    // Shares are kept until unmatch. Only never-finished pending rows are cleaned up here.
    db()->exec(
        "DELETE FROM messenger_swaps
         WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL "
        . (defined('SWAP_STALE_HOURS') ? (int) SWAP_STALE_HOURS : 48)
        . " HOUR)"
    );
}

function expire_stale_swaps(): void
{
    purge_expired_swaps();
}

function messenger_swap_delete_for_match(int $matchId): void
{
    if (!messenger_swap_table_exists() || $matchId < 1) {
        return;
    }
    db()->prepare('DELETE FROM messenger_swaps WHERE match_id = ?')->execute([$matchId]);
}

function messenger_swap_reveal_partner(int $userId, int $matchId, int $swapId, ?string $totpCode = null): array
{
    if (!user_in_match($userId, $matchId)) {
        return ['ok' => false, 'error' => 'Match not found.'];
    }
    if (!rate_limit_check('swap_reveal', 'user_' . $userId . '_swap_' . $swapId, 10, 900)) {
        return ['ok' => false, 'error' => 'Too many attempts. Try again later.'];
    }
    if (function_exists('identity_table_ready') && identity_table_ready()) {
        if (!step_up_recent()) {
            return [
                'ok' => false,
                'error' => 'Confirm it\'s you with a passkey or linked sign-in first.',
                'need_step_up' => true,
            ];
        }
    } else {
        $code = totp_sanitize_code($totpCode ?? '');
        if (strlen($code) !== 6 || !totp_verify_for_user($userId, $code)) {
            rate_limit_hit('swap_reveal', 'user_' . $userId . '_swap_' . $swapId, 900);
            return ['ok' => false, 'error' => 'Invalid authenticator code.'];
        }
    }

    $swap = messenger_swap_for_match($matchId);
    if (!$swap || (int) $swap['id'] !== $swapId) {
        return ['ok' => false, 'error' => 'Username share not found.'];
    }
    if (!messenger_swap_is_visible($swap)) {
        return ['ok' => false, 'error' => 'This username share is no longer available.'];
    }
    $partnerEntries = messenger_swap_partner_entries($swapId, $userId);
    if ($partnerEntries === []) {
        return ['ok' => false, 'error' => 'Your match hasn\'t shared a username yet.'];
    }

    $handles = messenger_swap_handles_from_entries($partnerEntries);
    if ($handles === []) {
        return ['ok' => false, 'error' => 'Could not read username.'];
    }

    totp_grant_swap_reveal($swapId);
    messenger_swap_record_viewer_first_reveal($swapId, $userId);

    $partnerUserId = (int) ($partnerEntries[0]['user_id'] ?? 0);
    $pastUsernames = $partnerUserId > 0
        ? messenger_swap_partner_past_usernames_flat($swapId, $partnerUserId, $userId)
        : [];

    $first = $handles[0];
    return [
        'ok' => true,
        'handles' => $handles,
        'platform' => $first['platform'],
        'username' => $first['username'],
        'link' => $first['link'],
        'qr_target' => $first['qr_target'],
        'visible_until' => (string) ($swap['visible_until'] ?? ''),
        'past_usernames' => $pastUsernames,
    ];
}
