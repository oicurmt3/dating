<?php
declare(strict_types=1);

function activity_ack_column_exists(): bool
{
    static $exists = null;
    if ($exists === null) {
        $exists = db_column_exists('users', 'activity_ack_at');
    }
    return $exists;
}

function &activity_ack_cache(): array
{
    static $cache = [];
    return $cache;
}

function activity_ack_clear_cache(int $userId): void
{
    $cache = &activity_ack_cache();
    unset($cache[$userId]);
}

function activity_ack_now(): string
{
    $row = db()->query('SELECT NOW() AS n')->fetch();
    return (string) ($row['n'] ?? date('Y-m-d H:i:s'));
}

function activity_ack_pick_latest(?string ...$candidates): ?string
{
    $best = null;
    foreach ($candidates as $candidate) {
        if ($candidate === null || $candidate === '') {
            continue;
        }
        if ($best === null || $candidate > $best) {
            $best = $candidate;
        }
    }

    return $best;
}

function activity_ack_cookie_name(): string
{
    return 'sg_date_act_ack';
}

function activity_ack_read_cookie(int $userId): ?string
{
    if ($userId <= 0) {
        return null;
    }

    $raw = (string) ($_COOKIE[activity_ack_cookie_name()] ?? '');
    $parts = explode('|', $raw, 3);
    if (count($parts) !== 3) {
        return null;
    }

    [$cookieUserId, $timestamp, $signature] = $parts;
    if ((int) $cookieUserId !== $userId || $timestamp === '') {
        return null;
    }

    $expected = hash_hmac('sha256', $cookieUserId . '|' . $timestamp, RECOVERY_HMAC_SECRET);
    if (!hash_equals($expected, $signature)) {
        return null;
    }

    return $timestamp;
}

