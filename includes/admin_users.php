<?php
declare(strict_types=1);

function reports_table_exists(): bool
{
    return db_table_columns('reports') !== [];
}

function reports_has_status_column(): bool
{
    return reports_table_exists() && db_column_exists('reports', 'status');
}

function admin_open_reports_sql(string $alias = 'r'): string
{
    if (!reports_table_exists()) {
        return '1=0';
    }
    if (reports_has_status_column()) {
        return "{$alias}.status = 'open'";
    }
    return '1=1';
}

function admin_open_reports_count_sql(string $reportedAlias = 'u'): string
{
    if (!reports_table_exists()) {
        return '0';
    }
    if (reports_has_status_column()) {
        return "(SELECT COUNT(*) FROM reports r WHERE r.reported_id = {$reportedAlias}.id AND r.status = 'open')";
    }
    return "(SELECT COUNT(*) FROM reports r WHERE r.reported_id = {$reportedAlias}.id)";
}

function admin_fetch_user(int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT id, username, age, suburb, gender, looking_for,
                profile_tier, is_admin, created_at, last_active, deleted_at
         FROM users WHERE id = ?'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function admin_can_suspend(int $adminId, int $targetId): bool
{
    if ($adminId === $targetId) {
        return false;
    }
    $stmt = db()->prepare('SELECT is_admin, deleted_at FROM users WHERE id = ?');
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();
    if (!$target || $target['deleted_at'] !== null) {
        return false;
    }
    return !(int) $target['is_admin'];
}

function admin_user_counts(int $userId): array
{
    $pdo = db();

    $reportsReceivedCount = 0;
    $reportsFiledCount = 0;
    $openReportsCount = 0;
    if (reports_table_exists()) {
        $reportsReceived = $pdo->prepare('SELECT COUNT(*) FROM reports WHERE reported_id = ?');
        $reportsReceived->execute([$userId]);
        $reportsReceivedCount = (int) $reportsReceived->fetchColumn();

        $reportsFiled = $pdo->prepare('SELECT COUNT(*) FROM reports WHERE reporter_id = ?');
        $reportsFiled->execute([$userId]);
        $reportsFiledCount = (int) $reportsFiled->fetchColumn();

        $openReports = $pdo->prepare(
            reports_has_status_column()
                ? "SELECT COUNT(*) FROM reports WHERE reported_id = ? AND status = 'open'"
                : 'SELECT COUNT(*) FROM reports WHERE reported_id = ?'
        );
        $openReports->execute([$userId]);
        $openReportsCount = (int) $openReports->fetchColumn();
    }

    $blocksReceived = $pdo->prepare('SELECT COUNT(*) FROM blocks WHERE blocked_id = ?');
    $blocksReceived->execute([$userId]);

    $blocksFiled = $pdo->prepare('SELECT COUNT(*) FROM blocks WHERE blocker_id = ?');
    $blocksFiled->execute([$userId]);

    $matchCount = $pdo->prepare('SELECT COUNT(*) FROM matches WHERE user_a_id = ? OR user_b_id = ?');
    $matchCount->execute([$userId, $userId]);

    $pendingSwaps = 0;
    if (db_table_columns('messenger_swaps') !== []) {
        $pendingSwapsStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM messenger_swaps ms
             JOIN matches ma ON ma.id = ms.match_id
             WHERE ms.status = 'pending' AND ms.accepted_at IS NULL
             AND (ma.user_a_id = ? OR ma.user_b_id = ?)"
        );
        $pendingSwapsStmt->execute([$userId, $userId]);
        $pendingSwaps = (int) $pendingSwapsStmt->fetchColumn();
    }

    return [
        'reports_received' => $reportsReceivedCount,
        'reports_filed' => $reportsFiledCount,
        'open_reports' => $openReportsCount,
        'blocks_received' => (int) $blocksReceived->fetchColumn(),
        'blocks_filed' => (int) $blocksFiled->fetchColumn(),
        'match_count' => (int) $matchCount->fetchColumn(),
        'pending_swaps' => $pendingSwaps,
    ];
}

function dismiss_report(int $adminId, int $reportId): bool
{
    if (reports_has_status_column()) {
        $stmt = db()->prepare("SELECT id FROM reports WHERE id = ? AND status = 'open'");
        $stmt->execute([$reportId]);
        if (!$stmt->fetch()) {
            return false;
        }
        db()->prepare(
            "UPDATE reports SET status = 'dismissed', reviewed_at = NOW(), reviewed_by = ? WHERE id = ?"
        )->execute([$adminId, $reportId]);
    } else {
        $stmt = db()->prepare('SELECT id FROM reports WHERE id = ?');
        $stmt->execute([$reportId]);
        if (!$stmt->fetch()) {
            return false;
        }
        db()->prepare('DELETE FROM reports WHERE id = ?')->execute([$reportId]);
    }
    audit_log($adminId, 'report_dismiss', 'report', $reportId);
    return true;
}

function suspend_user(int $adminId, int $targetId): bool
{
    if (!admin_can_suspend($adminId, $targetId)) {
        return false;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (reports_has_status_column()) {
            $pdo->prepare(
                "UPDATE reports SET status = 'dismissed', reviewed_at = NOW(), reviewed_by = ?
                 WHERE reported_id = ? AND status = 'open'"
            )->execute([$adminId, $targetId]);
        }
        delete_user_data($targetId);
        bump_session_version($targetId);
        $pdo->prepare('UPDATE users SET username = ?, deleted_at = NOW() WHERE id = ?')
            ->execute(['deleted_' . $targetId, $targetId]);
        audit_log($adminId, 'user_suspend', 'user', $targetId);
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        return false;
    }
}

function admin_reports_filter_sql(string $status): array
{
    if (!reports_has_status_column()) {
        return $status === 'dismissed' ? ['0=1', []] : ['1=1', []];
    }
    if ($status === 'open') {
        return ["r.status = 'open'", []];
    }
    if ($status === 'dismissed') {
        return ["r.status = 'dismissed'", []];
    }
    return ['1=1', []];
}

function admin_dashboard_stats(): array
{
    $stats = [
        'users' => 0,
        'directory_visible' => 0,
        'incomplete_profile' => 0,
        'suspended' => 0,
        'matches' => 0,
        'pending_swaps' => 0,
        'reports' => 0,
        'error' => null,
    ];
    try {
        $pdo = db();
        $stats['users'] = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn();
        $stats['suspended'] = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NOT NULL')->fetchColumn();
        if (db_column_exists('users', 'profile_tier')) {
            $stats['directory_visible'] = (int) $pdo->query(
                'SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND profile_tier >= 1 AND suburb != ""'
                . sql_exclude_admin_users('')
            )->fetchColumn();
            $stats['incomplete_profile'] = (int) $pdo->query(
                'SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND profile_tier < 1'
            )->fetchColumn();
        } else {
            $stats['directory_visible'] = (int) $pdo->query(
                'SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND suburb != ""'
            )->fetchColumn();
        }
        $stats['matches'] = (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
        if (db_table_columns('messenger_swaps') !== []) {
            $stats['pending_swaps'] = (int) $pdo->query(
                "SELECT COUNT(*) FROM messenger_swaps WHERE status = 'pending' AND accepted_at IS NULL"
            )->fetchColumn();
        }
        if (reports_table_exists()) {
            $stats['reports'] = reports_has_status_column()
                ? (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn()
                : (int) $pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
        }
    } catch (Throwable $e) {
        $stats['error'] = 'Could not load dashboard stats. Check database migrations.';
    }
    return $stats;
}
