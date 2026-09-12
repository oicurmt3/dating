<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/profile_storage.php';
require_once __DIR__ . '/distance.php';

function matching_distance_km(array $viewer, array $candidate): ?float
{
    return distance_between_users($viewer, $candidate);
}

function matching_passes_hard_filters(array $viewer, array $candidate, array $matchPrefs): bool
{
    if (!looking_for_compatible(
        $viewer['gender'],
        $viewer['looking_for'],
        $candidate['gender'],
        $candidate['looking_for']
    )) {
        return false;
    }

    if (profile_children_conflict($viewer, $candidate)) {
        return false;
    }

    $maxKm = (int) ($viewer['pref_distance_km'] ?? 50);
    $dist = matching_distance_km($viewer, $candidate);
    if ($dist !== null && $dist > $maxKm) {
        return false;
    }

    foreach ($matchPrefs as $field => $slugs) {
        if (!is_array($slugs)) {
            continue;
        }
        foreach ($slugs as $slug => $mode) {
            if ($mode !== 'never') {
                continue;
            }
            if ($slug === profile_prefer_not_say()) {
                continue;
            }
            if (profile_user_has_self_slug($candidate, $field, $slug)) {
                return false;
            }
        }
    }

    foreach ($matchPrefs as $field => $slugs) {
        if (!is_array($slugs)) {
            continue;
        }
        foreach ($slugs as $slug => $mode) {
            if ($mode !== 'hard') {
                continue;
            }
            if (!profile_user_has_self_slug($candidate, $field, $slug)) {
                return false;
            }
        }
    }

    return true;
}

function matching_age_score(array $viewer, array $candidate): float
{
    $age = (int) ($candidate['age'] ?? 0);
    $min = (int) ($viewer['pref_age_min'] ?? 18);
    $max = (int) ($viewer['pref_age_max'] ?? 99);
    if ($age >= $min && $age <= $max) {
        return 1.0;
    }
    return 0.3;
}

function matching_overlap_score(array $a, array $b, int $cap): float
{
    if ($a === [] || $b === []) {
        return 0.0;
    }
    $inter = array_intersect($a, $b);
    if ($cap > 0) {
        return min(1.0, count($inter) / $cap);
    }
    $denom = max(count($a), count($b), 1);
    return count($inter) / $denom;
}

function matching_prefer_overlap_score(array $viewer, array $candidate, array $matchPrefs): float
{
    $total = 0;
    $hits = 0;
    foreach ($matchPrefs as $field => $slugs) {
        if (!is_array($slugs)) {
            continue;
        }
        foreach ($slugs as $slug => $mode) {
            if ($mode === 'prefer') {
                $total++;
                if (profile_user_has_self_slug($candidate, $field, $slug)) {
                    $hits++;
                }
            } elseif ($mode === 'prefer_not') {
                $total++;
                if (!profile_user_has_self_slug($candidate, $field, $slug)) {
                    $hits++;
                }
            }
        }
    }
    if ($total === 0) {
        return 0.5;
    }
    return $hits / $total;
}

function matching_field_compat_best(string $field, array $viewer, array $candidate): ?float
{
    $viewerVals = profile_self_values($viewer, $field);
    $candVals = profile_self_values($candidate, $field);
    if ($viewerVals === [] || $candVals === []) {
        return null;
    }
    $best = 0.0;
    foreach ($viewerVals as $v) {
        foreach ($candVals as $c) {
            $best = max($best, profile_enum_compat_score($field, $v, $c));
        }
    }
    return $best;
}

function matching_component_score(string $key, array $viewer, array $candidate): ?float
{
    $component = profile_catalog_component($key);
    if ($component === null || (int) ($component['active'] ?? 0) !== 1) {
        return null;
    }

    $fieldKeys = $component['field_keys'] ?? [];
    if (!is_array($fieldKeys)) {
        $fieldKeys = [];
    }

    if ($key === 'interests') {
        $cap = profile_catalog_interests_cap();
        return matching_overlap_score(
            profile_self_values($viewer, 'interests'),
            profile_self_values($candidate, 'interests'),
            $cap
        );
    }

    if ($fieldKeys === []) {
        return null;
    }

    $parts = [];
    foreach ($fieldKeys as $field) {
        $score = matching_field_compat_best((string) $field, $viewer, $candidate);
        if ($score !== null) {
            $parts[] = $score;
        }
    }
    return $parts === [] ? null : array_sum($parts) / count($parts);
}

function compute_match_score(array $viewer, array $candidate, ?array $matchPrefs = null): int
{
    $matchPrefs = $matchPrefs ?? ($viewer['match_options'] ?? profile_load_match_option_prefs((int) $viewer['id']));
    $weights = profile_score_weights();
    $totalWeight = 0.0;
    $weighted = 0.0;

    $ageScore = matching_age_score($viewer, $candidate);
    $weighted += $ageScore * 0.08;
    $totalWeight += 0.08;

    $preferScore = matching_prefer_overlap_score($viewer, $candidate, $matchPrefs);
    $w = $weights['match_prefer_overlap'] ?? 0;
    if ($w > 0) {
        $totalWeight += $w;
        $weighted += $preferScore * $w;
    }

    foreach (profile_catalog_components(true) as $component) {
        $componentKey = (string) $component['component_key'];
        if ($componentKey === 'match_prefer_overlap') {
            continue;
        }
        $w = (float) ($component['weight'] ?? 0);
        if ($w <= 0) {
            continue;
        }
        $score = matching_component_score($componentKey, $viewer, $candidate);
        if ($score === null) {
            continue;
        }
        $totalWeight += $w;
        $weighted += $score * $w;
    }

    if ($totalWeight <= 0) {
        return 50;
    }
    return (int) round(($weighted / $totalWeight) * 100);
}

function directory_sort_query(string $sort, int $page = 0): string
{
    $params = [];
    if ($sort === 'distance') {
        $params['sort'] = 'distance';
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return $params === [] ? '' : '?' . http_build_query($params);
}

function matching_prepare_candidate(array $row): array
{
    $userId = (int) $row['id'];
    $self = profile_load_self_values_with_enum_fallback($userId, $row);
    foreach ($self as $field => $values) {
        $row[$field] = $values;
    }
    return $row;
}

function matching_sort_results(array $results, string $sort): array
{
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
    usort($results, static fn(array $a, array $b): int => ($b['match_score'] ?? 0) <=> ($a['match_score'] ?? 0));
    return $results;
}

function matching_filter_and_score(array $viewer, array $candidates, string $sort = 'match'): array
{
    $viewer = profile_attach_extras($viewer);
    $matchPrefs = $viewer['match_options'];

    $results = [];
    foreach ($candidates as $row) {
        $candidate = matching_prepare_candidate($row);
        if (!matching_passes_hard_filters($viewer, $candidate, $matchPrefs)) {
            continue;
        }
        $candidate['match_score'] = compute_match_score($viewer, $candidate, $matchPrefs);
        $candidate['distance_km'] = matching_distance_km($viewer, $candidate);
        $results[] = $candidate;
    }

    return matching_sort_results($results, $sort);
}
