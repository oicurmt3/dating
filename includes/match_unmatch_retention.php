<?php
declare(strict_types=1);

function match_unmatch_retention_table_exists(): bool
{
    return db_table_columns('match_unmatch_username_retention') !== [];
}

/** Post-unmatch retention was removed; clear any rows left over from earlier releases. */
function purge_legacy_unmatch_retention(): void
{
    if (!match_unmatch_retention_table_exists()) {
        return;
    }
    db()->exec('DELETE FROM match_unmatch_username_retention');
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

    $pdo = db();
    messenger_swap_delete_for_match($matchId);
    $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$matchId]);
    $pdo->prepare(
        'DELETE FROM match_requests WHERE
         (requester_id = ? AND target_id = ?) OR (requester_id = ? AND target_id = ?)'
    )->execute([$userA, $userB, $userB, $userA]);
}
