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
        'distance',
        'user_never',
        'user_essential',
    ];
}

function profile_hard_rule_type_label(string $type): string
{
    return match ($type) {
        'gender_looking_for' => 'Gender & looking-for',
        'distance' => 'Max distance',
        'user_never' => 'Deal breaker (Never)',
        'user_essential' => 'Essential (must-have)',
        default => 'Field clash (option pairs)',
    };
}

function profile_hard_rule_type(array $config): string
{
    $type = (string) ($config['type'] ?? '');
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
            'rule_key' => 'children_future_conflict',
            'label' => 'Children future: want vs don\'t want',
            'active' => 1,
            'config_json' => [
                'type' => 'field_pair_conflict',
                'field' => 'children_future',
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

function matching_passes_catalog_hard_rules(array $viewer, array $candidate, array $matchPrefs): bool
{
    if (function_exists('matching_passes_hide_rules')) {
        return matching_passes_hide_rules($viewer, $candidate, $matchPrefs);
    }
    foreach (profile_catalog_hard_rules(true) as $rule) {
        $config = $rule['config_json'] ?? [];
        if (!is_array($config)) {
            $config = [];
        }
        $type = profile_hard_rule_type($config);
        if (matching_hard_rule_blocks($type, $config, $viewer, $candidate, $matchPrefs)) {
            return false;
        }
    }
    return true;
}
