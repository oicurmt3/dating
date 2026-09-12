<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_profile_complete();
$userId = (int) $user['id'];
$tab = $_GET['tab'] ?? 'matches';
if (!in_array($tab, ['requests', 'sent', 'matches'], true)) {
    $tab = 'matches';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $matchId = (int) ($_POST['match_id'] ?? 0);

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

ob_start();
?>
<div class="card">
    <h1>Matches &amp; requests</h1>
    <div class="tabs">
        <a href="?tab=requests" class="<?= $tab === 'requests' ? 'active' : '' ?>">Requests</a>
        <a href="?tab=sent" class="<?= $tab === 'sent' ? 'active' : '' ?>">Sent</a>
        <a href="?tab=matches" class="<?= $tab === 'matches' ? 'active' : '' ?>">Matches</a>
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

    <?php else: ?>
        <?php if (empty($matches)): ?>
        <p class="muted">No matches yet. Browse the <a href="<?= e(APP_PATH) ?>/directory.php">directory</a> to send requests.</p>
        <?php else: ?>
        <?php foreach ($matches as $m): ?>
        <div class="card match-request-card">
            <h3><?= e($m['partner_name']) ?></h3>
            <div class="muted" style="font-size:0.85rem">Matched <?= e(format_datetime($m['created_at'])) ?></div>
            <div class="btn-row btn-row--spaced">
                <a href="<?= e(APP_PATH) ?>/swap.php?match_id=<?= (int) $m['id'] ?>" class="btn btn-primary btn-sm">Swap usernames</a>
                <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unmatch">
                    <input type="hidden" name="match_id" value="<?= (int) $m['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="End this match permanently?">Unmatch</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
render_layout('Dashboard', ob_get_clean(), $user);
