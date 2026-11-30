<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/dating_sites.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'dating_sites';
$tableReady = dating_sites_table_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');
    $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));

    if (!$tableReady) {
        flash_set('error', 'Run migration_dating_sites.sql first.');
        redirect('admin/dating_sites.php');
    }

    if ($action === 'create' || $action === 'update') {
        $result = dating_site_admin_save($action, $_POST);
        if ($result['ok']) {
            audit_log($adminId, 'dating_site_' . $action, 'dating_site', 0);
            flash_set('success', $action === 'create' ? 'Dating site added.' : 'Dating site saved.');
            redirect('admin/dating_sites.php');
        }
        flash_set('error', implode(' ', $result['errors']));
        redirect('admin/dating_sites.php' . ($action === 'update' && $slug !== '' ? '?edit=' . urlencode($slug) : ''));
    }

    if ($action === 'delete') {
        $result = dating_site_admin_delete($slug);
        if ($result['ok']) {
            audit_log($adminId, 'dating_site_delete', 'dating_site', 0);
            flash_set('success', 'Dating site deleted.');
            redirect('admin/dating_sites.php');
        }
        flash_set('error', implode(' ', $result['errors']));
        redirect('admin/dating_sites.php?edit=' . urlencode($slug));
    }
}

$sites = dating_sites_all(false);
$memberCounts = [];
if ($tableReady) {
    foreach (db()->query('SELECT site_slug, COUNT(*) AS n FROM user_dating_profiles GROUP BY site_slug')->fetchAll() as $row) {
        $memberCounts[(string) $row['site_slug']] = (int) $row['n'];
    }
}

$editSlug = strtolower(trim((string) ($_GET['edit'] ?? '')));
$editSite = $editSlug !== '' && $tableReady ? dating_site_find($editSlug) : null;
$editMembers = $editSite ? ($memberCounts[$editSlug] ?? 0) : 0;

ob_start();
?>
<div class="card">
    <h1>Dating sites</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="card-intro muted">
        Sites members can link or name on their profile. Only the hostnames listed here are accepted, and a
        link must use https. Disable a site to hide it from new entries and from matches (member data is kept).
        Changing hostnames hides links that no longer match.
    </p>

    <?php if (!$tableReady): ?>
    <div class="alert alert-error">Run <code>migration_dating_sites.sql</code> on the database to use this page.</div>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Key</th>
                <th>Hostnames</th>
                <th>Link</th>
                <th>Username</th>
                <th>Enabled</th>
                <th>Members</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($sites as $site):
            $slug = (string) $site['slug'];
        ?>
            <tr>
                <td><?= e((string) $site['label']) ?></td>
                <td><code><?= e($slug) ?></code></td>
                <td><?= e(implode(', ', dating_site_host_list((string) $site['hosts']))) ?></td>
                <td><?= (int) $site['supports_url'] === 1 ? 'Yes' : 'No' ?></td>
                <td><?= (int) $site['supports_username'] === 1 ? 'Yes' : 'No' ?></td>
                <td><?= (int) $site['enabled'] === 1 ? 'Yes' : '<span class="muted">No</span>' ?></td>
                <td><?= (int) ($memberCounts[$slug] ?? 0) ?></td>
                <td><a href="<?= e(APP_PATH) ?>/admin/dating_sites.php?edit=<?= urlencode($slug) ?>#dating-site-form">Edit</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($sites === []): ?>
            <tr><td colspan="8" class="muted">No dating sites yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <div class="card" id="dating-site-form">
        <?php if ($editSite): ?>
        <h2>Edit <?= e((string) $editSite['label']) ?></h2>
        <form method="post" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="slug" value="<?= e((string) $editSite['slug']) ?>">
            <?php render_dating_site_admin_fields($editSite); ?>
            <div class="btn-row">
                <button type="submit" class="btn btn-primary">Save site</button>
            </div>
        </form>
        <?php if ($editMembers === 0): ?>
        <form method="post" class="inline-form" style="margin-top:0.75rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="slug" value="<?= e((string) $editSite['slug']) ?>">
            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete this dating site? This cannot be undone.">Delete site</button>
        </form>
        <?php else: ?>
        <p class="muted" style="margin-top:0.75rem"><?= (int) $editMembers ?> member(s) have profiles on this site, so it can only be disabled.</p>
        <?php endif; ?>
        <p><a href="<?= e(APP_PATH) ?>/admin/dating_sites.php">Cancel</a></p>
        <?php else: ?>
        <h2>Add a dating site</h2>
        <form method="post" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label for="new-site-slug">Key</label>
                <input type="text" id="new-site-slug" name="slug" required maxlength="32"
                    pattern="[a-z0-9_]{2,32}" placeholder="e.g. hinge">
                <p class="muted">Lowercase letters, numbers or underscores. Cannot be changed later.</p>
            </div>
            <?php render_dating_site_admin_fields(null); ?>
            <div class="btn-row">
                <button type="submit" class="btn btn-primary">Add site</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
render_layout('Dating sites', $content, $admin);

/** @param array<string, mixed>|null $site */
function render_dating_site_admin_fields(?array $site): void
{
    $label = (string) ($site['label'] ?? '');
    $hosts = $site !== null ? implode("\n", dating_site_host_list((string) $site['hosts'])) : '';
    $supportsUrl = $site === null || (int) $site['supports_url'] === 1;
    $supportsUsername = $site === null || (int) $site['supports_username'] === 1;
    $enabled = $site === null || (int) $site['enabled'] === 1;
    $sortOrder = (int) ($site['sort_order'] ?? 0);
    ?>
    <div class="form-group">
        <label for="site-label">Name</label>
        <input type="text" id="site-label" name="label" required maxlength="80" value="<?= e($label) ?>">
    </div>
    <div class="form-group">
        <label for="site-hosts">Hostnames</label>
        <textarea id="site-hosts" name="hosts" rows="4" required><?= e($hosts) ?></textarea>
        <p class="muted">One per line, bare hostnames only, e.g. <code>bumble.com</code> and <code>www.bumble.com</code>. Up to <?= (int) DATING_SITE_MAX_HOSTS ?>.</p>
    </div>
    <div class="form-group">
        <label><input type="checkbox" name="supports_url" value="1"<?= $supportsUrl ? ' checked' : '' ?>> Members can add a profile link</label>
        <label><input type="checkbox" name="supports_username" value="1"<?= $supportsUsername ? ' checked' : '' ?>> Members can add a username</label>
    </div>
    <div class="form-group">
        <label><input type="checkbox" name="enabled" value="1"<?= $enabled ? ' checked' : '' ?>> Enabled</label>
    </div>
    <div class="form-group">
        <label for="site-sort">Sort order</label>
        <input type="number" id="site-sort" name="sort_order" min="0" max="9999" value="<?= $sortOrder ?>">
    </div>
    <?php
}
