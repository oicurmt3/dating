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
$sortColumns = [
    'username' => 'u.username',
    'age' => 'u.age',
    'suburb' => 'u.suburb',
    'gender' => 'u.gender',
    'last_active' => 'u.last_active',
    'reports' => 'open_reports',
];
$sortDefaults = [
    'username' => 'asc',
    'age' => 'asc',
    'suburb' => 'asc',
    'gender' => 'asc',
    'last_active' => 'desc',
    'reports' => 'desc',
];
$sort = (string) ($_GET['sort'] ?? 'last_active');
if (!isset($sortColumns[$sort])) {
    $sort = 'last_active';
}
$dir = strtolower((string) ($_GET['dir'] ?? $sortDefaults[$sort]));
if (!in_array($dir, ['asc', 'desc'], true)) {
    $dir = $sortDefaults[$sort];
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

$orderBy = 'u.is_admin DESC, ' . $sortColumns[$sort] . ' ' . strtoupper($dir) . ', u.id ASC';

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
    'sort' => ($sort !== 'last_active' || $dir !== 'desc') ? $sort : null,
    'dir' => ($sort !== 'last_active' || $dir !== 'desc') ? $dir : null,
]));
$sortLink = static function (string $column) use ($search, $show, $sort, $dir, $sortDefaults): string {
    $nextDir = $sort === $column ? ($dir === 'asc' ? 'desc' : 'asc') : $sortDefaults[$column];
    return APP_PATH . '/admin/users.php?' . http_build_query(array_filter([
        'q' => $search !== '' ? $search : null,
        'show' => $show !== 'active' ? $show : null,
        'sort' => $column,
        'dir' => $nextDir,
    ], static fn($value): bool => $value !== null && $value !== ''));
};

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
        <input type="hidden" name="sort" value="<?= e($sort) ?>">
        <input type="hidden" name="dir" value="<?= e($dir) ?>">
        <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
    </form>

    <?php if (empty($users)): ?>
    <p class="muted">No users found.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr>
                <?php
                $headers = [
                    'username' => 'Display name',
                    'age' => 'Age',
                    'suburb' => 'Suburb',
                    'gender' => 'Gender',
                    'last_active' => 'Last active',
                    'reports' => 'Reports',
                ];
                foreach ($headers as $column => $label):
                    $active = $sort === $column;
                    $mark = $active ? ($dir === 'asc' ? '▲' : '▼') : '';
                ?>
                <th<?= $active ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>>
                    <a class="sort-link" href="<?= e($sortLink($column)) ?>"><?= e($label) ?><?php if ($mark !== ''): ?> <span class="sort-link__mark" aria-hidden="true"><?= $mark ?></span><?php endif; ?></a>
                </th>
                <?php endforeach; ?>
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
