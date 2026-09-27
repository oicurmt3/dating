<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/profile_storage.php';
require_once __DIR__ . '/profile_hard_rules.php';
require_once __DIR__ . '/distance.php';

/**
 * @param array<string, list<string>>|null $selfValues Preloaded from profile_load_self_values_bulk()
 */
function directory_prepare_candidate(array $row, ?array $selfValues = null): array
{
    if ($selfValues === null) {
        $self = profile_load_self_values_with_enum_fallback((int) $row['id'], $row);
    } else {
        $self = profile_apply_enum_fallback_to_self($selfValues, $row);
    }
    foreach ($self as $field => $values) {
        $row[$field] = $values;
    }
    return $row;
}

function directory_distance_km(array $viewer, array $candidate): ?float
{
    return distance_between_users($viewer, $candidate);
}

function directory_match_mode_for_slug(array $matchPrefs, string $field, string $slug): ?string
{
    $mode = profile_sanitize_match_mode($matchPrefs[$field][$slug] ?? 'ignore');
    if (in_array($mode, ['hard', 'prefer', 'prefer_not'], true)) {
        return $mode;
    }
    return null;
}

function directory_option_chip_class(array $matchPrefs, string $field, string $slug): ?string
{
    $mode = directory_match_mode_for_slug($matchPrefs, $field, $slug);
    if ($mode === null) {
        return null;
    }
    return 'pref-chip-' . $mode;
}

/** @return array{hard:int,prefer:int,prefer_not:int} */
function directory_pref_tally(array $candidate, array $matchPrefs): array
{
    $tally = ['hard' => 0, 'prefer' => 0, 'prefer_not' => 0];
    foreach (profile_self_fields() as $field) {
        foreach (profile_self_values($candidate, $field) as $slug) {
            if ($slug === profile_prefer_not_say()) {
                continue;
            }
            $mode = directory_match_mode_for_slug($matchPrefs, $field, $slug);
            if ($mode === null) {
                continue;
            }
            if ($mode === 'hard') {
                $tally['hard']++;
            } elseif ($mode === 'prefer') {
                $tally['prefer']++;
            } else {
                $tally['prefer_not']++;
            }
        }
    }
    return $tally;
}

function directory_passes_hard_rules(array $viewer, array $candidate, array $matchPrefs): bool
{
    return matching_passes_catalog_hard_rules($viewer, $candidate, $matchPrefs);
}

function directory_filter_candidates(array $viewer, array $rows): array
{
    $viewer = profile_attach_extras($viewer);
    $matchPrefs = $viewer['match_options'] ?? profile_load_match_option_prefs((int) ($viewer['id'] ?? 0));
    $candidateIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
    $selfByUserId = profile_load_self_values_bulk($candidateIds);
    $results = [];
    foreach ($rows as $row) {
        if (!user_is_matchable_member($row)) {
            continue;
        }
        $uid = (int) $row['id'];
        $candidate = directory_prepare_candidate($row, $selfByUserId[$uid] ?? null);
        if (!directory_passes_hard_rules($viewer, $candidate, $matchPrefs)) {
            continue;
        }
        $candidate['distance_km'] = directory_distance_km($viewer, $candidate);
        $candidate['pref_tally'] = directory_pref_tally($candidate, $matchPrefs);
        if (isset($row['created_at'])) {
            $candidate['created_at'] = $row['created_at'];
        }
        if (isset($row['last_active'])) {
            $candidate['last_active'] = $row['last_active'];
        }
        $results[] = $candidate;
    }
    return $results;
}

function directory_normalize_sort(string $sort): string
{
    if (in_array($sort, ['active', 'new', 'distance'], true)) {
        return $sort;
    }
    if (in_array($sort, ['match', 'recent'], true)) {
        return 'active';
    }
    return 'active';
}

function directory_sort_candidates(array $results, string $sort): array
{
    $sort = directory_normalize_sort($sort);
    if ($sort === 'distance') {
        usort($results, static function (array $a, array $b): int {
            $da = $a['distance_km'] ?? null;
            $db = $b['distance_km'] ?? null;
            if ($da === null && $db === null) {
                return 0;
            }
            if ($da === null) {
                return 1;
            }
            if ($db === null) {
                return -1;
            }
            return $da <=> $db;
        });
        return $results;
    }
    if ($sort === 'new') {
        usort($results, static function (array $a, array $b): int {
            $ta = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
            $tb = strtotime((string) ($b['created_at'] ?? '')) ?: 0;
            return $tb <=> $ta;
        });
        return $results;
    }
    usort($results, static function (array $a, array $b): int {
        $ta = strtotime((string) ($a['last_active'] ?? '')) ?: 0;
        $tb = strtotime((string) ($b['last_active'] ?? '')) ?: 0;
        return $tb <=> $ta;
    });
    return $results;
}

function directory_sort_query(string $sort, int $page = 0): string
{
    $sort = directory_normalize_sort($sort);
    $params = [];
    if ($sort !== 'active') {
        $params['sort'] = $sort;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return $params === [] ? '' : '?' . http_build_query($params);
}
