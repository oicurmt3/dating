<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_profile_complete();
$userId = (int) $user['id'];

$sort = directory_normalize_sort((string) ($_POST['sort'] ?? $_GET['sort'] ?? 'active'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $targetId = (int) ($_POST['target_id'] ?? 0);
    $sortQuery = directory_sort_query($sort);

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
                        flash_set('success', 'Request sent.');
                    }
                }
            }
        }
        redirect('directory.php' . $sortQuery);
    } elseif ($action === 'block' && $targetId > 0) {
        user_block($userId, $targetId);
        flash_set('success', 'User blocked. Unblock them from Dashboard → Safety.');
        redirect('directory.php' . $sortQuery);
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

$users = directory_filter_candidates($user, $candidates);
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

$sortQuery = directory_sort_query($sort);
$pageBase = $sortQuery ? $sortQuery . '&' : '?';
$activityCounts = user_activity_counts($userId);

ob_start();
render_activity_banner($user, $activityCounts);
?>
<div class="card">
    <h1>Directory</h1>
    <p class="card-intro">Welcome to SandgroperDate, a better and more secure way to find &amp; get in touch with your match in Western Australia.</p>
    <div class="directory-sort">
        <span class="muted">Sorted by:</span>
        <a href="<?= e(APP_PATH) ?>/directory.php"
            class="btn btn-sm <?= $sort === 'active' ? 'btn-primary' : 'btn-secondary' ?>">Active</a>
        <a href="<?= e(APP_PATH) ?>/directory.php?sort=new"
            class="btn btn-sm <?= $sort === 'new' ? 'btn-primary' : 'btn-secondary' ?>">New</a>
        <a href="<?= e(APP_PATH) ?>/directory.php?sort=distance"
            class="btn btn-sm <?= $sort === 'distance' ? 'btn-primary' : 'btn-secondary' ?>">Nearest</a>
    </div>
</div>

<?php if (empty($users)): ?>
<div class="card"><p class="card-intro">No profiles match your filters right now. Try widening distance or relaxing Essential / Deal breaker choices on your <a href="<?= e(APP_PATH) ?>/profile.php">profile</a>.</p></div>
<?php else: ?>
<div class="card-grid">
    <?php
    $viewerMatchPrefs = $user['match_options'] ?? profile_load_match_option_prefs($userId);
    foreach ($users as $u):
        render_directory_user_card($u, [
            'sort' => $sort,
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
