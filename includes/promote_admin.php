<?php
declare(strict_types=1);

require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/totp.php';

/**
 * @return array{id:int,username:?string,is_admin:int,identity_count:int,deleted_at:?string}
 */
function promote_admin_load_user(int $userId): ?array
{
    $st = db()->prepare(
        'SELECT u.id, u.username, u.is_admin, u.deleted_at,
                (SELECT COUNT(*) FROM user_identities ui WHERE ui.user_id = u.id) AS identity_count
         FROM users u WHERE u.id = ? LIMIT 1'
    );
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'username' => $row['username'] !== null ? (string) $row['username'] : null,
        'is_admin' => (int) $row['is_admin'],
        'identity_count' => (int) $row['identity_count'],
        'deleted_at' => $row['deleted_at'] !== null ? (string) $row['deleted_at'] : null,
    ];
}

function promote_admin_find_by_username(string $username): ?array
{
    $username = trim($username);
    if (!username_valid($username)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT id FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1'
    );
    $st->execute([$username]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return $row ? promote_admin_load_user((int) $row['id']) : null;
}

function promote_admin_deleted_username(int $userId): string
{
    $base = 'deleted_' . $userId;
    if (strlen($base) > 50) {
        $base = 'del_' . $userId;
    }
    $candidate = $base;
    $n = 0;
    while (true) {
        $st = db()->prepare('SELECT 1 FROM users WHERE username = ? AND id != ? LIMIT 1');
        $st->execute([$candidate, $userId]);
        if (!$st->fetch()) {
            return $candidate;
        }
        $n++;
        $candidate = $base . '_' . $n;
        if (strlen($candidate) > 50) {
            $candidate = 'del_' . $userId . '_' . $n;
        }
    }
}

/** @return int Rows updated */
function promote_admin_move_identities(int $toUserId, int $fromUserId): int
{
    if ($toUserId === $fromUserId) {
        throw new RuntimeException('Cannot move identities to the same user.');
    }
    if (!identity_table_ready()) {
        throw new RuntimeException('user_identities table is missing.');
    }
    $upd = db()->prepare('UPDATE user_identities SET user_id = ? WHERE user_id = ?');
    $upd->execute([$toUserId, $fromUserId]);
    $moved = $upd->rowCount();
    if ($moved < 1) {
        throw new RuntimeException('No login methods on user id ' . $fromUserId . ' to move.');
    }

    return $moved;
}

/** Retire an account (admin or member) without wiping matches/history. */
function promote_admin_soft_retire(int $userId): void
{
    $st = db()->prepare('SELECT id, deleted_at FROM users WHERE id = ? LIMIT 1');
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['deleted_at'] !== null) {
        return;
    }
    if (totp_table_exists()) {
        totp_delete_for_user($userId);
    }
    $deletedName = promote_admin_deleted_username($userId);
    db()->prepare(
        'UPDATE users SET is_admin = 0, username = ?, password_hash = NULL,
         session_version = session_version + 1, deleted_at = NOW() WHERE id = ?'
    )->execute([$deletedName, $userId]);
}

/**
 * Promote a member to admin and retire the previous admin account.
 *
 * @param list<int> $moveIdentityFromUserIds Try in order if the new admin has no login methods yet.
 * @param list<int> $cleanupUserIds Soft-retire after identities were moved off (empty members).
 *
 * @return array{moved_identities:int,promoted_id:int,retired_id:int,cleaned:list<int>}
 */
function promote_admin_replace(
    int $newAdminUserId,
    int $retireAdminUserId,
    array $moveIdentityFromUserIds = [],
    array $cleanupUserIds = []
): array {
    if (!identity_table_ready()) {
        throw new RuntimeException('Run migration_user_identities.sql first.');
    }
    if ($newAdminUserId === $retireAdminUserId) {
        throw new RuntimeException('New admin and retire admin must be different users.');
    }

    $newAdmin = promote_admin_load_user($newAdminUserId);
    $oldAdmin = promote_admin_load_user($retireAdminUserId);
    if ($newAdmin === null || $newAdmin['deleted_at'] !== null) {
        throw new RuntimeException('New admin user not found or deleted.');
    }
    if ($oldAdmin === null || $oldAdmin['deleted_at'] !== null) {
        throw new RuntimeException('Retire admin user not found or deleted.');
    }
    if ($oldAdmin['is_admin'] !== 1) {
        throw new RuntimeException('Retire target (id ' . $retireAdminUserId . ') is not an admin.');
    }
    if ($newAdmin['is_admin'] === 1 && $newAdmin['identity_count'] > 0) {
        throw new RuntimeException('User id ' . $newAdminUserId . ' is already admin with login methods.');
    }

    $moved = 0;
    if ($newAdmin['identity_count'] < 1) {
        $fromId = 0;
        foreach ($moveIdentityFromUserIds as $candidate) {
            $candidate = (int) $candidate;
            if ($candidate < 1 || $candidate === $newAdminUserId) {
                continue;
            }
            $donor = promote_admin_load_user($candidate);
            if ($donor !== null && $donor['deleted_at'] === null && $donor['identity_count'] > 0) {
                $fromId = $candidate;
                break;
            }
        }
        if ($fromId < 1 && $oldAdmin['identity_count'] > 0) {
            $fromId = $retireAdminUserId;
        }
        if ($fromId < 1) {
            throw new RuntimeException(
                'New admin has no login methods. Create the member account on the site first (passkey, or Google/Facebook if on), '
                . 'or pass --move-identities-from=USER_ID.'
            );
        }
        $moved = promote_admin_move_identities($newAdminUserId, $fromId);
        $newAdmin['identity_count'] = $moved;
    }

    if ($newAdmin['identity_count'] < 1) {
        throw new RuntimeException('New admin still has no login methods after move.');
    }

    db()->prepare(
        'UPDATE users SET is_admin = 1, session_version = session_version + 1 WHERE id = ? AND deleted_at IS NULL'
    )->execute([$newAdminUserId]);

    promote_admin_soft_retire($retireAdminUserId);

    $cleaned = [];
    foreach ($cleanupUserIds as $cleanupId) {
        $cleanupId = (int) $cleanupId;
        if ($cleanupId < 1 || $cleanupId === $newAdminUserId || $cleanupId === $retireAdminUserId) {
            continue;
        }
        $c = promote_admin_load_user($cleanupId);
        if ($c === null || $c['deleted_at'] !== null || $c['is_admin'] === 1) {
            continue;
        }
        if ($c['identity_count'] > 0) {
            continue;
        }
        promote_admin_soft_retire($cleanupId);
        $cleaned[] = $cleanupId;
    }

    return [
        'moved_identities' => $moved,
        'promoted_id' => $newAdminUserId,
        'retired_id' => $retireAdminUserId,
        'cleaned' => $cleaned,
    ];
}

function require_promote_admin_token(): void
{
    if (!defined('SETUP_TOKEN') || SETUP_TOKEN === '') {
        http_response_code(503);
        exit('Not configured (SETUP_TOKEN missing in config.local.php).');
    }
    if (isset($_GET['token']) && setup_token_valid((string) $_GET['token'])) {
        $_SESSION['promote_admin_token'] = '1';
    }
    if (empty($_SESSION['promote_admin_token'])) {
        http_response_code(404);
        exit('Not found.');
    }
}
