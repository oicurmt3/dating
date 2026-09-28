<?php
declare(strict_types=1);

function reports_match_id_column_exists(): bool
{
    return db_table_columns('reports') !== [] && db_column_exists('reports', 'match_id');
}

function report_submit(int $reporterId, int $reportedId, string $reason, ?int $matchId = null): bool
{
    if ($reporterId < 1 || $reportedId < 1 || $reporterId === $reportedId) {
        return false;
    }
    if (!report_reason_valid($reason)) {
        $reason = 'other';
    }
    if ($matchId !== null && $matchId > 0 && !user_in_match($reporterId, $matchId)) {
        $matchId = null;
    }
    if (!rate_limit_check('report', 'user_' . $reporterId, 10, 3600)) {
        return false;
    }
    if (reports_match_id_column_exists()) {
        db()->prepare('INSERT INTO reports (reporter_id, reported_id, match_id, reason) VALUES (?, ?, ?, ?)')
            ->execute([$reporterId, $reportedId, $matchId, $reason]);
    } else {
        db()->prepare('INSERT INTO reports (reporter_id, reported_id, reason) VALUES (?, ?, ?)')
            ->execute([$reporterId, $reportedId, $reason]);
    }
    rate_limit_hit('report', 'user_' . $reporterId, 3600);

    return true;
}
