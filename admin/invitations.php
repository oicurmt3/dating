<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/invitations.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'invitations';
$tableReady = invite_table_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if (!$tableReady || !app_settings_table_exists()) {
        flash_set('error', 'Run migration_invitations.sql on the database first.');
        redirect('admin/invitations.php');
    }

    if ($action === 'set_invite_only') {
        $on = !empty($_POST['invite_only']);
        invite_set_only($on);
        audit_log($adminId, $on ? 'invite_only_on' : 'invite_only_off', 'app_settings', 0);
        flash_set('success', $on ? 'Invite-only sign-up is on. New accounts need a code.' : 'Invite-only sign-up is off. Anyone can sign up.');
        redirect('admin/invitations.php');
    }

    if ($action === 'issue_codes') {
        $created = invite_issue_for_all_members();
        audit_log($adminId, 'invite_codes_issued', 'invitation_codes', $created);
        flash_set('success', 'Issued ' . $created . ' new code(s) to members who had none.');
        redirect('admin/invitations.php');
    }

    flash_set('error', 'Unknown action.');
    redirect('admin/invitations.php');
}

$inviteOn = invite_only_enabled();
$stats = invite_admin_stats();
$signups = invite_admin_signups(200);
$unused = invite_admin_unused_codes(200);

ob_start();
?>
<div class="card">
    <h1>Invitations</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="card-intro muted">
        Each member can hold up to 10 live invitation codes. Each code works once and expires after 14 days. After someone joins
        with it, the code's slot frees up. Admins can see who joined with which code.
    </p>

    <?php if (!$tableReady): ?>
    <div class="alert alert-error">Run <code>migration_invitations.sql</code> on the database to use this page.</div>
    <?php else: ?>

    <div class="matching-settings-panel">
        <h2>Invite-only sign-up</h2>
        <p class="admin-field-hint admin-field-hint--below">
            <?php if ($inviteOn): ?>
            <strong>On.</strong> New accounts (Google, Facebook or passkey) need a valid invitation code. Existing members sign in as normal.
            <?php else: ?>
            <strong>Off.</strong> Anyone can create an account. Turn this on when you are ready for invitation-only sign-up.
            <?php endif; ?>
        </p>
        <form method="post" class="profile-admin-form matching-settings-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_invite_only">
            <input type="hidden" name="invite_only" value="0">
            <label class="matching-settings-toggle">
                <input type="checkbox" name="invite_only" value="1"<?= $inviteOn ? ' checked' : '' ?>>
                Require an invitation code to sign up
            </label>
            <button type="submit" class="btn btn-primary btn-sm">Save</button>
        </form>
    </div>

    <div class="stats-grid">
        <div class="stat-card"><div class="number"><?= (int) $stats['members'] ?></div><div class="label">Active members</div></div>
        <div class="stat-card"><div class="number"><?= (int) $stats['joined'] ?></div><div class="label">Joined with a code</div></div>
        <div class="stat-card"><div class="number"><?= (int) $stats['unused'] ?></div><div class="label">Unused codes out</div></div>
    </div>

    <div class="btn-row btn-row--spaced">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="issue_codes">
            <button type="submit" class="btn btn-secondary">Give codes to members with no live code</button>
        </form>
    </div>

    <h2>Sign-ups</h2>
    <?php if ($signups === []): ?>
    <p class="muted">Nobody has joined with an invitation code yet.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr>
                <th>Joined</th>
                <th>New member</th>
                <th>Invited by</th>
                <th>Code</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($signups as $row):
            $newId = $row['new_id'] !== null ? (int) $row['new_id'] : null;
            $inviterId = $row['owner_user_id'] !== null ? (int) $row['owner_user_id'] : null;
        ?>
            <tr>
                <td><?= e((string) $row['used_at']) ?></td>
                <td><?= e(invite_user_label(
                    $row['new_username'] !== null ? (string) $row['new_username'] : null,
                    $newId,
                    $row['new_deleted'] !== null ? (string) $row['new_deleted'] : null
                )) ?></td>
                <td><?= e(invite_user_label(
                    $row['owner_username'] !== null ? (string) $row['owner_username'] : null,
                    $inviterId,
                    $row['owner_deleted'] !== null ? (string) $row['owner_deleted'] : null
                )) ?></td>
                <td><code><?= e(invite_format_code((string) $row['code'])) ?></code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="muted">Showing the latest 200.</p>
    <?php endif; ?>

    <h2>Unused codes</h2>
    <?php if ($unused === []): ?>
    <p class="muted">No unused codes.</p>
    <?php else: ?>
    <div class="table-scroll">
    <table class="data-table">
        <thead>
            <tr>
                <th>Issued</th>
                <th>Expires</th>
                <th>Owner</th>
                <th>Code</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($unused as $row): ?>
            <tr>
                <td><?= e((string) $row['created_at']) ?></td>
                <td><?= e((string) $row['expires_at']) ?></td>
                <td><?= e(invite_user_label(
                    $row['owner_username'] !== null ? (string) $row['owner_username'] : null,
                    (int) $row['owner_user_id'],
                    $row['owner_deleted'] !== null ? (string) $row['owner_deleted'] : null
                )) ?></td>
                <td><code><?= e(invite_format_code((string) $row['code'])) ?></code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
render_layout('Invitations', $content, $admin);
