<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/profile_schema.php';

/** @return list<string> */
function profile_hard_rule_types(): array
{
    return [
        'field_pair_conflict',
        'gender_looking_for',
        'age_range',
        'distance',
        'user_never',
        'user_essential',
    ];
}

function profile_hard_rule_type_label(string $type): string
{
    return match ($type) {
        'gender_looking_for' => 'Gender & looking-for',
        'age_range' => 'Age range',
        'distance' => 'Max distance',
        'user_never' => 'Deal breaker (Never)',
        'user_essential' => 'Essential (must-have)',
        default => 'Field clash (option pairs)',
    };
}

function profile_hard_rule_category(string $type): string
{
    return match ($type) {
        'gender_looking_for', 'age_range', 'distance' => 'basics',
        'user_essential', 'user_never' => 'member_prefs',
        default => 'field_clash',
    };
}

function profile_hard_rule_category_label(string $category): string
{
    return match ($category) {
        'basics' => 'Gender, age & distance',
        'member_prefs' => 'Essential & Deal breaker',
        default => 'Field clash',
    };
}

function profile_hard_rule_category_description(string $category): string
{
    return match ($category) {
        'basics' => 'Built-in member fields: gender, looking-for, age range, and max-distance slider. Turn each rule on or off — members set the values on Profile / setup.',
        'member_prefs' => 'Uses each member\'s Essential (green) and Deal breaker (red) choices on Profile. Applies across all trait fields — nothing to configure per field here.',
        default => 'Site-defined clashes: hide pairs when one person has option A and the other has option B on the same field. Add and edit rules below.',
    };
}

/** @return list<string> */
function profile_hard_rule_category_order(): array
{
    return ['basics', 'member_prefs', 'field_clash'];
}

function profile_hard_rule_type_is_fixed(string $type): bool
{
    return in_array($type, ['gender_looking_for', 'age_range', 'distance', 'user_essential', 'user_never'], true);
}

/**
 * @param list<array<string,mixed>> $rules
 * @return array<string, list<array<string,mixed>>>
 */
function profile_hard_rules_grouped_by_category(array $rules): array
{
    $grouped = array_fill_keys(profile_hard_rule_category_order(), []);
    foreach ($rules as $rule) {
        $config = $rule['config_json'] ?? [];
        if (!is_array($config)) {
            $config = [];
        }
        $category = profile_hard_rule_category(profile_hard_rule_type($config));
        $grouped[$category][] = $rule;
    }
    return $grouped;
}

function profile_hard_rule_type(array $config): string
{
    $type = (string) ($config['type'] ?? '');
    if ($type === 'age') {
        $type = 'age_range';
    }
    if ($type !== '' && in_array($type, profile_hard_rule_types(), true)) {
        return $type;
    }
    if (($config['field'] ?? '') !== '' && !empty($config['pairs'])) {
        return 'field_pair_conflict';
    }
    return 'field_pair_conflict';
}

/** @return list<array{rule_key:string,label:string,active:int,config_json:array}> */
function profile_hard_rules_default_seed(): array
{
    return [
        [
            'rule_key' => 'gender_looking_for',
            'label' => 'Gender & looking-for must match',
            'active' => 1,
            'config_json' => ['type' => 'gender_looking_for'],
        ],
        [
            'rule_key' => 'age_range',
            'label' => 'Within age range',
            'active' => 1,
            'config_json' => ['type' => 'age_range'],
        ],
        [
            'rule_key' => 'distance_max',
            'label' => 'Within max distance',
            'active' => 1,
            'config_json' => ['type' => 'distance'],
        ],
        [
            'rule_key' => 'user_never',
            'label' => 'Hide Deal breaker traits',
            'active' => 1,
            'config_json' => ['type' => 'user_never'],
        ],
        [
            'rule_key' => 'user_essential',
            'label' => 'Require Essential traits',
            'active' => 1,
            'config_json' => ['type' => 'user_essential'],
        ],
        [
            'rule_key' => 'children_conflict',
            'label' => 'Children: want vs don\'t want',
            'active' => 1,
            'config_json' => [
                'type' => 'field_pair_conflict',
                'field' => 'children',
                'pairs' => [['dont_want', 'want']],
            ],
        ],
    ];
}

