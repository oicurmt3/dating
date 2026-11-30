<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/profile_schema.php';
require_once __DIR__ . '/../includes/profile_storage.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'users';

$userId = (int) ($_GET['id'] ?? 0);
$user = admin_fetch_user($userId);
if (!$user) {
    http_response_code(404);
    exit('User not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'suspend') {
        if (suspend_user($adminId, $userId)) {
            flash_set('success', 'User suspended.');
            redirect('admin/user.php?id=' . $userId);
        }
        flash_set('error', 'Could not suspend this user.');
        redirect('admin/user.php?id=' . $userId);
    }
}

$counts = admin_user_counts($userId);
$canSuspend = admin_can_suspend($adminId, $userId);

$statusCol = reports_has_status_column() ? 'r.status' : "'open' AS status";
$reportsStmt = db()->prepare(
    "SELECT r.id, r.reason, {$statusCol}, r.created_at, r.reporter_id, r.reported_id, rep.username AS reporter
     FROM reports r
     JOIN users rep ON rep.id = r.reporter_id
     WHERE r.reported_id = ? OR r.reporter_id = ?
     ORDER BY r.created_at DESC
     LIMIT 50"
);
$reportsStmt->execute([$userId, $userId]);
$reports = $reportsStmt->fetchAll();

$profileSelf = profile_load_self_values_with_enum_fallback($userId, $user);
$profileMatchPrefs = profile_load_match_option_prefs($userId);

ob_start();
?>
<div class="card">
    <h1>User: <?= e($user['username']) ?></h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p><a href="<?= e(APP_PATH) ?>/admin/users.php">← Users</a></p>

    <?php if ($user['deleted_at'] !== null): ?>
    <div class="alert alert-warning">This account is suspended (<?= e(format_datetime($user['deleted_at'])) ?>).</div>
    <?php endif; ?>

    <h2>Account</h2>
    <dl class="detail-list">
        <dt>ID</dt><dd><?= (int) $user['id'] ?></dd>
        <dt>Display name</dt><dd><?= e($user['username']) ?><?php if ((int) $user['is_admin']): ?> <span class="badge badge-admin">Admin</span><?php endif; ?></dd>
        <dt>Created</dt><dd><?= e(format_datetime($user['created_at'])) ?></dd>
        <dt>Last active</dt><dd><?= e(format_datetime($user['last_active'])) ?></dd>
        <dt>Profile</dt><dd><?= (int) $user['profile_tier'] >= 1 ? 'Complete' : 'Incomplete' ?></dd>
    </dl>

    <h2>Profile summary</h2>
    <dl class="detail-list">
        <dt>Age</dt><dd><?= (int) $user['age'] ?></dd>
        <dt>Suburb</dt><dd><?= e($user['suburb'] !== '' ? $user['suburb'] : '—') ?></dd>
        <dt>Gender</dt><dd><?= e($user['gender']) ?></dd>
        <dt>Looking for</dt><dd><?= e($user['looking_for']) ?></dd>
    </dl>

    <h2>Structured profile</h2>
    <?php if (empty($profileSelf)): ?>
    <p class="muted">No structured field selections saved.</p>
    <?php else: ?>
    <dl class="detail-list">
        <?php foreach (profile_self_fields() as $fieldKey):
            $vals = $profileSelf[$fieldKey] ?? [];
            if (!is_array($vals) || $vals === []) {
                continue;
            }
            $labels = array_map(static fn(string $slug): string => profile_option_label($fieldKey, $slug), $vals);
        ?>
        <dt><?= e(profile_field_label($fieldKey)) ?></dt>
        <dd><?= e(implode(', ', $labels)) ?></dd>
        <?php endforeach; ?>
    </dl>
    <?php
    $hasMatchPrefs = false;
    foreach ($profileMatchPrefs as $fieldKey => $slugs) {
        if (!is_array($slugs)) {
            continue;
        }
        foreach ($slugs as $mode) {
            if ($mode !== 'ignore') {
                $hasMatchPrefs = true;
                break 2;
            }
        }
    }
    if ($hasMatchPrefs): ?>
    <h3>Match preferences</h3>
    <dl class="detail-list">
        <?php foreach ($profileMatchPrefs as $fieldKey => $slugs):
            if (!is_array($slugs)) {
                continue;
            }
            $parts = [];
            foreach ($slugs as $slug => $mode) {
                if ($mode === 'ignore') {
                    continue;
                }
                $parts[] = profile_option_label($fieldKey, (string) $slug) . ' (' . profile_match_mode_label((string) $mode) . ')';
            }
            if ($parts === []) {
                continue;
            }
        ?>
        <dt><?= e(profile_field_label($fieldKey)) ?></dt>
        <dd><?= e(implode('; ', $parts)) ?></dd>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    <?php endif; ?>

    <h2>Activity</h2>
    <dl class="detail-list">
        <dt>Matches</dt><dd><?= $counts['match_count'] ?></dd>
        <dt>Pending shares</dt><dd><?= $counts['pending_swaps'] ?></dd>
        <dt>Reports received</dt><dd><?= $counts['reports_received'] ?> (<?= $counts['open_reports'] ?> open)</dd>
        <dt>Reports filed</dt><dd><?= $counts['reports_filed'] ?></dd>
        <dt>Blocked by others</dt><dd><?= $counts['blocks_received'] ?></dd>
        <dt>Users blocked</dt><dd><?= $counts['blocks_filed'] ?></dd>
    </dl>

    <?php if ($counts['open_reports'] > 0): ?>
    <p><a href="<?= e(APP_PATH) ?>/admin/safety.php?type=open" class="btn btn-secondary btn-sm">View open reports</a></p>
    <?php endif; ?>

    <?php if ($user['deleted_at'] === null): ?>
    <h2>Actions</h2>
    <?php if ($adminId !== $userId && !(int) $user['is_admin']): ?>
    <form method="post" action="<?= e(APP_PATH) ?>/impersonate.php" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="start">
        <input type="hidden" name="id" value="<?= $userId ?>">
        <button type="submit" class="btn btn-primary">Act as this user</button>
    </form>
    <?php endif; ?>
    <?php if ($canSuspend): ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="suspend">
        <button type="submit" class="btn btn-danger" data-confirm="Suspend this user and delete their data?">Suspend user</button>
    </form>
    <?php elseif ($adminId === $userId): ?>
    <p class="muted">You cannot suspend your own account from here.</p>
    <?php elseif ((int) $user['is_admin']): ?>
    <p class="muted">Admin accounts cannot be suspended from the panel.</p>
    <?php endif; ?>
    <?php endif; ?>

    <hr>
        <h2>Reports involving this user</h2>
        <?php if (empty($reports)): ?>
        <p class="muted">No reports.</p>
        <?php else: ?>
        <div class="table-scroll">
        <table class="data-table">
            <thead>
                <tr><th>Date</th><th>Reporter</th><th>Reason</th><th>Role</th><th>Status</th></tr>
            </thead>
            <tbody>
            <?php foreach ($reports as $r): ?>
            <tr>
                <td><?= e(format_datetime($r['created_at'])) ?></td>
                <td><?= e($r['reporter']) ?></td>
                <td><?= e(report_reason_label((string) $r['reason'])) ?></td>
                <td><?= (int) $r['reported_id'] === $userId ? 'Received' : 'Filed' ?></td>
                <td><?= e($r['status']) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
</div>
<?php
render_layout('Admin User', ob_get_clean(), $admin);
