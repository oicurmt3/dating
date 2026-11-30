<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/match_request_swap.php';

$user = require_profile_complete();
$userId = (int) $user['id'];

$sort = directory_normalize_sort((string) ($_POST['sort'] ?? $_GET['sort'] ?? 'active'));
$filter = directory_normalize_filter((string) ($_POST['filter'] ?? $_GET['filter'] ?? 'none'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $targetId = (int) ($_POST['target_id'] ?? 0);
    $listQuery = directory_list_query($sort, $filter);

    if ($action === 'dismiss_activity_banner') {
        activity_banner_acknowledge($userId);
        http_response_code(204);
        exit;
    } elseif ($action === 'request' && $targetId > 0 && $targetId !== $userId) {
        if (!user_is_matchable_member($user)) {
            flash_set('error', 'Unable to send request.');
        } elseif (!rate_limit_check('request', (string) $userId, REQUEST_RATE_LIMIT, REQUEST_RATE_WINDOW)) {
            flash_set('error', 'Daily request limit reached.');
        } elseif (is_blocked($userId, $targetId)) {
            flash_set('error', 'Unable to send request.');
        } else {
            $targetStmt = db()->prepare(
                'SELECT id, gender, looking_for, is_admin, suburb, profile_tier, deleted_at, last_active
                 FROM users WHERE id = ? AND deleted_at IS NULL'
            );
            $targetStmt->execute([$targetId]);
            $target = $targetStmt->fetch();
            $viewerFull = profile_attach_extras($user);
            $matchPrefs = $viewerFull['match_options'] ?? profile_load_match_option_prefs($userId);
            $targetCandidate = $target ? matching_prepare_candidate($target) : null;
            if (!$target || !user_is_matchable_member($target)
                || $targetCandidate === null
                || !directory_passes_hard_rules($viewerFull, $targetCandidate, $matchPrefs)) {
                flash_set('error', 'Unable to send request.');
            } else {
                $cooldown = db()->prepare(
                    'SELECT 1 FROM match_requests WHERE requester_id = ? AND target_id = ?
                     AND status = ? AND declined_until > NOW()'
                );
                $cooldown->execute([$userId, $targetId, 'declined']);
                if ($cooldown->fetch()) {
                    flash_set('error', 'Unable to send request at this time.');
                } else {
                    [$pairLow, $pairHigh] = canonical_pair($userId, $targetId);
                    $alreadyMatched = db()->prepare('SELECT 1 FROM matches WHERE user_a_id = ? AND user_b_id = ? LIMIT 1');
                    $alreadyMatched->execute([$pairLow, $pairHigh]);
                    if ($alreadyMatched->fetch()) {
                        flash_set('error', 'You are already matched.');
                        redirect('directory.php' . $listQuery);
                    }
                    $existing = db()->prepare(
                        'SELECT status FROM match_requests WHERE requester_id = ? AND target_id = ?'
                    );
                    $existing->execute([$userId, $targetId]);
                    $row = $existing->fetch();
                    if ($row && in_array($row['status'], ['pending', 'accepted'], true)) {
                        flash_set('error', 'Request already exists.');
                    } else {
                        if ($row) {
                            db()->prepare(
                                'UPDATE match_requests SET status=?, declined_until=NULL, created_at=NOW() WHERE requester_id=? AND target_id=?'
                            )->execute(['pending', $userId, $targetId]);
                        } else {
                            db()->prepare(
                                'INSERT INTO match_requests (requester_id, target_id) VALUES (?, ?)'
                            )->execute([$userId, $targetId]);
                        }
                        rate_limit_hit('request', (string) $userId, REQUEST_RATE_WINDOW);
                        $idStmt = db()->prepare(
                            'SELECT id FROM match_requests WHERE requester_id = ? AND target_id = ? LIMIT 1'
                        );
                        $idStmt->execute([$userId, $targetId]);
                        $newRequestId = (int) $idStmt->fetchColumn();
                        if ($newRequestId > 0 && match_request_swap_autostage_from_profile($newRequestId, $userId)) {
                            flash_set('success', 'Request sent. Your messenger username(s) are saved and will be shared when they accept.');
                        } else {
                            flash_set('success', 'Request sent. Add your username(s) on Dashboard → Sent so they are ready when they accept.');
                        }
                    }
                }
            }
        }
        redirect('directory.php' . $listQuery);
    } elseif ($action === 'remove_request' && $targetId > 0 && $targetId !== $userId) {
        if (match_request_remove_pending($userId, $targetId)) {
            flash_set('success', 'Request removed. No usernames were shared.');
        } else {
            flash_set('error', 'No pending request to remove.');
        }
        redirect('directory.php' . $listQuery);
    } elseif ($action === 'block' && $targetId > 0) {
        user_block($userId, $targetId);
        flash_set('success', 'User blocked. Unblock them from Dashboard → Safety.');
        redirect('directory.php' . $listQuery);
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));

$listSql = 'SELECT u.id, u.username, u.age, u.suburb, u.lat, u.lng, u.gender, u.looking_for,
    u.profile_tier, u.pref_age_min, u.pref_age_max, u.pref_distance_km, u.created_at, u.last_active
    FROM users u
    WHERE u.id != ?
    AND u.deleted_at IS NULL
    AND u.suburb != ""
    AND u.username IS NOT NULL AND u.username != ""
    AND u.profile_tier >= 1
    AND u.last_active > DATE_SUB(NOW(), INTERVAL ? DAY)
    ' . sql_exclude_admin_users('u') . '
    AND NOT EXISTS (
        SELECT 1 FROM blocks b
        WHERE (b.blocker_id = u.id AND b.blocked_id = ?)
           OR (b.blocker_id = ? AND b.blocked_id = u.id)
    )
    ORDER BY u.last_active DESC';

$listStmt = db()->prepare($listSql);
$listStmt->execute([$userId, INACTIVE_HIDE_DAYS, $userId, $userId]);
$candidates = $listStmt->fetchAll();

$users = directory_filter_candidates($user, $candidates, $filter);
$users = directory_sort_candidates($users, $sort);

$total = count($users);
$totalPages = max(1, (int) ceil($total / DIRECTORY_PAGE_SIZE));
$offset = ($page - 1) * DIRECTORY_PAGE_SIZE;
$users = array_slice($users, $offset, DIRECTORY_PAGE_SIZE);

$targetIds = array_map(static fn(array $row): int => (int) $row['id'], $users);
$outgoingRequests = directory_outgoing_request_map($userId, $targetIds);
$viewerBlocks = directory_viewer_block_map($userId, $targetIds);
foreach ($users as &$row) {
    $tid = (int) $row['id'];
    $row['outgoing_request_status'] = $outgoingRequests[$tid] ?? null;
    $row['blocked_by_viewer'] = isset($viewerBlocks[$tid]);
}
unset($row);

$listQuery = directory_list_query($sort, $filter);
$pageBase = $listQuery ? $listQuery . '&' : '?';
$activityCounts = user_activity_counts($userId);
$viewerMatchPrefs = $user['match_options'] ?? profile_load_match_option_prefs($userId);
$dealBreakerFilterOn = $filter === 'deal_breaker';
$viewerHasDealBreakers = matching_viewer_has_deal_breaker_prefs($viewerMatchPrefs);

ob_start();
render_activity_banner($user, $activityCounts);
?>
<div class="card">
    <h1>Directory</h1>
    <p class="card-intro">Welcome to Sandgroper Date.</p>
    <div class="directory-sort" role="group" aria-label="Directory list options">
        <div class="directory-sort-group" role="group" aria-label="Sort">
            <a href="<?= e(APP_PATH) ?>/directory.php<?= e(directory_list_query('active', 'none')) ?>"
                class="btn btn-sm <?= !$dealBreakerFilterOn && $sort === 'active' ? 'btn-primary' : 'btn-secondary' ?>"
                aria-label="Active"<?= !$dealBreakerFilterOn && $sort === 'active' ? ' aria-current="true"' : '' ?>>
                <span class="material-symbols-outlined directory-sort-icon" aria-hidden="true">bolt</span>
                <span class="directory-sort-label">Active</span>
            </a>
            <a href="<?= e(APP_PATH) ?>/directory.php<?= e(directory_list_query('new', 'none')) ?>"
                class="btn btn-sm <?= !$dealBreakerFilterOn && $sort === 'new' ? 'btn-primary' : 'btn-secondary' ?>"
                aria-label="New"<?= !$dealBreakerFilterOn && $sort === 'new' ? ' aria-current="true"' : '' ?>>
                <span class="material-symbols-outlined directory-sort-icon" aria-hidden="true">calendar_clock</span>
                <span class="directory-sort-label">New</span>
            </a>
            <a href="<?= e(APP_PATH) ?>/directory.php<?= e(directory_list_query('distance', 'none')) ?>"
                class="btn btn-sm <?= !$dealBreakerFilterOn && $sort === 'distance' ? 'btn-primary' : 'btn-secondary' ?>"
                aria-label="Nearest"<?= !$dealBreakerFilterOn && $sort === 'distance' ? ' aria-current="true"' : '' ?>>
                <span class="material-symbols-outlined directory-sort-icon" aria-hidden="true">near_me</span>
                <span class="directory-sort-label">Nearest</span>
            </a>
        </div>
        <span class="directory-sort-sep" aria-hidden="true"></span>
        <div class="directory-sort-group directory-sort-group--filter" role="group" aria-label="Filter">
            <a href="<?= e(APP_PATH) ?>/directory.php<?= e(directory_list_query($sort, $dealBreakerFilterOn ? 'none' : 'deal_breaker')) ?>"
                class="btn btn-sm directory-sort-deal-breaker<?= $dealBreakerFilterOn ? ' is-active' : '' ?>"
                aria-label="Deal breakers"<?= $dealBreakerFilterOn ? ' aria-current="true"' : '' ?>>
                <span class="material-symbols-outlined directory-sort-icon" aria-hidden="true">no_accounts</span>
                <span class="directory-sort-label">Deal breakers</span>
            </a>
        </div>
    </div>
    <?php
    $directoryActiveLabel = directory_list_active_control_label($sort, $filter);
    ?>
    <p class="auth-hint directory-sort-status">
        Viewing:
        <?php if ($dealBreakerFilterOn): ?>
        <span class="match-legend-never"><?= e($directoryActiveLabel) ?></span>
        <?php else: ?>
        <strong><?= e($directoryActiveLabel) ?></strong>
        <?php endif; ?>
    </p>
</div>

<?php if (empty($users)): ?>
<div class="card"><p class="card-intro"><?php if ($dealBreakerFilterOn && !$viewerHasDealBreakers): ?>
No <span class="match-legend-never">Deal breakers</span>.
<?php elseif ($dealBreakerFilterOn): ?>
No <span class="match-legend-never">Deal breakers</span> right now.
<?php else: ?>
No profiles match your filters right now. Try widening distance or relaxing Essential / Deal breaker choices on your <a href="<?= e(APP_PATH) ?>/profile.php">profile</a>.
<?php endif; ?></p></div>
<?php else: ?>
<div class="card-grid">
    <?php
    foreach ($users as $u):
        render_directory_user_card($u, [
            'sort' => $sort,
            'filter' => $filter,
            'viewer_match_prefs' => $viewerMatchPrefs,
        ]);
    endforeach; ?>
</div>
<?php endif; ?>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
    <a href="<?= e($pageBase) ?>page=<?= $page - 1 ?>" class="btn btn-secondary btn-sm">Previous</a>
    <?php endif; ?>
    <span class="muted">Page <?= $page ?> of <?= $totalPages ?></span>
    <?php if ($page < $totalPages): ?>
    <a href="<?= e($pageBase) ?>page=<?= $page + 1 ?>" class="btn btn-secondary btn-sm">Next</a>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php
render_layout('Directory', ob_get_clean(), $user);
