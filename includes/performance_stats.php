<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/profile_storage.php';

/** Same pool as directory.php (blocks are viewer-specific; this is an upper bound). */
function performance_directory_eligible_count(): int
{
    $sql = 'SELECT COUNT(*) FROM users u
        WHERE u.deleted_at IS NULL
        AND u.suburb != ""
        AND u.username IS NOT NULL AND u.username != ""
        AND u.profile_tier >= 1
        AND u.last_active > DATE_SUB(NOW(), INTERVAL ? DAY)'
        . sql_exclude_admin_users('u');
    $stmt = db()->prepare($sql);
    $stmt->execute([INACTIVE_HIDE_DAYS]);
    return (int) $stmt->fetchColumn();
}

/** @return list<int> */
function performance_directory_eligible_ids(): array
{
    $sql = 'SELECT u.id FROM users u
        WHERE u.deleted_at IS NULL
        AND u.suburb != ""
        AND u.username IS NOT NULL AND u.username != ""
        AND u.profile_tier >= 1
        AND u.last_active > DATE_SUB(NOW(), INTERVAL ? DAY)'
        . sql_exclude_admin_users('u');
    $stmt = db()->prepare($sql);
    $stmt->execute([INACTIVE_HIDE_DAYS]);
    return array_map(static fn (array $row): int => (int) $row['id'], $stmt->fetchAll());
}

/**
 * @return array{
 *   metrics: array<string, mixed>,
 *   warnings: list<array{level:string, title:string, message:string}>,
 *   page_ms: float
 * }
 */
