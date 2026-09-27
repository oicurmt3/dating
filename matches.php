<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/match_swap.php';

$user = require_profile_complete();
$userId = (int) $user['id'];
$tab = $_GET['tab'] ?? 'matches';
if ($tab === 'blocks') {
    $tab = 'safety';
}
if (!in_array($tab, ['requests', 'sent', 'matches', 'safety'], true)) {
    $tab = 'matches';
}

$focusMatchId = (int) ($_GET['match_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $tab === 'matches' && $focusMatchId > 0 && (string) ($_GET['request'] ?? '') === '1') {
    match_swap_auto_request($userId, $focusMatchId);
    match_swap_redirect($focusMatchId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $matchId = (int) ($_POST['match_id'] ?? 0);

    $swapActions = ['request', 'accept', 'decline', 'cancel', 'submit'];
    if ($matchId > 0 && in_array($action, $swapActions, true)) {
        match_swap_handle_post($userId, $matchId, $action);
    }

    if ($action === 'accept' && $requestId > 0) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "UPDATE match_requests SET status = 'accepted'
                 WHERE id = ? AND target_id = ? AND status = 'pending'"
            );
            $stmt->execute([$requestId, $userId]);
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                flash_set('error', 'Request not found or already handled.');
                redirect('matches.php?tab=requests');
            }
            $req = $pdo->prepare('SELECT requester_id, target_id FROM match_requests WHERE id = ?');
            $req->execute([$requestId]);
            $row = $req->fetch();
            create_match((int) $row['requester_id'], (int) $row['target_id']);
            $pdo->commit();
            flash_set('success', 'Match created!');
            redirect('matches.php?tab=matches');
        } catch (Exception $e) {
            $pdo->rollBack();
            flash_set('error', 'Could not accept request.');
            redirect('matches.php?tab=requests');
        }
    } elseif ($action === 'decline' && $requestId > 0) {
        $stmt = db()->prepare(
            "UPDATE match_requests SET status = 'declined',
             declined_until = DATE_ADD(NOW(), INTERVAL ? DAY)
             WHERE id = ? AND target_id = ? AND status = 'pending'"
        );
        $stmt->execute([DECLINE_COOLDOWN_DAYS, $requestId, $userId]);
        flash_set('success', 'Request declined.');
        redirect('matches.php?tab=requests');
    } elseif ($action === 'unmatch' && $matchId > 0 && user_in_match($userId, $matchId)) {
        $pdo = db();
        messenger_swap_delete_for_match($matchId);
        $match = $pdo->prepare('SELECT user_a_id, user_b_id FROM matches WHERE id = ?');
        $match->execute([$matchId]);
        $m = $match->fetch();
        if ($m) {
            $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$matchId]);
            $pdo->prepare(
                'DELETE FROM match_requests WHERE
                 (requester_id = ? AND target_id = ?) OR (requester_id = ? AND target_id = ?)'
            )->execute([$m['user_a_id'], $m['user_b_id'], $m['user_b_id'], $m['user_a_id']]);
        }
        flash_set('success', 'Unmatched.');
        redirect('matches.php?tab=matches');
    } elseif ($action === 'unblock') {
        $targetId = (int) ($_POST['target_id'] ?? 0);
        if ($targetId > 0 && user_unblock($userId, $targetId)) {
            flash_set('success', 'User unblocked.');
        } else {
            flash_set('error', 'Unable to unblock that user.');
        }
        redirect('matches.php?tab=safety');
    } elseif ($action === 'block') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $stmt = db()->prepare('SELECT id FROM users WHERE username = ? AND deleted_at IS NULL AND id != ?');
        $stmt->execute([$username, $userId]);
        $target = $stmt->fetch();
        if ($target) {
            user_block($userId, (int) $target['id']);
            flash_set('success', 'User blocked.');
        } else {
            flash_set('error', 'User not found.');
        }
        redirect('matches.php?tab=safety');
    } elseif ($action === 'report') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $reason = (string) ($_POST['reason'] ?? 'other');
        if (!report_reason_valid($reason)) {
            $reason = 'other';
        }
        $stmt = db()->prepare('SELECT id FROM users WHERE username = ? AND deleted_at IS NULL AND id != ?');
        $stmt->execute([$username, $userId]);
        $target = $stmt->fetch();
        if ($target) {
            db()->prepare('INSERT INTO reports (reporter_id, reported_id, reason) VALUES (?, ?, ?)')
                ->execute([$userId, $target['id'], $reason]);
            flash_set('success', 'Report submitted.');
        } else {
            flash_set('error', 'User not found.');
        }
        redirect('matches.php?tab=safety');
    }
}

