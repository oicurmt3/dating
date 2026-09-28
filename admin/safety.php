<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'safety';

$type = $_GET['type'] ?? 'all';
if (!in_array($type, ['all', 'blocks', 'reports', 'open'], true)) {
    $type = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);
    $returnType = (string) ($_POST['return_type'] ?? $type);
    if (!in_array($returnType, ['all', 'blocks', 'reports', 'open'], true)) {
        $returnType = 'all';
    }
    $returnQuery = $returnType === 'all' ? '' : '?type=' . urlencode($returnType);

    if ($action === 'dismiss' && $reportId > 0) {
        if (dismiss_report($adminId, $reportId)) {
            flash_set('success', 'Report dismissed.');
        }
        redirect('admin/safety.php' . $returnQuery);
    } elseif ($action === 'suspend' && $reportId > 0) {
        $stmt = db()->prepare('SELECT reported_id FROM reports WHERE id = ?');
        $stmt->execute([$reportId]);
        $report = $stmt->fetch();
        if ($report && suspend_user($adminId, (int) $report['reported_id'])) {
            flash_set('success', 'User suspended.');
        } else {
            flash_set('error', 'Could not suspend user.');
        }
        redirect('admin/safety.php' . $returnQuery);
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = ADMIN_PAGE_SIZE;
$offset = ($page - 1) * $limit;

$statusCol = reports_has_status_column() ? 'r.status' : "'open'";
$openWhere = reports_has_status_column() ? " AND r.status = 'open'" : '';

$blockSql = "SELECT 'block' AS kind, b.id, b.created_at,
        b.blocker_id AS actor_id, ub.username AS actor_name,
        b.blocked_id AS target_id, ut.username AS target_name,
        NULL AS detail, NULL AS status, NULL AS match_id
    FROM blocks b
    JOIN users ub ON ub.id = b.blocker_id
    JOIN users ut ON ut.id = b.blocked_id";
$reportMatchCol = function_exists('reports_match_id_column_exists') && reports_match_id_column_exists()
    ? 'r.match_id'
    : 'NULL AS match_id';
$reportSql = "SELECT 'report' AS kind, r.id, r.created_at,
        r.reporter_id AS actor_id, ur.username AS actor_name,
        r.reported_id AS target_id, ut.username AS target_name,
        r.reason AS detail, {$statusCol} AS status, {$reportMatchCol}
    FROM reports r
    JOIN users ur ON ur.id = r.reporter_id
    JOIN users ut ON ut.id = r.reported_id";

if ($type === 'blocks') {
    $unionSql = $blockSql;
} elseif ($type === 'open') {
    $unionSql = $reportSql . $openWhere;
} elseif ($type === 'reports') {
    $unionSql = $reportSql;
} else {
    $unionSql = $blockSql . ' UNION ALL ' . $reportSql;
}

$total = (int) db()->query("SELECT COUNT(*) FROM ({$unionSql}) AS safety_log")->fetchColumn();
$totalPages = max(1, (int) ceil($total / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$listStmt = db()->query(
    "SELECT * FROM ({$unionSql}) AS safety_log
     ORDER BY created_at DESC
     LIMIT {$limit} OFFSET {$offset}"
);
$entries = $listStmt ? ($listStmt->fetchAll() ?: []) : [];

$queryBase = $type !== 'all' ? 'type=' . urlencode($type) : '';

ob_start();
?>
<div class="card">
    <h1>Safety</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="muted">Who blocked or reported whom. Dismiss or suspend from an open report.</p>

    <div class="filter-bar">
        <span class="muted">Show:</span>
        <a href="<?= e(APP_PATH) ?>/admin/safety.php" class="btn btn-sm<?= $type === 'all' ? ' btn-primary' : ' btn-secondary' ?>">All</a>
        <a href="<?= e(APP_PATH) ?>/admin/safety.php?type=blocks" class="btn btn-sm<?= $type === 'blocks' ? ' btn-primary' : ' btn-secondary' ?>">Blocks</a>
        <a href="<?= e(APP_PATH) ?>/admin/safety.php?type=reports" class="btn btn-sm<?= $type === 'reports' ? ' btn-primary' : ' btn-secondary' ?>">Reports</a>
        <a href="<?= e(APP_PATH) ?>/admin/safety.php?type=open" class="btn btn-sm<?= $type === 'open' ? ' btn-primary' : ' btn-secondary' ?>">Open reports</a>
    </div>

    <?php if ($entries === []): ?>
    <p class="muted">No <?= match ($type) {
        'blocks' => 'blocks',
        'reports' => 'reports',
        'open' => 'open reports',
        default => 'blocks or reports',
    } ?> yet.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Who</th>
                <th>What</th>
                <th>Whom</th>
                <th>Detail</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($entries as $entry):
            $isBlock = ($entry['kind'] ?? '') === 'block';
            $what = $isBlock ? 'Blocked' : 'Reported';
            $status = (string) ($entry['status'] ?? '');
            $detail = $isBlock ? '—' : report_reason_label((string) ($entry['detail'] ?? ''));
            if (!$isBlock && $status !== '') {
                $detail = ($detail !== '' ? $detail . ' · ' : '') . $status;
            }
            if (!$isBlock && !empty($entry['match_id'])) {
                $detail = ($detail !== '' ? $detail . ' · ' : '') . 'match #' . (int) $entry['match_id'];
            }
        ?>
        <tr>
            <td><?= e(format_datetime((string) $entry['created_at'])) ?></td>
            <td><a href="<?= e(APP_PATH) ?>/admin/user.php?id=<?= (int) $entry['actor_id'] ?>"><?= e((string) $entry['actor_name']) ?></a></td>
            <td><?= e($what) ?></td>
            <td><a href="<?= e(APP_PATH) ?>/admin/user.php?id=<?= (int) $entry['target_id'] ?>"><?= e((string) $entry['target_name']) ?></a></td>
            <td><?= e($detail) ?></td>
            <td>
                <?php if (!$isBlock && $status === 'open'): ?>
                <div class="btn-row">
                    <form method="post" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="dismiss">
                        <input type="hidden" name="report_id" value="<?= (int) $entry['id'] ?>">
                        <input type="hidden" name="return_type" value="<?= e($type) ?>">
                        <button type="submit" class="btn btn-secondary btn-sm">Dismiss</button>
                    </form>
                    <form method="post" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="suspend">
                        <input type="hidden" name="report_id" value="<?= (int) $entry['id'] ?>">
                        <input type="hidden" name="return_type" value="<?= e($type) ?>">
                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Suspend reported user and delete their data?">Suspend</button>
                    </form>
                </div>
                <?php else: ?>
                <span class="muted">—</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php if ($page > 1): ?>
        <a href="<?= e(APP_PATH) ?>/admin/safety.php?<?= e($queryBase . ($queryBase !== '' ? '&' : '') . 'page=' . ($page - 1)) ?>" class="btn btn-secondary btn-sm">← Prev</a>
        <?php endif; ?>
        <span class="muted">Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
        <a href="<?= e(APP_PATH) ?>/admin/safety.php?<?= e($queryBase . ($queryBase !== '' ? '&' : '') . 'page=' . ($page + 1)) ?>" class="btn btn-secondary btn-sm">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <?php
    $ieSection = 'reports';
    require __DIR__ . '/_import_export_panel.php';
    ?>
</div>
<?php
render_layout('Admin Safety', ob_get_clean(), $admin);
