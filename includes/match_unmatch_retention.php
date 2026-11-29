<?php
declare(strict_types=1);

function match_unmatch_retention_table_exists(): bool
{
    return db_table_columns('match_unmatch_username_retention') !== [];
}

function purge_expired_unmatch_retention(): void
{
    if (!match_unmatch_retention_table_exists()) {
        return;
    }
    db()->exec('DELETE FROM match_unmatch_username_retention WHERE visible_until < NOW()');
}

/** @return list<array> */
function match_unmatch_retention_entries(int $retentionId): array
{
    if (!match_unmatch_retention_table_exists() || $retentionId < 1) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT * FROM match_unmatch_username_retention_entries WHERE retention_id = ? ORDER BY platform ASC'
    );
    $stmt->execute([$retentionId]);
    return $stmt->fetchAll();
}

/** @return list<array> */
function match_unmatch_retention_active_for_viewer(int $viewerId): array
{
    if (!match_unmatch_retention_table_exists() || $viewerId < 1) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT * FROM match_unmatch_username_retention
         WHERE viewer_user_id = ? AND visible_until > NOW()
         ORDER BY created_at DESC'
    );
    $stmt->execute([$viewerId]);
    return $stmt->fetchAll();
}

function match_unmatch_retention_create_from_swap(int $viewerId, int $unmatcherId, int $swapId): void
{
    if (!match_unmatch_retention_table_exists() || $viewerId < 1 || $unmatcherId < 1 || $swapId < 1) {
        return;
    }
    $entries = messenger_swap_entries_for_user($swapId, $unmatcherId);
    if ($entries === []) {
        return;
    }
    $nameStmt = db()->prepare('SELECT username FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $nameStmt->execute([$unmatcherId]);
    $displayName = (string) ($nameStmt->fetchColumn() ?: 'User');

    $hours = messenger_swap_visible_hours();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO match_unmatch_username_retention (viewer_user_id, unmatcher_user_id, unmatcher_username, visible_until)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR))'
        )->execute([$viewerId, $unmatcherId, $displayName, $hours]);
        $retentionId = (int) $pdo->lastInsertId();
        foreach ($entries as $entry) {
            $pdo->prepare(
                'INSERT INTO match_unmatch_username_retention_entries
                 (retention_id, platform, value_encrypted, value_iv, value_tag)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $retentionId,
                $entry['platform'],
                $entry['value_encrypted'],
                $entry['value_iv'],
                $entry['value_tag'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function match_unmatch_execute(int $unmatcherId, int $matchId): void
{
    if ($matchId < 1 || !user_in_match($unmatcherId, $matchId)) {
        throw new InvalidArgumentException('Match not found.');
    }
    $stmt = db()->prepare('SELECT user_a_id, user_b_id FROM matches WHERE id = ? LIMIT 1');
    $stmt->execute([$matchId]);
    $m = $stmt->fetch();
    if (!$m) {
        throw new InvalidArgumentException('Match not found.');
    }
    $userA = (int) $m['user_a_id'];
    $userB = (int) $m['user_b_id'];
    $partnerId = $unmatcherId === $userA ? $userB : $userA;

    $swap = messenger_swap_for_match($matchId);
    if ($swap && match_unmatch_retention_table_exists() && messenger_swap_is_visible($swap)) {
        $swapId = (int) $swap['id'];
        try {
            // Sharing is one-way: keep the unmatcher's username for the partner only if the
            // partner actually revealed it while the window was open. Without the reveal
            // tracking table we cannot prove they saw it, so nothing is retained.
            $unmatcherShared = messenger_swap_user_has_submitted($swapId, $unmatcherId);
            $partnerRevealed = messenger_swap_viewer_reveal_table_exists()
                && messenger_swap_viewer_first_revealed_at($swapId, $partnerId) !== null;
            if ($unmatcherShared && $partnerRevealed) {
                match_unmatch_retention_create_from_swap($partnerId, $unmatcherId, $swapId);
            }
        } catch (Throwable $e) {
            // Retention is a courtesy — never let it stop the unmatch itself.
            if (function_exists('app_log_error')) {
                app_log_error('Unmatch retention skipped: ' . $e->getMessage(), [
                    'type' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);
            }
        }
    }

    $pdo = db();
    messenger_swap_delete_for_match($matchId);
    $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$matchId]);
    $pdo->prepare(
        'DELETE FROM match_requests WHERE
         (requester_id = ? AND target_id = ?) OR (requester_id = ? AND target_id = ?)'
    )->execute([$userA, $userB, $userB, $userA]);
}