$incoming = db()->prepare(
    "SELECT mr.id, mr.created_at, u.username, u.age, u.suburb
     FROM match_requests mr
     JOIN users u ON u.id = mr.requester_id
     WHERE mr.target_id = ? AND mr.status = 'pending' AND u.deleted_at IS NULL"
    . sql_exclude_admin_users('u')
    . ' ORDER BY mr.created_at DESC'
);
$incoming->execute([$userId]);
$incomingRows = $incoming->fetchAll();

$outgoing = db()->prepare(
    "SELECT mr.id, mr.status, mr.created_at, mr.declined_until, u.username
     FROM match_requests mr
     JOIN users u ON u.id = mr.target_id
     WHERE mr.requester_id = ? AND u.deleted_at IS NULL"
    . sql_exclude_admin_users('u')
    . ' ORDER BY mr.created_at DESC'
);
$outgoing->execute([$userId]);
$outgoingRows = $outgoing->fetchAll();

$stmt = db()->prepare(
    'SELECT m.id, m.created_at,
            CASE WHEN m.user_a_id = ? THEN ub.username ELSE ua.username END AS partner_name,
            CASE WHEN m.user_a_id = ? THEN m.user_b_id ELSE m.user_a_id END AS partner_id
     FROM matches m
     JOIN users ua ON ua.id = m.user_a_id
     JOIN users ub ON ub.id = m.user_b_id
     WHERE (m.user_a_id = ? OR m.user_b_id = ?)
     ' . sql_exclude_admin_users('ua') . sql_exclude_admin_users('ub') . '
     ORDER BY m.created_at DESC'
);
$stmt->execute([$userId, $userId, $userId, $userId]);
$matches = $stmt->fetchAll();
$swapsByMatchId = messenger_swaps_for_matches(array_column($matches, 'id'));
if ($swapsByMatchId !== []) {
    messenger_swap_entries_prefetch(array_map(
        static fn (array $swap): int => (int) $swap['id'],
        array_values($swapsByMatchId)
    ));
}
$blockedUsers = user_blocked_list($userId);
$profileMessengers = user_messenger_load($userId);
$matchesNeedQr = false;
if ($tab === 'matches' && $matches !== []) {
    foreach ($matches as $m) {
        $swap = $swapsByMatchId[(int) $m['id']] ?? null;
        if ($swap && messenger_swap_is_visible($swap)) {
            $matchesNeedQr = true;
            break;
        }
    }
}

