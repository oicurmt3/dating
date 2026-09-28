<?php
declare(strict_types=1);

function messenger_swap_history_table_exists(): bool
{
    return db_table_columns('messenger_swap_entry_history') !== [];
}

function messenger_swap_viewer_reveal_table_exists(): bool
{
    return db_table_columns('messenger_swap_viewer_reveals') !== [];
}

function messenger_swap_record_viewer_first_reveal(int $swapId, int $viewerUserId): void
{
    if (!messenger_swap_viewer_reveal_table_exists() || $swapId < 1 || $viewerUserId < 1) {
        return;
    }
    db()->prepare(
        'INSERT INTO messenger_swap_viewer_reveals (swap_id, viewer_user_id, first_revealed_at)
         VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE first_revealed_at = first_revealed_at'
    )->execute([$swapId, $viewerUserId]);
}

function messenger_swap_viewer_first_revealed_at(int $swapId, int $viewerUserId): ?string
{
    if (!messenger_swap_viewer_reveal_table_exists() || $swapId < 1 || $viewerUserId < 1) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT first_revealed_at FROM messenger_swap_viewer_reveals
         WHERE swap_id = ? AND viewer_user_id = ? LIMIT 1'
    );
    $stmt->execute([$swapId, $viewerUserId]);
    $at = $stmt->fetchColumn();

    return $at !== false && $at !== null && $at !== '' ? (string) $at : null;
}

function messenger_swap_archive_user_entries_before_replace(int $swapId, int $userId): void
{
    if (!messenger_swap_history_table_exists() || $swapId < 1 || $userId < 1) {
        return;
    }
    $entries = messenger_swap_entries_for_user($swapId, $userId);
    if ($entries === []) {
        return;
    }
    $pdo = db();
    foreach ($entries as $entry) {
        $pdo->prepare(
            'INSERT INTO messenger_swap_entry_history (swap_id, user_id, platform, value_encrypted, value_iv, value_tag)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $swapId,
            $userId,
            $entry['platform'],
            $entry['value_encrypted'],
            $entry['value_iv'],
            $entry['value_tag'],
        ]);
    }
}

/** @return list<array{superseded_at:string,handles:list<array>}> */
function messenger_swap_partner_history_groups(int $swapId, int $partnerUserId): array
{
    if (!messenger_swap_history_table_exists() || $swapId < 1 || $partnerUserId < 1) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT * FROM messenger_swap_entry_history
         WHERE swap_id = ? AND user_id = ?
         ORDER BY superseded_at DESC, platform ASC'
    );
    $stmt->execute([$swapId, $partnerUserId]);
    $rows = $stmt->fetchAll();
    if ($rows === []) {
        return [];
    }
    $groups = [];
    foreach ($rows as $row) {
        $at = (string) $row['superseded_at'];
        if (!isset($groups[$at])) {
            $groups[$at] = ['superseded_at' => $at, 'handles' => []];
        }
        $decoded = messenger_swap_decode_entry($row);
        $username = trim((string) ($decoded['username'] ?? ''));
        if ($username === '') {
            continue;
        }
        $groups[$at]['handles'][] = [
            'platform' => (string) $row['platform'],
            'username' => $username,
            'link' => $decoded['link'] ?? null,
        ];
    }
    return array_values(array_filter($groups, static fn (array $g): bool => $g['handles'] !== []));
}

/** @return list<string> Unique superseded partner usernames, oldest first (only batches superseded after viewer's first reveal). */
function messenger_swap_partner_past_usernames_flat(int $swapId, int $partnerUserId, int $viewerUserId): array
{
    $groups = messenger_swap_partner_history_groups($swapId, $partnerUserId);
    if ($groups === []) {
        return [];
    }

    $tracking = messenger_swap_viewer_reveal_table_exists();
    $firstRevealedAt = $tracking ? messenger_swap_viewer_first_revealed_at($swapId, $viewerUserId) : null;
    if ($tracking && $firstRevealedAt === null) {
        return [];
    }

    $seen = [];
    $out = [];
    foreach (array_reverse($groups) as $group) {
        if ($tracking && $firstRevealedAt !== null) {
            $supersededAt = (string) $group['superseded_at'];
            if ($supersededAt <= $firstRevealedAt) {
                continue;
            }
        }
        foreach ($group['handles'] as $handle) {
            $username = trim((string) ($handle['username'] ?? ''));
            if ($username === '' || isset($seen[$username])) {
                continue;
            }
            $seen[$username] = true;
            $out[] = $username;
        }
    }

    return $out;
}

function messenger_swap_user_can_update(int $swapId, int $userId, ?array $swap): bool
{
    if ($swapId < 1 || !$swap || $swap['accepted_at'] === null) {
        return false;
    }
    if (!in_array($swap['status'], ['pending', 'active'], true)) {
        return false;
    }
    if (!messenger_swap_user_has_submitted($swapId, $userId)) {
        return false;
    }
    if (($swap['status'] ?? '') === 'active') {
        return messenger_swap_is_visible($swap);
    }

    return true;
}
