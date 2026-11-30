<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$admin = require_admin();
$adminPage = 'users';

$search = trim($_GET['q'] ?? '');
$show = $_GET['show'] ?? 'active';
if (!in_array($show, ['active', 'suspended', 'all'], true)) {
    $show = 'active';
}
$sort = $_GET['sort'] ?? 'last_active';
if (!in_array($sort, ['last_active', 'username', 'reports'], true)) {
    $sort = 'last_active';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * ADMIN_PAGE_SIZE;

$where = ['1=1'];
$params = [];

if ($show === 'active') {
    $where[] = 'u.deleted_at IS NULL';
} elseif ($show === 'suspended') {
    $where[] = 'u.deleted_at IS NOT NULL';
}

if ($search !== '') {
    $where[] = 'u.username LIKE ?';
    $params[] = '%' . $search . '%';
}

$orderBy = match ($sort) {
    'username' => 'u.username ASC',
    'reports' => 'open_reports DESC, u.last_active DESC',
    default => 'u.last_active DESC',
};

$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare(
    "SELECT COUNT(*) FROM users u WHERE {$whereSql}"
);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / ADMIN_PAGE_SIZE));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * ADMIN_PAGE_SIZE;
}

$listParams = $params;
$limit = ADMIN_PAGE_SIZE;
$listStmt = db()->prepare(
    "SELECT u.id, u.username, u.age, u.suburb, u.gender, u.profile_tier, u.is_admin, u.last_active, u.deleted_at,
            " . admin_open_reports_count_sql('u') . " AS open_reports
     FROM users u
     WHERE {$whereSql}
     ORDER BY {$orderBy}
     LIMIT {$limit} OFFSET {$offset}"
);
$listStmt->execute($listParams);
$users = $listStmt->fetchAll();

$queryBase = http_build_query(array_filter([
    'q' => $search !== '' ? $search : null,
    'show' => $show !== 'active' ? $show : null,
    'sort' => $sort !== 'last_active' ? $sort : null,
]));

ob_start();
?>
<div class="card">
    <h1>Users</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <form method="get" class="filter-bar">
        <div class="form-group" style="margin:0">
            <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search username" maxlength="50">
        </div>
        <select name="show">
            <option value="active"<?= $show === 'active' ? ' selected' : '' ?>>Active</option>
            <option value="suspended"<?= $show === 'suspended' ? ' selected' : '' ?>>Suspended</option>
            <option value="all"<?= $show === 'all' ? ' selected' : '' ?>>All</option>
        </select>
        <select name="sort">
            <option value="last_active"<?= $sort === 'last_active' ? ' selected' : '' ?>>Last active</option>
            <option value="username"<?= $sort === 'username' ? ' selected' : '' ?>>Display name</option>
            <option value="reports"<?= $sort === 'reports' ? ' selected' : '' ?>>Open reports</option>
        </select>
        <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
    </form>

    <?php if (empty($users)): ?>
    <p class="muted">No users found.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr>
                <th>Display name</th>
                <th>Age</th>
                <th>Suburb</th>
                <th>Gender</th>
                <th>Last active</th>
                <th>Reports</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
        <tr<?= $u['deleted_at'] !== null ? ' class="row-muted"' : '' ?>>
            <td>
                <?= e($u['username']) ?>
                <?php if ((int) $u['is_admin']): ?>
                <span class="badge badge-admin">Admin</span>
                <?php endif; ?>
            </td>
            <td><?= (int) $u['age'] ?></td>
            <td><?= e($u['suburb'] !== '' ? $u['suburb'] : '—') ?></td>
            <td><?= e((string) ($u['gender'] ?? '') !== '' ? $u['gender'] : '—') ?></td>
            <td><?= e(format_datetime($u['last_active'])) ?></td>
            <td>
                <?php if ((int) $u['open_reports'] > 0): ?>
                <span class="badge badge-warning"><?= (int) $u['open_reports'] ?></span>
                <?php else: ?>
                0
                <?php endif; ?>
            </td>
            <td class="table-actions">
                <a href="<?= e(APP_PATH) ?>/admin/user.php?id=<?= (int) $u['id'] ?>" class="btn btn-secondary btn-sm">View</a>
                <?php if ($u['deleted_at'] === null && !(int) $u['is_admin']): ?>
                <form method="post" action="<?= e(APP_PATH) ?>/impersonate.php" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="start">
                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                    <button type="submit" class="btn btn-primary btn-sm">Act as</button>
                </form>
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
        <a href="<?= e(APP_PATH) ?>/admin/users.php?<?= e($queryBase . ($queryBase !== '' ? '&' : '') . 'page=' . ($page - 1)) ?>" class="btn btn-secondary btn-sm">← Prev</a>
        <?php endif; ?>
        <span class="muted">Page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> users)</span>
        <?php if ($page < $totalPages): ?>
        <a href="<?= e(APP_PATH) ?>/admin/users.php?<?= e($queryBase . ($queryBase !== '' ? '&' : '') . 'page=' . ($page + 1)) ?>" class="btn btn-secondary btn-sm">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <?php
    $ieSection = 'users';
    require __DIR__ . '/_import_export_panel.php';
    ?>
</div>
<?php
render_layout('Admin Users', ob_get_clean(), $admin);
