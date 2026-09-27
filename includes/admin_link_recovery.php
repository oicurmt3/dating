<?php
declare(strict_types=1);

require_once __DIR__ . '/identity.php';

/**
 * Move all user_identities from a non-admin donor onto an admin who has none.
 *
 * @return int Number of identity rows moved
 */
function transfer_login_identities_to_admin(int $adminUserId, int $donorUserId): int
{
    if ($adminUserId === $donorUserId) {
        throw new RuntimeException('Admin and donor must be different users.');
    }
    if (!identity_table_ready()) {
        throw new RuntimeException('Run migration_user_identities.sql first.');
    }

    $pdo = db();
    $st = $pdo->prepare(
        'SELECT id, username, is_admin, profile_tier FROM users WHERE id = ? AND deleted_at IS NULL'
    );

    $st->execute([$adminUserId]);
    $admin = $st->fetch(PDO::FETCH_ASSOC);
    if (!$admin || (int) $admin['is_admin'] !== 1) {
        throw new RuntimeException('Target user is not an active admin.');
    }

    $st->execute([$donorUserId]);
    $donor = $st->fetch(PDO::FETCH_ASSOC);
    if (!$donor) {
        throw new RuntimeException('Donor user not found.');
    }
    if ((int) $donor['is_admin'] === 1) {
        throw new RuntimeException('Donor must be a non-admin account (your new Google/Facebook login).');
    }

    $cntSt = $pdo->prepare('SELECT COUNT(*) FROM user_identities WHERE user_id = ?');
    $cntSt->execute([$donorUserId]);
    if ((int) $cntSt->fetchColumn() < 1) {
        throw new RuntimeException('Donor has no linked login methods.');
    }

    $cntSt->execute([$adminUserId]);
    if ((int) $cntSt->fetchColumn() > 0) {
        throw new RuntimeException('Admin already has login methods linked.');
    }

    $upd = $pdo->prepare('UPDATE user_identities SET user_id = ? WHERE user_id = ?');
    $upd->execute([$adminUserId, $donorUserId]);
    $moved = $upd->rowCount();
    if ($moved < 1) {
        throw new RuntimeException('No identity rows were moved.');
    }

    return $moved;
}

/** @return list<array{id:int,username:?string,is_admin:int,identity_count:int}> */
function admin_link_recovery_user_summary(): array
{
    $pdo = db();
    $rows = $pdo->query(
        'SELECT u.id, u.username, u.is_admin,
                (SELECT COUNT(*) FROM user_identities ui WHERE ui.user_id = u.id) AS identity_count
         FROM users u
         WHERE u.deleted_at IS NULL
         ORDER BY u.is_admin DESC, u.id ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) $row['id'],
            'username' => $row['username'] !== null ? (string) $row['username'] : null,
            'is_admin' => (int) $row['is_admin'],
            'identity_count' => (int) $row['identity_count'],
        ];
    }
    return $out;
}

function admin_link_recovery_find_admin_by_username(string $username): ?array
{
    $username = trim($username);
    if (!username_valid($username)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT id, username, is_admin FROM users WHERE username = ? AND deleted_at IS NULL AND is_admin = 1 LIMIT 1'
    );
    $st->execute([$username]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function admin_link_recovery_soft_delete_donor(int $donorUserId): void
{
    $st = db()->prepare(
        'SELECT id, is_admin, username FROM users WHERE id = ? AND deleted_at IS NULL'
    );
    $st->execute([$donorUserId]);
    $donor = $st->fetch(PDO::FETCH_ASSOC);
    if (!$donor || (int) $donor['is_admin'] === 1) {
        throw new RuntimeException('Cannot remove donor account.');
    }
    $cntSt = db()->prepare('SELECT COUNT(*) FROM user_identities WHERE user_id = ?');
    $cntSt->execute([$donorUserId]);
    if ((int) $cntSt->fetchColumn() > 0) {
        throw new RuntimeException('Donor still has login methods.');
    }

    delete_user_data($donorUserId);
    db()->prepare('UPDATE users SET username = NULL, deleted_at = NOW() WHERE id = ?')->execute([$donorUserId]);
}

function require_admin_link_recovery_token(): void
{
    if (!defined('SETUP_TOKEN') || SETUP_TOKEN === '') {
        http_response_code(503);
        exit('Recovery is not configured (SETUP_TOKEN missing in config.local.php).');
    }
    if (isset($_GET['token']) && setup_token_valid((string) $_GET['token'])) {
        $_SESSION['admin_recovery_token'] = '1';
    }
    if (empty($_SESSION['admin_recovery_token'])) {
        http_response_code(404);
        exit('Not found.');
    }
}
