<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/promote_admin.php';
require_once __DIR__ . '/includes/admin_link_recovery.php';
require_once __DIR__ . '/includes/db_backup.php';

if (!identity_table_ready()) {
    http_response_code(503);
    exit('Run migration_user_identities.sql first.');
}

require_promote_admin_token();

$error = '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (!rate_limit_check('promote_admin', client_ip(), 3, 3600)) {
        $error = 'Too many attempts. Try again later.';
    } else {
        $newUsername = trim((string) ($_POST['new_admin_username'] ?? ''));
        $retireId = (int) ($_POST['retire_admin_id'] ?? 0);
        $moveFromRaw = trim((string) ($_POST['move_identities_from'] ?? ''));
        $cleanupRaw = trim((string) ($_POST['cleanup_user_ids'] ?? ''));

        $newUser = promote_admin_find_by_username($newUsername);
        if ($newUser === null) {
            $error = 'New admin username not found or invalid.';
        } elseif ($retireId < 1) {
            $error = 'Choose the current admin account to retire.';
        } else {
            $moveFrom = [];
            if ($moveFromRaw !== '') {
                foreach (preg_split('/[\s,]+/', $moveFromRaw) ?: [] as $part) {
                    $id = (int) $part;
                    if ($id > 0) {
                        $moveFrom[] = $id;
                    }
                }
            }
            $cleanup = [];
            if ($cleanupRaw !== '') {
                foreach (preg_split('/[\s,]+/', $cleanupRaw) ?: [] as $part) {
                    $id = (int) $part;
                    if ($id > 0) {
                        $cleanup[] = $id;
                    }
                }
            }

            $backupPath = db_backup_dir() . '/' . db_export_filename(DB_NAME);
            if (!is_dir(db_backup_dir())) {
                mkdir(db_backup_dir(), 0755, true);
            }
            $pdo = db();
            if (!db_try_mysqldump(DB_NAME, DB_HOST, DB_USER, DB_PASS, $backupPath)) {
                $backupPath = db_write_backup_file(db_export_sql($pdo, DB_NAME), DB_NAME);
            }

            $pdo->beginTransaction();
            try {
                $result = promote_admin_replace($newUser['id'], $retireId, $moveFrom, $cleanup);
                $pdo->commit();
                rate_limit_hit('promote_admin', client_ip(), 3600);
            } catch (Throwable $e) {
                $pdo->rollBack();
                $error = $e->getMessage() . ' Backup: ' . $backupPath;
            }
        }
    }
}

$summary = admin_link_recovery_user_summary();
$admins = array_values(array_filter($summary, static fn(array $r): bool => $r['is_admin'] === 1 && $r['username'] !== null));
$membersWithLogin = array_values(array_filter(
    $summary,
    static fn(array $r): bool => $r['is_admin'] === 0 && $r['identity_count'] > 0 && $r['username'] !== null
));

ob_start();
?>
<div class="auth-page" style="max-width:560px">
    <div class="card">
        <h1>Promote admin</h1>
        <p class="muted">Make a member (e.g. <strong>admin2</strong>) the site admin, move login methods if needed, and retire the old admin row. No passwords.</p>
        <p class="auth-hint"><strong>Remove this file after use.</strong> Requires <code>SETUP_TOKEN</code> in the URL.</p>

        <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($result !== null): ?>
        <div class="alert alert-success">
            Promoted user #<?= (int) $result['promoted_id'] ?> to admin.
            Retired user #<?= (int) $result['retired_id'] ?>.
            <?php if ($result['moved_identities'] > 0): ?>
            Moved <?= (int) $result['moved_identities'] ?> login method(s).
            <?php endif; ?>
            Sign in again with the same Google/Facebook/passkey as the promoted account.
        </div>
        <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="new_admin_username">New admin display name</label>
                <input type="text" id="new_admin_username" name="new_admin_username" required
                    minlength="<?= (int) DISPLAY_NAME_MIN_LEN ?>" maxlength="<?= (int) DISPLAY_NAME_MAX_LEN ?>"
                    pattern="<?= e(display_name_html_pattern()) ?>" list="member-usernames" placeholder="admin2">
                <datalist id="member-usernames">
                    <?php foreach ($membersWithLogin as $m): ?>
                    <option value="<?= e((string) $m['username']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <p class="muted">Member account that already has Google/Facebook/passkey linked.</p>
            </div>
            <div class="form-group">
                <label for="retire_admin_id">Retire current admin (user id)</label>
                <select id="retire_admin_id" name="retire_admin_id" required>
                    <?php foreach ($admins as $a): ?>
                    <option value="<?= (int) $a['id'] ?>">
                        #<?= (int) $a['id'] ?> — <?= e((string) $a['username']) ?>
                        (<?= (int) $a['identity_count'] ?> login method(s))
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="move_identities_from">Move login methods from user id(s) (optional)</label>
                <input type="text" id="move_identities_from" name="move_identities_from"
                    placeholder="e.g. 250" autocomplete="off">
                <p class="muted">If login is on a stray account (not the new admin), list its user id here.</p>
            </div>
            <div class="form-group">
                <label for="cleanup_user_ids">Soft-delete empty user id(s) after (optional)</label>
                <input type="text" id="cleanup_user_ids" name="cleanup_user_ids"
                    placeholder="e.g. 250" autocomplete="off">
            </div>
            <button type="submit" class="btn btn-primary" data-confirm="Promote admin and retire the old admin account?">Run promotion</button>
        </form>
        <?php endif; ?>

        <h2 class="section-title" style="margin-top:1.5rem">All users</h2>
        <pre class="muted" style="font-size:0.85rem;overflow:auto"><?php
        foreach ($summary as $row) {
            $name = $row['username'] ?? '(no username)';
            echo sprintf(
                "#%-4d admin=%s identities=%d %s\n",
                $row['id'],
                $row['is_admin'] ? 'yes' : 'no ',
                $row['identity_count'],
                $name
            );
        }
        ?></pre>
    </div>
</div>
<?php
render_layout('Promote admin', ob_get_clean(), current_user());
