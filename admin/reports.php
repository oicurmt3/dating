<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'reports';

$status = $_GET['status'] ?? 'open';
if (!in_array($status, ['open', 'dismissed', 'all'], true)) {
    $status = 'open';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);

    if ($action === 'dismiss' && $reportId > 0) {
        if (dismiss_report($adminId, $reportId)) {
            flash_set('success', 'Report dismissed.');
        }
        redirect('admin/reports.php?status=' . urlencode($status));
    } elseif ($action === 'suspend' && $reportId > 0) {
        $stmt = db()->prepare('SELECT reported_id FROM reports WHERE id = ?');
        $stmt->execute([$reportId]);
        $report = $stmt->fetch();
        if ($report && suspend_user($adminId, (int) $report['reported_id'])) {
            flash_set('success', 'User suspended.');
        } else {
            flash_set('error', 'Could not suspend user.');
        }
        redirect('admin/reports.php?status=' . urlencode($status));
    }
}

[$statusSql] = admin_reports_filter_sql($status);
$statusCol = reports_has_status_column() ? 'r.status' : "'open' AS status";
$openCountSql = reports_has_status_column()
    ? "(SELECT COUNT(*) FROM reports r2 WHERE r2.reported_id = r.reported_id AND r2.status = 'open')"
    : "(SELECT COUNT(*) FROM reports r2 WHERE r2.reported_id = r.reported_id)";
$reports = db()->query(
    "SELECT r.id, r.reason, {$statusCol}, r.created_at,
            rep.username AS reporter, rep.id AS reporter_id,
            tgt.username AS reported, tgt.id AS reported_id,
            {$openCountSql} AS open_report_count
     FROM reports r
     JOIN users rep ON rep.id = r.reporter_id
     JOIN users tgt ON tgt.id = r.reported_id
     WHERE {$statusSql}
     ORDER BY r.created_at DESC"
)->fetchAll();

ob_start();
?>
<div class="card">
    <h1>User reports</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <div class="filter-bar">
        <span class="muted">Show:</span>
        <a href="<?= e(APP_PATH) ?>/admin/reports.php?status=open" class="btn btn-sm<?= $status === 'open' ? ' btn-primary' : ' btn-secondary' ?>">Open</a>
        <a href="<?= e(APP_PATH) ?>/admin/reports.php?status=dismissed" class="btn btn-sm<?= $status === 'dismissed' ? ' btn-primary' : ' btn-secondary' ?>">Dismissed</a>
        <a href="<?= e(APP_PATH) ?>/admin/reports.php?status=all" class="btn btn-sm<?= $status === 'all' ? ' btn-primary' : ' btn-secondary' ?>">All</a>
    </div>

    <?php if (empty($reports)): ?>
    <p class="muted">No reports in this view.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr><th>Date</th><th>Reporter</th><th>Reported</th><th>Reason</th><th>Open count</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($reports as $r): ?>
        <tr>
            <td><?= e(format_datetime($r['created_at'])) ?></td>
            <td><a href="<?= e(APP_PATH) ?>/admin/user.php?id=<?= (int) $r['reporter_id'] ?>"><?= e($r['reporter']) ?></a></td>
            <td><a href="<?= e(APP_PATH) ?>/admin/user.php?id=<?= (int) $r['reported_id'] ?>"><?= e($r['reported']) ?></a></td>
            <td><?= e($r['reason']) ?></td>
            <td>
                <?php if ((int) $r['open_report_count'] > 1): ?>
                <span class="badge badge-warning"><?= (int) $r['open_report_count'] ?></span>
                <?php else: ?>
                <?= (int) $r['open_report_count'] ?>
                <?php endif; ?>
            </td>
            <td><?= e($r['status']) ?></td>
            <td>
                <?php if ($r['status'] === 'open'): ?>
                <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="dismiss">
                    <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">Dismiss</button>
                </form>
                <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="suspend">
                    <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Suspend reported user and delete their data?">Suspend user</button>
                </form>
                <?php else: ?>
                <span class="muted">—</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
    <?php
    $ieSection = 'reports';
    require __DIR__ . '/_import_export_panel.php';
    ?>
</div>
<?php
render_layout('Admin Reports', ob_get_clean(), $admin);
