<?php
declare(strict_types=1);

/**
 * Structured profile field catalog — reads from DB via profile_catalog.php with legacy fallback.
 */

require_once __DIR__ . '/profile_catalog.php';

function profile_prefer_not_say(): string
{
    return 'prefer_not_say';
}

function profile_match_modes(): array
{
    return ['hard', 'prefer', 'prefer_not', 'ignore', 'never'];
}

function profile_match_mode_label(string $mode): string
{
    $labels = [
        'hard' => 'Essential',
        'prefer' => 'Prefer',
        'prefer_not' => 'Prefer not',
        'ignore' => 'No preference',
        'never' => 'Deal breaker',
    ];
    return $labels[$mode] ?? $mode;
}

function profile_enum_options(): array
{
    $out = [];
    foreach (profile_catalog_fields(true) as $field) {
        if (($field['field_type'] ?? '') !== 'enum') {
            continue;
        }
        $out[$field['field_key']] = profile_catalog_options_for_field($field['field_key'], true);
    }
    return $out;
}

function profile_chip_options(): array
{
    $out = [];
    foreach (profile_catalog_fields(true) as $field) {
        if (($field['field_type'] ?? '') !== 'chip') {
            continue;
        }
        $out[$field['field_key']] = profile_catalog_options_for_field($field['field_key'], true);
    }
    return $out;
}

function profile_self_limits(): array
{
    $limits = [];
    foreach (profile_catalog_fields(true) as $field) {
        $max = (int) ($field['max_selections'] ?? 0);
        if ($max > 0) {
            $limits[$field['field_key']] = $max;
        }
    }
    return $limits;
}

function profile_core_enum_fields(): array
{
    $fields = [];
    foreach (profile_catalog_fields(true) as $field) {
        if (($field['field_type'] ?? '') === 'enum' && ($field['tier'] ?? '') === 'core') {
            $fields[] = $field['field_key'];
        }
    }
    return $fields;
}

function profile_core_fields(): array
{
    return profile_catalog_field_keys_for_tier('core', true);
}

function profile_advanced_enum_fields(): array
{
    $fields = [];
    foreach (profile_catalog_fields(true) as $field) {
        if (($field['field_type'] ?? '') === 'enum' && ($field['tier'] ?? '') === 'advanced') {
            $fields[] = $field['field_key'];
        }
    }
    return $fields;
}

function profile_advanced_fields(): array
{
    return profile_catalog_field_keys_for_tier('advanced', true);
}

function profile_all_enum_fields(): array
{
    return array_merge(profile_core_enum_fields(), profile_advanced_enum_fields());
}

function profile_self_fields(): array
{
    $fields = [];
    foreach (profile_catalog_fields(true) as $field) {
        $fields[] = $field['field_key'];
    }
    return $fields;
}

function profile_field_options(string $field): array
{
    return profile_catalog_options_for_field($field, true);
}

function profile_self_option_valid(string $field, string $slug): bool
{
    return isset(profile_field_options($field)[$slug]);
}

function profile_sanitize_self_values(string $field, array $raw): array
{
    $limit = profile_self_limits()[$field] ?? 0;
    $clean = [];
    foreach ($raw as $slug) {
        $slug = trim((string) $slug);
        if ($slug !== '' && profile_self_option_valid($field, $slug)) {
            $clean[$slug] = true;
        }
        if ($limit > 0 && count($clean) >= $limit) {
            break;
        }
    }
    return array_keys($clean);
}

function profile_field_label(string $field): string
{
    $catalogField = profile_catalog_field($field);
    if ($catalogField !== null) {
        return (string) $catalogField['label'];
    }
    $labels = [
        'age_range' => 'Age range',
        'distance' => 'Distance',
    ];
    return $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
}

function profile_option_label(string $field, string $slug): string
{
    return profile_field_options($field)[$slug] ?? $slug;
}

function profile_sanitize_match_mode(?string $mode): string
{
    $mode = trim((string) $mode);
    return in_array($mode, profile_match_modes(), true) ? $mode : 'ignore';
}

function profile_personality_compat_score(string $a, string $b): float
{
    return profile_catalog_compat_score('personality', $a, $b);
}

function profile_behaviour_compat_score(string $a, string $b): float
{
    return profile_catalog_compat_score('smoking', $a, $b);
}

function profile_enum_compat_score(string $field, string $a, string $b): float
{
    return profile_catalog_compat_score($field, $a, $b);
}

function profile_self_values(array $user, string $field): array
{
    $values = $user[$field] ?? [];
    return is_array($values) ? $values : [];
}

function profile_user_has_self_slug(array $user, string $field, string $slug): bool
{
    return in_array($slug, profile_self_values($user, $field), true);
}

function profile_children_conflict(array $viewer, array $candidate): bool
{
    foreach (profile_catalog_hard_rules(true) as $rule) {
        $config = $rule['config_json'] ?? [];
        $field = (string) ($config['field'] ?? '');
        $pairs = $config['pairs'] ?? [];
        if ($field === '') {
            continue;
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
    }
    return false;
}

/** Legacy tag slug → new structured slugs for migration */
function profile_legacy_tag_map(): array
{
    return [
        'fitness' => ['interests' => 'fitness'],
        'travel' => ['interests' => 'travel'],
        'music' => ['interests' => 'music'],
        'gaming' => ['interests' => 'gaming'],
        'cooking' => ['interests' => 'cooking'],
        'outdoors' => ['interests' => 'outdoors'],
        'movies' => ['interests' => 'movies'],
        'reading' => ['interests' => 'reading'],
        'sports' => ['interests' => 'sports'],
        'afl' => ['interests' => 'sports'],
        'cricket' => ['interests' => 'sports'],
        'hiking' => ['interests' => 'outdoors'],
        'camping' => ['interests' => 'outdoors'],
        'surfing' => ['interests' => 'outdoors'],
        'beach' => ['interests' => 'outdoors'],
        'yoga' => ['interests' => 'fitness'],
        'non_drinker' => ['alcohol' => 'none'],
        'no_kids' => ['children_future' => 'dont_want'],
        'kids_ok' => ['children_future' => 'open'],
        'introvert' => ['personality' => 'introvert'],
        'extrovert' => ['personality' => 'extrovert'],
        'homebody' => ['lifestyle_pattern' => 'homebody'],
        'active' => ['activity_level' => 'high'],
        'early_bird' => ['lifestyle_pattern' => 'balanced'],
        'night_owl' => ['lifestyle_pattern' => 'outgoing'],
    ];
}

function profile_score_weights(): array
{
    $weights = [];
    foreach (profile_catalog_components(true) as $component) {
        $weights[$component['component_key']] = (float) $component['weight'];
    }
    if ($weights === []) {
        return [
            'match_prefer_overlap' => 0.25,
            'lifestyle_alignment' => 0.20,
            'interests' => 0.20,
            'personality' => 0.10,
            'behavioural' => 0.15,
            'advanced' => 0.10,
        ];
    }
    return $weights;
}
