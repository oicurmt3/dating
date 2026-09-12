<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/profile_storage.php';
require_once __DIR__ . '/matching.php';

function profile_teaser_max_labels(): int
{
    return defined('PROFILE_TEASER_MAX_LABELS') ? max(1, (int) PROFILE_TEASER_MAX_LABELS) : 6;
}

function profile_match_pool_min_candidates(): int
{
    return defined('PROFILE_AI_POOL_MIN_CANDIDATES') ? max(1, (int) PROFILE_AI_POOL_MIN_CANDIDATES) : 3;
}

function profile_match_pool_max_candidates(): int
{
    return defined('PROFILE_AI_POOL_MAX_CANDIDATES') ? max(10, (int) PROFILE_AI_POOL_MAX_CANDIDATES) : 80;
}

function profile_match_pool_majority_ratio(): float
{
    $ratio = defined('PROFILE_AI_POOL_MAJORITY_RATIO') ? (float) PROFILE_AI_POOL_MAJORITY_RATIO : 0.5;
    return max(0.1, min(0.95, $ratio));
}

function profile_compatible_candidate_rows(int $userId): array
{
    if ($userId <= 0) {
        return [];
    }
    $limit = profile_match_pool_max_candidates();
    $listSql = 'SELECT u.id, u.username, u.age, u.suburb, u.lat, u.lng, u.gender, u.looking_for,
        u.profile_tier, u.pref_age_min, u.pref_age_max, u.pref_distance_km
        FROM users u
        WHERE u.id != ?
        AND u.deleted_at IS NULL
        AND u.suburb != ""
        AND u.profile_tier >= 1
        AND u.last_active > DATE_SUB(NOW(), INTERVAL ? DAY)
        ' . sql_exclude_admin_users('u') . '
        AND NOT EXISTS (
            SELECT 1 FROM blocks b
            WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
               OR (b.blocker_id = u.id AND b.blocked_id = ?)
        )
        ORDER BY u.last_active DESC
        LIMIT ' . $limit;
    $stmt = db()->prepare($listSql);
    $stmt->execute([$userId, INACTIVE_HIDE_DAYS, $userId, $userId]);
    return $stmt->fetchAll();
}

/**
 * About-me slugs where a majority of compatible matches mark prefer/hard on the same option.
 *
 * @return array<string, array<string, true>>
 */
function profile_match_pool_majority_map(array $user): array
{
    if (!profile_matching_enabled()) {
        return [];
    }

    static $cache = [];
    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0) {
        return [];
    }
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }

    $viewer = profile_attach_extras($user);
    $viewerPrefs = $viewer['match_options'] ?? profile_load_match_option_prefs($userId);
    $matchedIds = [];
    foreach (profile_compatible_candidate_rows($userId) as $row) {
        $candidate = matching_prepare_candidate($row);
        if (!matching_passes_hard_filters($viewer, $candidate, $viewerPrefs)) {
            continue;
        }
        $matchedIds[] = (int) $candidate['id'];
    }

    if (count($matchedIds) < profile_match_pool_min_candidates()) {
        $cache[$userId] = [];
        return [];
    }

    $bulkPrefs = profile_load_match_option_prefs_bulk($matchedIds);
    $counts = [];
    foreach ($matchedIds as $candidateId) {
        $opts = $bulkPrefs[$candidateId] ?? [];
        foreach (profile_self_fields() as $field) {
            foreach ($opts[$field] ?? [] as $slug => $mode) {
                if ($mode === 'prefer' || $mode === 'hard') {
                    $counts[$field][$slug] = ($counts[$field][$slug] ?? 0) + 1;
                }
            }
        }
    }

    $total = count($matchedIds);
    $threshold = $total * profile_match_pool_majority_ratio();
    $map = [];
    foreach ($counts as $field => $slugs) {
        foreach ($slugs as $slug => $count) {
            if ($count > $threshold && profile_user_has_self_slug($user, $field, $slug)) {
                $map[$field][$slug] = true;
            }
        }
    }

    $cache[$userId] = $map;
    return $map;
}

/**
 * Field keys ordered by score-component weight (higher first), then catalog sort_order.
 *
 * @return list<string>
 */