function performance_stats_collect(): array
{
    $started = microtime(true);
    $bulkCap = 500;
    $metrics = [
        'directory_eligible' => 0,
        'users_active' => 0,
        'users_deleted' => 0,
        'matches_total' => 0,
        'pending_requests' => 0,
        'profile_value_rows' => 0,
        'rate_limits_rows' => 0,
        'rate_limits_expired' => 0,
        'directory_query_ms' => null,
        'profile_bulk_ms' => null,
        'profile_bulk_skipped' => false,
        'est_directory_queries' => 3,
        'directory_page_size' => DIRECTORY_PAGE_SIZE,
        'inactive_hide_days' => INACTIVE_HIDE_DAYS,
        'session_handler' => ini_get('session.save_handler') ?: 'unknown',
        'php_memory_limit' => ini_get('memory_limit') ?: 'unknown',
    ];
    $warnings = [];

    try {
        $pdo = db();
        $metrics['users_active'] = (int) $pdo->query(
            'SELECT COUNT(*) FROM users WHERE deleted_at IS NULL'
        )->fetchColumn();
        $metrics['users_deleted'] = (int) $pdo->query(
            'SELECT COUNT(*) FROM users WHERE deleted_at IS NOT NULL'
        )->fetchColumn();
        $metrics['matches_total'] = (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
        if (db_table_columns('match_requests') !== []) {
            $metrics['pending_requests'] = (int) $pdo->query(
                "SELECT COUNT(*) FROM match_requests WHERE status = 'pending'"
            )->fetchColumn();
        }
        if (profile_table_exists('user_profile_values')) {
            $metrics['profile_value_rows'] = (int) $pdo->query(
                'SELECT COUNT(*) FROM user_profile_values'
            )->fetchColumn();
        }
        if (db_table_columns('rate_limits') !== []) {
            $metrics['rate_limits_rows'] = (int) $pdo->query(
                'SELECT COUNT(*) FROM rate_limits'
            )->fetchColumn();
            $metrics['rate_limits_expired'] = (int) $pdo->query(
                'SELECT COUNT(*) FROM rate_limits WHERE expires_at < NOW()'
            )->fetchColumn();
        }

        $t0 = microtime(true);
        $metrics['directory_eligible'] = performance_directory_eligible_count();
        $metrics['directory_query_ms'] = round((microtime(true) - $t0) * 1000, 2);

        if ($metrics['directory_eligible'] > 0 && $metrics['directory_eligible'] <= $bulkCap) {
            $ids = performance_directory_eligible_ids();
            $t1 = microtime(true);
            profile_load_self_values_bulk($ids);
            $metrics['profile_bulk_ms'] = round((microtime(true) - $t1) * 1000, 2);
        } elseif ($metrics['directory_eligible'] > $bulkCap) {
            $metrics['profile_bulk_skipped'] = true;
        }
    } catch (Throwable $e) {
        $warnings[] = [
            'level' => 'critical',
            'title' => 'Could not load metrics',
            'message' => 'Database error while collecting stats. Check migrations and error logs.',
        ];
    }

    $eligible = (int) $metrics['directory_eligible'];
    if ($eligible < 300) {
        $warnings[] = [
            'level' => 'ok',
            'title' => 'Directory scale: comfortable',
            'message' => 'Under ~300 directory-eligible members, current architecture (bulk profile load + PHP hard rules) is usually fine on shared hosting.',
        ];
    } elseif ($eligible < 800) {
        $warnings[] = [
            'level' => 'warn',
            'title' => 'Directory scale: watch load times',
            'message' => 'Between ~300 and ~800 eligible members, monitor Directory page speed (especially “Nearest” sort). Consider SQL pre-filters for age, gender, and distance if p95 exceeds ~2–3 seconds.',
        ];
    } elseif ($eligible < 2000) {
        $warnings[] = [
            'level' => 'warn',
            'title' => 'Directory scale: plan optimizations',
            'message' => 'Between ~800 and ~2,000 eligible members, plan to paginate in SQL, narrow candidates before PHP hard rules, and reduce work per request. Peak concurrent Directory views matter as much as headcount.',
        ];
    } else {
        $warnings[] = [
            'level' => 'critical',
            'title' => 'Directory scale: structural changes needed',
            'message' => 'Over ~2,000 directory-eligible members, full-pool PHP filtering will likely cause slow pages or timeouts. Invest in precomputed eligibility, SQL pagination, and/or caching (e.g. Redis) before heavy growth.',
        ];
    }

    if ($metrics['profile_bulk_ms'] !== null) {
        $totalMs = (float) $metrics['directory_query_ms'] + (float) $metrics['profile_bulk_ms'];
        if ($totalMs > 2000) {
            $warnings[] = [
                'level' => 'critical',
                'title' => 'Slow Directory data path',
                'message' => sprintf(
                    'Probe timed list + bulk profile load at ~%.0f ms. Users may see multi-second Directory loads under concurrency.',
                    $totalMs
                ),
            ];
        } elseif ($totalMs > 800) {
            $warnings[] = [
                'level' => 'warn',
                'title' => 'Directory data path getting heavy',
                'message' => sprintf(
                    'Probe timed list + bulk profile load at ~%.0f ms. Optimise before the next growth spike.',
                    $totalMs
                ),
            ];
        }
    }

    if (!empty($metrics['profile_bulk_skipped'])) {
        $warnings[] = [
            'level' => 'info',
            'title' => 'Bulk profile probe skipped',
            'message' => sprintf(
                'Eligible pool is over %d members; this page avoids a full bulk profile load to stay lightweight. Rely on counts and query timing.',
                $bulkCap
            ),
        ];
    }

    $expired = (int) $metrics['rate_limits_expired'];
    $rateRows = (int) $metrics['rate_limits_rows'];
    if ($rateRows > 50000 || ($rateRows > 0 && $expired > $rateRows * 0.5)) {
        $warnings[] = [
            'level' => 'warn',
            'title' => 'Rate limit table bloat',
            'message' => 'Many rows in `rate_limits` (especially expired). Cleanup runs probabilistically; consider a weekly cron: DELETE FROM rate_limits WHERE expires_at < NOW().',
        ];
    }

    if (defined('OAUTH_CALLBACK_DEBUG') && OAUTH_CALLBACK_DEBUG) {
        $warnings[] = [
            'level' => 'critical',
            'title' => 'OAuth debug enabled',
            'message' => 'OAUTH_CALLBACK_DEBUG is on in config — disable on production (noise, possible information leakage).',
        ];
    }

    if (is_file(dirname(__DIR__) . '/promote_admin.php') || is_file(dirname(__DIR__) . '/admin_link_recovery.php')) {
        $warnings[] = [
            'level' => 'warn',
            'title' => 'One-time admin scripts still in web root',
            'message' => 'Remove promote_admin.php and admin_link_recovery.php from the server after use.',
        ];
    }

    $avgValues = $eligible > 0
        ? round((int) $metrics['profile_value_rows'] / $eligible, 1)
        : 0.0;
    $metrics['avg_profile_values_per_eligible'] = $avgValues;
    if ($avgValues > 80) {
        $warnings[] = [
            'level' => 'info',
            'title' => 'Large profiles on average',
            'message' => 'Many profile value rows per member increases bulk load size. Keep catalog fields lean where possible.',
        ];
    }

    $metrics['generated_at'] = date('Y-m-d H:i:s');

    return [
        'metrics' => $metrics,
        'warnings' => $warnings,
        'page_ms' => round((microtime(true) - $started) * 1000, 2),
    ];
}

function performance_warning_alert_class(string $level): string
{
    return match ($level) {
        'critical' => 'alert-error',
        'warn' => 'alert-warning',
        'ok' => 'alert-success',
        default => 'alert-info',
    };
}
