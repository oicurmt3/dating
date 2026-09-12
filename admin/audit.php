<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$admin = require_admin();
$adminPage = 'audit';

$actionFilter = trim($_GET['action'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * ADMIN_PAGE_SIZE;

$actions = db()->query('SELECT DISTINCT action FROM audit_log ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

$where = '1=1';
$params = [];
if ($actionFilter !== '' && in_array($actionFilter, $actions, true)) {
    $where = 'a.action = ?';
    $params[] = $actionFilter;
}

$countStmt = db()->prepare("SELECT COUNT(*) FROM audit_log a WHERE {$where}");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / ADMIN_PAGE_SIZE));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * ADMIN_PAGE_SIZE;
}
$limit = ADMIN_PAGE_SIZE;

$listStmt = db()->prepare(
    "SELECT a.id, a.action, a.target_type, a.target_id, a.created_at, u.username AS admin_name
     FROM audit_log a
     JOIN users u ON u.id = a.admin_id
     WHERE {$where}
     ORDER BY a.created_at DESC
     LIMIT {$limit} OFFSET {$offset}"
);
$listStmt->execute($params);
$entries = $listStmt->fetchAll();

$queryBase = $actionFilter !== '' ? 'action=' . urlencode($actionFilter) : '';

ob_start();
?>
<div class="card">
    <h1>Audit log</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <form method="get" class="filter-bar">
        <select name="action">
            <option value="">All actions</option>
            <?php foreach ($actions as $act): ?>
            <option value="<?= e($act) ?>"<?= $actionFilter === $act ? ' selected' : '' ?>><?= e($act) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
        <?php if ($actionFilter !== ''): ?>
        <a href="<?= e(APP_PATH) ?>/admin/audit.php" class="btn btn-secondary btn-sm">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (empty($entries)): ?>
    <p class="muted">No audit entries.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr><th>Date</th><th>Admin</th><th>Action</th><th>Target</th></tr>
        </thead>
        <tbody>
        <?php foreach ($entries as $entry): ?>
        <tr>
            <td><?= e(format_datetime($entry['created_at'])) ?></td>
            <td><?= e($entry['admin_name']) ?></td>
            <td><?= e($entry['action']) ?></td>
            <td>
                <?= e($entry['target_type']) ?> #<?= (int) $entry['target_id'] ?>
                <?php if ($entry['target_type'] === 'user' && (int) $entry['target_id'] > 0): ?>
                — <a href="<?= e(APP_PATH) ?>/admin/user.php?id=<?= (int) $entry['target_id'] ?>">View user</a>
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
        <a href="<?= e(APP_PATH) ?>/admin/audit.php?<?= e($queryBase . ($queryBase !== '' ? '&' : '') . 'page=' . ($page - 1)) ?>" class="btn btn-secondary btn-sm">← Prev</a>
        <?php endif; ?>
        <span class="muted">Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
        <a href="<?= e(APP_PATH) ?>/admin/audit.php?<?= e($queryBase . ($queryBase !== '' ? '&' : '') . 'page=' . ($page + 1)) ?>" class="btn btn-secondary btn-sm">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <?php
    $ieSection = 'audit';
    require __DIR__ . '/_import_export_panel.php';
    ?>
</div>
<?php
render_layout('Admin Audit', ob_get_clean(), $admin);