function profile_teaser_field_order(): array
{
    static $order = null;
    if ($order !== null) {
        return $order;
    }

    $fieldWeight = [];
    foreach (profile_catalog_fields(true) as $fieldMeta) {
        $key = (string) ($fieldMeta['field_key'] ?? '');
        if ($key !== '') {
            $fieldWeight[$key] = 0.0;
        }
    }

    $components = profile_catalog_load()['components'] ?? [];
    usort($components, static function (array $a, array $b): int {
        $wb = (float) ($b['weight'] ?? 0);
        $wa = (float) ($a['weight'] ?? 0);
        return $wb <=> $wa ?: ((int) ($a['sort_order'] ?? 0) <=> (int) ($b['sort_order'] ?? 0));
    });
    $rank = 1000;
    foreach ($components as $component) {
        if (!(int) ($component['active'] ?? 1)) {
            continue;
        }
        $keys = $component['field_keys'] ?? [];
        if (!is_array($keys)) {
            continue;
        }
        foreach ($keys as $fieldKey) {
            $fieldKey = (string) $fieldKey;
            if ($fieldKey !== '' && isset($fieldWeight[$fieldKey]) && $fieldWeight[$fieldKey] === 0.0) {
                $fieldWeight[$fieldKey] = (float) $rank;
                $rank--;
            }
        }
    }

    $catalogOrder = [];
    foreach (profile_catalog_fields(true) as $fieldMeta) {
        $catalogOrder[(string) ($fieldMeta['field_key'] ?? '')] = (int) ($fieldMeta['sort_order'] ?? 0);
    }

    $fields = array_keys($fieldWeight);
    usort($fields, static function (string $a, string $b) use ($fieldWeight, $catalogOrder): int {
        $wa = $fieldWeight[$a] ?? 0.0;
        $wb = $fieldWeight[$b] ?? 0.0;
        if ($wa !== $wb) {
            return $wb <=> $wa;
        }
        $oa = $catalogOrder[$a] ?? 9999;
        $ob = $catalogOrder[$b] ?? 9999;
        return $oa <=> $ob ?: strcmp($a, $b);
    });

    $order = $fields;
    return $order;
}

function profile_teaser_catalog_fallback(array $user): string
{
    $parts = [];
    foreach (profile_catalog_fields(true) as $fieldMeta) {
        if (count($parts) >= 4) {
            break;
        }
        $field = (string) ($fieldMeta['field_key'] ?? '');
        foreach (profile_public_self_slugs($user, $field) as $slug) {
            $parts[] = profile_option_label($field, $slug);
            if (count($parts) >= 4) {
                break 2;
            }
        }
    }
    return implode(', ', $parts);
}

function profile_public_weighted_teaser(array $user): string
{
    $matchOptions = $user['match_options'] ?? [];
    if ($matchOptions === [] && (int) ($user['id'] ?? 0) > 0) {
        $matchOptions = profile_load_match_option_prefs((int) $user['id']);
    }
    $poolMajority = profile_match_pool_majority_map($user);
    $seen = [];
    $parts = [];
    $max = profile_teaser_max_labels();

    $append = static function (string $field, string $slug) use (&$parts, &$seen, $max): void {
        if (count($parts) >= $max) {
            return;
        }
        $key = $field . ':' . $slug;
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $parts[] = profile_option_label($field, $slug);
    };

    foreach (profile_teaser_field_order() as $field) {
        foreach (profile_public_self_slugs($user, $field) as $slug) {
            $mode = profile_sanitize_match_mode($matchOptions[$field][$slug] ?? 'ignore');
            if ($mode === 'prefer' || $mode === 'hard') {
                $append($field, $slug);
            }
        }
    }

    foreach (profile_teaser_field_order() as $field) {
        foreach (profile_public_self_slugs($user, $field) as $slug) {
            if (!isset($poolMajority[$field][$slug])) {
                continue;
            }
            $mode = profile_sanitize_match_mode($matchOptions[$field][$slug] ?? 'ignore');
            if ($mode === 'prefer' || $mode === 'hard') {
                continue;
            }
            $append($field, $slug);
        }
    }

    foreach (profile_teaser_field_order() as $field) {
        foreach (profile_public_self_slugs($user, $field) as $slug) {
            $mode = profile_sanitize_match_mode($matchOptions[$field][$slug] ?? 'ignore');
            if ($mode === 'prefer' || $mode === 'hard') {
                continue;
            }
            if (isset($poolMajority[$field][$slug])) {
                continue;
            }
            $append($field, $slug);
        }
    }

    if ($parts !== []) {
        return implode(', ', $parts);
    }

    $fallback = profile_teaser_catalog_fallback($user);
    if ($fallback !== '') {
        return $fallback;
    }

    $line = profile_summary_line($user);
    return str_replace(' · ', ', ', $line);
}
