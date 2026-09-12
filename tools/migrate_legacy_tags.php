<?php
declare(strict_types=1);

/**
 * Migrate legacy comma-separated interests tags to profile v3 structure.
 * Run once: php tools/migrate_legacy_tags.php
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/perth_suburbs.php';
require_once __DIR__ . '/../includes/profile_schema.php';
require_once __DIR__ . '/../includes/profile_storage.php';

$pdo = db();
$stmt = $pdo->query('SELECT id, interests, suburb, profile_tier FROM users WHERE deleted_at IS NULL');
$users = $stmt->fetchAll();
$map = profile_legacy_tag_map();

foreach ($users as $user) {
    $userId = (int) $user['id'];
    if ((int) ($user['profile_tier'] ?? 0) >= 1) {
        continue;
    }

    $legacy = array_filter(array_map('trim', explode(',', (string) $user['interests'])));
    if ($legacy === []) {
        continue;
    }

    $self = array_fill_keys(profile_self_fields(), []);
    foreach ($legacy as $slug) {
        if (!isset($map[$slug])) {
            continue;
        }
        foreach ($map[$slug] as $field => $value) {
            if (!profile_self_option_valid($field, $value)) {
                continue;
            }
            $self[$field][$value] = true;
        }
    }

    $selfOut = [];
    foreach ($self as $field => $set) {
        $selfOut[$field] = profile_sanitize_self_values($field, array_keys($set));
    }

    if ($selfOut['interests'] === []) {
        continue;
    }

    if ($user['suburb'] !== '') {
        $coords = wa_suburb_coords($user['suburb']);
        if ($coords !== null) {
            $pdo->prepare('UPDATE users SET lat = ?, lng = ?, profile_tier = 1 WHERE id = ?')
                ->execute([$coords[0], $coords[1], $userId]);
        } else {
            $pdo->prepare('UPDATE users SET profile_tier = 1 WHERE id = ?')->execute([$userId]);
        }
    } else {
        $pdo->prepare('UPDATE users SET profile_tier = 1 WHERE id = ?')->execute([$userId]);
    }

    profile_save_self_values($userId, $selfOut);
    fwrite(STDERR, "Migrated user $userId\n");
}

fwrite(STDERR, "Done.\n");