ob_start();
?>
<div class="card">
    <h1>Matches &amp; requests</h1>
    <div class="tabs tabs--dashboard">
        <a href="?tab=requests" class="<?= $tab === 'requests' ? 'active' : '' ?>" aria-label="Requests"<?= $tab === 'requests' ? ' aria-current="page"' : '' ?>>
            <span class="material-symbols-outlined tabs-icon" aria-hidden="true">inbox</span>
            <span class="tabs-label">Requests</span>
        </a>
        <a href="?tab=sent" class="<?= $tab === 'sent' ? 'active' : '' ?>" aria-label="Sent"<?= $tab === 'sent' ? ' aria-current="page"' : '' ?>>
            <span class="material-symbols-outlined tabs-icon" aria-hidden="true">send</span>
            <span class="tabs-label">Sent</span>
        </a>
        <a href="?tab=matches" class="<?= $tab === 'matches' ? 'active' : '' ?>" aria-label="Matches"<?= $tab === 'matches' ? ' aria-current="page"' : '' ?>>
            <span class="material-symbols-outlined tabs-icon" aria-hidden="true">favorite</span>
            <span class="tabs-label">Matches</span>
        </a>
        <a href="?tab=safety" class="<?= $tab === 'safety' ? 'active' : '' ?>" aria-label="Safety"<?= $tab === 'safety' ? ' aria-current="page"' : '' ?>>
            <span class="material-symbols-outlined tabs-icon" aria-hidden="true">shield</span>
            <span class="tabs-label">Safety</span>
        </a>
    </div>

    <?php if ($tab === 'requests'): ?>
        <?php if (empty($incomingRows)): ?>
        <p class="muted">No pending requests.</p>
        <?php else: ?>
        <?php foreach ($incomingRows as $r): ?>
        <div class="card match-request-card">
            <strong><?= e($r['username']) ?></strong>
            <span class="muted"> — <?= (int) $r['age'] ?>, <?= e($r['suburb'] ?: 'Perth area') ?></span>
            <div class="muted" style="font-size:0.85rem"><?= e(format_datetime($r['created_at'])) ?></div>
            <div class="btn-row">
                <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="accept">
                    <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                </form>
                <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="decline">
                    <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Decline this request?">Decline</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

    <?php elseif ($tab === 'sent'): ?>
        <?php if (empty($outgoingRows)): ?>
        <p class="muted">No outgoing requests.</p>
        <?php else: ?>
        <div class="table-scroll">
        <table class="data-table">
            <thead><tr><th>User</th><th>Status</th><th>Sent</th></tr></thead>
            <tbody>
            <?php foreach ($outgoingRows as $r): ?>
            <tr>
                <td><?= e($r['username']) ?></td>
                <td><span class="badge badge-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
                <td><?= e(format_datetime($r['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

    <?php elseif ($tab === 'matches'): ?>
        <?php if (empty($matches)): ?>
        <p class="muted">No matches yet. Browse the <a href="<?= e(APP_PATH) ?>/directory.php">directory</a> to send requests.</p>
        <?php else: ?>
        <?php foreach ($matches as $m):
            $matchId = (int) $m['id'];
            $swap = $swapsByMatchId[$matchId] ?? null;
            $partnerName = (string) $m['partner_name'];
        ?>
        <div class="card match-request-card" id="match-<?= $matchId ?>">
            <div class="match-request-card__header">
                <div>
                    <h3><?= e($partnerName) ?></h3>
                    <div class="muted" style="font-size:0.85rem">Matched <?= e(format_datetime($m['created_at'])) ?></div>
                </div>
                <form method="post" class="inline-form match-request-card__unmatch">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unmatch">
                    <input type="hidden" name="match_id" value="<?= $matchId ?>">
                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="End this match permanently?">Unmatch</button>
                </form>
            </div>
            <?php require __DIR__ . '/includes/match_swap_panel.php'; ?>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

    <?php else: ?>
        <div class="card safety-action-card" id="block-user">
            <h2>Block a user</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="block">
                <div class="form-group">
                    <label for="block_username">Display name to block</label>
                    <input type="text" id="block_username" name="username" required autocomplete="off">
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">Block</button>
            </form>
        </div>

        <div class="card safety-action-card">
            <h2>Report a user</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="report">
                <div class="form-group">
                    <label for="report_username">Display name to report</label>
                    <input type="text" id="report_username" name="username" required autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="report_reason">Reason</label>
                    <select id="report_reason" name="reason" required>
                        <?php foreach (report_reason_options() as $code => $label): ?>
                        <option value="<?= e($code) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Submit this report to the admin?">Report</button>
            </form>
        </div>

        <h2 class="safety-section-heading">People you blocked</h2>
        <?php if ($blockedUsers === []): ?>
        <p class="muted">You have not blocked anyone.</p>
        <?php else: ?>
        <?php foreach ($blockedUsers as $blocked): ?>
        <div class="card match-request-card blocked-user-card">
            <strong><?= e($blocked['username']) ?></strong>
            <?php if ($blocked['age'] > 0 || $blocked['suburb'] !== ''): ?>
            <span class="muted"> — <?= $blocked['age'] > 0 ? (int) $blocked['age'] : '' ?><?= $blocked['age'] > 0 && $blocked['suburb'] !== '' ? ', ' : '' ?><?= e($blocked['suburb']) ?></span>
            <?php endif; ?>
            <?php if ($blocked['blocked_at']): ?>
            <div class="muted" style="font-size:0.85rem">Blocked <?= e(format_datetime($blocked['blocked_at'])) ?></div>
            <?php endif; ?>
            <div class="btn-row">
                <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unblock">
                    <input type="hidden" name="target_id" value="<?= (int) $blocked['id'] ?>">
                    <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Unblock <?= e($blocked['username']) ?>? They can appear in your Directory again.">Unblock</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$matchesContent = ob_get_clean();
if ($tab === 'matches' && $matches !== []) {
    if ($matchesNeedQr) {
        $matchesContent .= '<script src="' . e(APP_PATH) . '/assets/qrcode.min.js?v=' . e(ASSET_VERSION) . '"></script>';
    }
    $matchesContent .= '<script>(function(){var el=window.location.hash&&document.querySelector(window.location.hash);if(el){el.scrollIntoView({behavior:"smooth",block:"start"});}})();</script>';
}
$matchesExtraScripts = identity_table_ready() ? auth_entry_script_tags() : null;
render_layout('Dashboard', $matchesContent, $user, null, $matchesExtraScripts);