function matching_hard_rule_blocks(
    string $type,
    array $config,
    array $viewer,
    array $candidate,
    array $matchPrefs
): bool {
    switch ($type) {
        case 'gender_looking_for':
            return !looking_for_compatible(
                (string) ($viewer['gender'] ?? ''),
                (string) ($viewer['looking_for'] ?? ''),
                (string) ($candidate['gender'] ?? ''),
                (string) ($candidate['looking_for'] ?? '')
            );
        case 'age_range':
            return age_range_blocks_candidate($viewer, $candidate);
        case 'distance':
            $maxKm = (int) ($viewer['pref_distance_km'] ?? 50);
            if (!function_exists('matching_distance_km')) {
                require_once __DIR__ . '/distance.php';
            }
            $dist = distance_between_users($viewer, $candidate);
            return $dist !== null && $dist > $maxKm;
        case 'user_never':
            foreach ($matchPrefs as $field => $slugs) {
                if (!is_array($slugs)) {
                    continue;
                }
                foreach ($slugs as $slug => $mode) {
                    if ($mode !== 'never' || $slug === profile_prefer_not_say()) {
                        continue;
                    }
                    if (profile_user_has_self_slug($candidate, (string) $field, (string) $slug)) {
                        return true;
                    }
                }
            }
            return false;
        case 'user_essential':
            foreach ($matchPrefs as $field => $slugs) {
                if (!is_array($slugs)) {
                    continue;
                }
                foreach ($slugs as $slug => $mode) {
                    if ($mode !== 'hard') {
                        continue;
                    }
                    if (!profile_user_has_self_slug($candidate, (string) $field, (string) $slug)) {
                        return true;
                    }
                }
            }
            return false;
        case 'field_pair_conflict':
        default:
            return matching_field_pair_conflict($config, $viewer, $candidate);
    }
}

function matching_field_pair_conflict(array $config, array $viewer, array $candidate): bool
{
    $field = (string) ($config['field'] ?? '');
    $pairs = $config['pairs'] ?? [];
    if ($field === '' || !is_array($pairs)) {
        return false;
    }
    $viewerVals = profile_self_values($viewer, $field);
    $candVals = profile_self_values($candidate, $field);
    foreach ($pairs as $pair) {
        if (!is_array($pair) || count($pair) !== 2) {
            continue;
        }
        [$slugA, $slugB] = $pair;
        if (in_array($slugA, $viewerVals, true) && in_array($slugB, $candVals, true)) {
            return true;
        }
        if (in_array($slugA, $candVals, true) && in_array($slugB, $viewerVals, true)) {
            return true;
        }
    }
    return false;
}

function matching_passes_catalog_hard_rules(array $viewer, array $candidate, array $matchPrefs, array $skipTypes = []): bool
{
    foreach (profile_catalog_hard_rules(true) as $rule) {
        $config = $rule['config_json'] ?? [];
        if (!is_array($config)) {
            $config = [];
        }
        $type = profile_hard_rule_type($config);
        if ($skipTypes !== [] && in_array($type, $skipTypes, true)) {
            continue;
        }
        if (matching_hard_rule_blocks($type, $config, $viewer, $candidate, $matchPrefs)) {
            return false;
        }
    }
    return true;
}

/** Candidate has a Me trait the viewer marked Deal breaker (never) on Profile. */
function matching_viewer_never_hits_candidate(array $viewer, array $candidate, array $matchPrefs): bool
{
    return matching_hard_rule_blocks('user_never', ['type' => 'user_never'], $viewer, $candidate, $matchPrefs);
}

/** @param array<string, array<string, string>> $matchPrefs */
function matching_viewer_has_deal_breaker_prefs(array $matchPrefs): bool
{
    foreach ($matchPrefs as $slugs) {
        if (!is_array($slugs)) {
            continue;
        }
        foreach ($slugs as $slug => $mode) {
            if ($mode === 'never' && $slug !== profile_prefer_not_say()) {
                return true;
            }
        }
    }
    return false;
}