function activity_ack_write_cookie(int $userId, string $timestamp): void
{
    if ($userId <= 0 || $timestamp === '' || headers_sent()) {
        return;
    }

    $signature = hash_hmac('sha256', (string) $userId . '|' . $timestamp, RECOVERY_HMAC_SECRET);
    $value = $userId . '|' . $timestamp . '|' . $signature;
    setcookie(activity_ack_cookie_name(), $value, [
        'expires' => time() + 365 * 24 * 3600,
        'path' => APP_PATH . '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $_COOKIE[activity_ack_cookie_name()] = $value;
}

function activity_ack_hydrate_session(int $userId): void
{
    if ($userId <= 0 || isset($_SESSION['activity_ack_at'])) {
        return;
    }

    $dbAck = null;
    if (activity_ack_column_exists()) {
        $stmt = db()->prepare('SELECT activity_ack_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $val = $stmt->fetchColumn();
        if ($val !== false && $val !== null && $val !== '') {
            $dbAck = (string) $val;
        }
    }

    $cookieAck = activity_ack_read_cookie($userId);
    $merged = activity_ack_pick_latest($dbAck, $cookieAck);
    if ($merged !== null) {
        $_SESSION['activity_ack_at'] = $merged;
        activity_ack_clear_cache($userId);
    }
}

function activity_ack_at_for_user(int $userId): ?string
{
    activity_ack_hydrate_session($userId);

    $sessionAck = isset($_SESSION['activity_ack_at']) ? (string) $_SESSION['activity_ack_at'] : null;
    $cookieAck = activity_ack_read_cookie($userId);

    if (!activity_ack_column_exists()) {
        return activity_ack_pick_latest($sessionAck, $cookieAck);
    }

    $cache = &activity_ack_cache();
    if (!array_key_exists($userId, $cache)) {
        $stmt = db()->prepare('SELECT activity_ack_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $val = $stmt->fetchColumn();
        $dbAck = ($val !== false && $val !== null && $val !== '') ? (string) $val : null;
        $cache[$userId] = activity_ack_pick_latest($sessionAck, $dbAck, $cookieAck);
    }

    return $cache[$userId];
}

function activity_banner_acknowledge(int $userId): void
{
    $now = activity_ack_now();
    $existing = activity_ack_at_for_user($userId);
    $ackAt = activity_ack_pick_latest($existing, $now) ?? $now;

    $_SESSION['activity_ack_at'] = $ackAt;

    if (activity_ack_column_exists()) {
        db()->prepare('UPDATE users SET activity_ack_at = ? WHERE id = ?')->execute([$ackAt, $userId]);
    }

    activity_ack_write_cookie($userId, $ackAt);
    activity_ack_clear_cache($userId);
}

function activity_banner_dismiss_response(): void
{
    if (is_activity_banner_dismiss_request()) {
        http_response_code(204);
        exit;
    }
}

function is_activity_banner_dismiss_request(): bool
{
    $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    if ($requestedWith === 'xmlhttprequest') {
        return true;
    }

    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    return str_contains($accept, 'application/json');
}

function activity_banner_maybe_ack_on_leave(): void
{
    if (!is_logged_in() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }

    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $skipScripts = ['directory.php', 'index.php', 'logout.php', 'register.php', 'recover.php', 'profile_setup.php'];
    if (in_array($script, $skipScripts, true)) {
        return;
    }
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/')) {
        return;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return;
    }

    activity_banner_acknowledge($userId);
}

function user_activity_counts(int $userId, ?string $since = null): array
{
    static $resultCache = [];
    $sinceProvided = $since !== null;
    if ($since === null) {
        $since = activity_ack_at_for_user($userId);
    }
    $cacheKey = $userId . '|' . ($since ?? '') . '|' . ($sinceProvided ? '1' : '0');
    if (isset($resultCache[$cacheKey])) {
        return $resultCache[$cacheKey];
    }

    $incomingSql = "SELECT COUNT(*) FROM match_requests mr
         JOIN users u ON u.id = mr.requester_id
         WHERE mr.target_id = ? AND mr.status = 'pending' AND u.deleted_at IS NULL"
        . sql_exclude_admin_users('u');
    $incomingParams = [$userId];
    if ($since !== null) {
        $incomingSql .= ' AND mr.created_at > ?';
        $incomingParams[] = $since;
    }
    $stmt = db()->prepare($incomingSql);
    $stmt->execute($incomingParams);
    $incoming = (int) $stmt->fetchColumn();

    $matchesSql = 'SELECT COUNT(*) FROM matches WHERE (user_a_id = ? OR user_b_id = ?)';
    $matchesParams = [$userId, $userId];
    if ($since !== null) {
        $matchesSql .= ' AND created_at > ?';
        $matchesParams[] = $since;
    }
    $stmt = db()->prepare($matchesSql);
    $stmt->execute($matchesParams);
    $matches = (int) $stmt->fetchColumn();

    $messagesWaiting = 0;
    $swapPending = 0;
    $swapAction = 0;
    $swapOpen = 0;
    $swapOpenPartner = '';
    $swapOpenMatchId = 0;
    $swapOpenKind = '';

    if (messenger_swap_table_exists()) {
        $pendingSql = "SELECT COUNT(*) FROM messenger_swaps ms
            JOIN matches m ON m.id = ms.match_id
            WHERE ms.status = 'pending' AND ms.accepted_at IS NULL
              AND ms.requested_by != ?
              AND (m.user_a_id = ? OR m.user_b_id = ?)";
        $pendingParams = [$userId, $userId, $userId];
        if ($since !== null) {
            $pendingSql .= ' AND ms.created_at > ?';
            $pendingParams[] = $since;
        }
        $stmt = db()->prepare($pendingSql);
        $stmt->execute($pendingParams);
        $swapPending = (int) $stmt->fetchColumn();

        $stmt = db()->prepare(
            'SELECT ms.id AS swap_id, ms.match_id, ms.status, ms.visible_until, ms.accepted_at,
                    CASE WHEN m.user_a_id = ? THEN ub.username ELSE ua.username END AS partner_name
             FROM messenger_swaps ms
             JOIN matches m ON m.id = ms.match_id
             JOIN users ua ON ua.id = m.user_a_id
             JOIN users ub ON ub.id = m.user_b_id
             WHERE ms.status IN (\'pending\', \'active\')
               AND ms.accepted_at IS NOT NULL
               AND (m.user_a_id = ? OR m.user_b_id = ?)'
        );
        $stmt->execute([$userId, $userId, $userId]);
        $swapRows = $stmt->fetchAll();
        if ($swapRows !== [] && function_exists('messenger_swap_entries_prefetch')) {
            messenger_swap_entries_prefetch(array_map(
                static fn (array $row): int => (int) $row['swap_id'],
                $swapRows
            ));
        }
        foreach ($swapRows as $row) {
            $swapId = (int) $row['swap_id'];
            $matchId = (int) $row['match_id'];
            $userSubmitted = messenger_swap_user_has_submitted($swapId, $userId);
            $partnerSubmitted = messenger_swap_partner_has_submitted($swapId, $userId);
            $visible = ($row['status'] === 'active') && messenger_swap_is_visible($row);

            // One-way share: a username waiting to be revealed comes before sharing your own,
            // and once theirs is available, sharing yours back is optional — never a pending action.
            if ($partnerSubmitted && $visible) {
                if (!totp_swap_reveal_granted($swapId)) {
                    // Shares have no end time now, so notify from acceptance onward.
                    if ($since === null || ($row['accepted_at'] ?? '') > $since) {
                        $swapAction++;
                        $swapOpen = 1;
                        $swapOpenPartner = (string) $row['partner_name'];
                        $swapOpenMatchId = $matchId;
                        $swapOpenKind = 'reveal';
                    }
                    break;
                }
                continue;
            }
            if (!$userSubmitted) {
                if ($since === null || ($row['accepted_at'] ?? '') > $since) {
                    $swapAction++;
                    $swapOpen = 1;
                    $swapOpenPartner = (string) $row['partner_name'];
                    $swapOpenMatchId = $matchId;
                    $swapOpenKind = 'share';
                }
                break;
            }
        }
    }

    $resultCache[$cacheKey] = [
        'incoming_requests' => $incoming,
        'matches' => $matches,
        'messages_waiting' => $messagesWaiting,
        'swap_pending' => $swapPending,
        'swap_action' => $swapAction,
        'swap_open' => $swapOpen,
        'swap_open_partner' => $swapOpenPartner,
        'swap_open_match_id' => $swapOpenMatchId,
        'swap_open_kind' => $swapOpenKind,
    ];
    return $resultCache[$cacheKey];
}

function activity_banner_visible(array $counts): bool
{
    return $counts['incoming_requests'] > 0
        || $counts['matches'] > 0
        || ($counts['swap_pending'] ?? 0) > 0
        || ($counts['swap_action'] ?? 0) > 0
        || $counts['swap_open'] > 0;
}

function render_activity_banner(array $user, array $counts): void
{
    if (!activity_banner_visible($counts)) {
        return;
    }

    $parts = [];
    if ($counts['swap_open'] > 0 && $counts['swap_open_match_id'] > 0 && $counts['swap_open_partner'] !== '') {
        $openLabel = ($counts['swap_open_kind'] ?? '') === 'reveal'
            ? 'Username ready to reveal from ' . $counts['swap_open_partner']
            : 'Share your username with ' . $counts['swap_open_partner'];
        $parts[] = '<a href="' . e(APP_PATH) . '/matches.php?tab=matches#match-' . (int) $counts['swap_open_match_id'] . '"><strong>' . e($openLabel) . '</strong></a>';
    } elseif (($counts['swap_pending'] ?? 0) > 0) {
        $parts[] = '<a href="' . e(APP_PATH) . '/matches.php?tab=matches"><strong>Usernames waiting</strong></a>';
    }
    if ($counts['incoming_requests'] > 0) {
        $n = (int) $counts['incoming_requests'];
        $requestsUrl = e(APP_PATH) . '/matches.php?tab=requests';
        $parts[] = '<a href="' . $requestsUrl . '">' . $n . ' request' . ($n === 1 ? '' : 's') . '</a>'
            . ' - <a href="' . $requestsUrl . '">Go see them!</a>';
    }
    if ($counts['matches'] > 0) {
        $n = (int) $counts['matches'];
        $parts[] = '<a href="' . e(APP_PATH) . '/matches.php?tab=matches">' . $n . ' new match' . ($n === 1 ? '' : 'es') . '</a>';
    }
    if ($parts === []) {
        return;
    }
    ?>
    <div class="activity-banner alert alert-info" id="activity-banner">
        <div class="activity-banner-text"><?= implode(' · ', $parts) ?></div>
        <form method="post" action="<?= e(APP_PATH) ?>/directory.php" class="activity-banner-dismiss" id="activity-banner-dismiss">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="dismiss_activity_banner">
            <button type="submit" class="activity-banner-close" id="activity-banner-close" aria-label="Dismiss notification">×</button>
        </form>
    </div>
    <?php
}
