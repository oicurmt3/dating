<?php
declare(strict_types=1);

/**
 * DB-backed profile catalog loader with legacy PHP fallback when tables are missing/empty.
 */

function profile_catalog_tables_exist(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $cols = db_table_columns('profile_fields');
        $exists = $cols !== [];
    } catch (Throwable $e) {
        $exists = false;
    }
    return $exists;
}

function profile_catalog_clear_cache(): void
{
    $GLOBALS['profile_catalog_cache'] = null;
    unset($GLOBALS['profile_matching_enabled']);
}

function profile_matching_settings_table_exists(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $exists = db_table_columns('profile_matching_settings') !== [];
    } catch (Throwable $e) {
        $exists = false;
    }
    return $exists;
}

function profile_matching_enabled(): bool
{
    if (array_key_exists('profile_matching_enabled', $GLOBALS)) {
        return (bool) $GLOBALS['profile_matching_enabled'];
    }
    if (!profile_matching_settings_table_exists()) {
        $GLOBALS['profile_matching_enabled'] = true;
        return true;
    }
    $stmt = db()->prepare(
        'SELECT setting_value FROM profile_matching_settings WHERE setting_key = ? LIMIT 1'
    );
    $stmt->execute(['matching_enabled']);
    $val = $stmt->fetchColumn();
    $enabled = $val === false ? true : (int) $val === 1;
    $GLOBALS['profile_matching_enabled'] = $enabled;
    return $enabled;
}

function profile_catalog_legacy_fields(): array
{
    return [
        ['field_key' => 'children_current', 'label' => 'Children (now)', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 1, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'children_future', 'label' => 'Children (future)', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 2, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'smoking', 'label' => 'Smoking', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 3, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'alcohol', 'label' => 'Alcohol', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 4, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'activity_level', 'label' => 'Activity level', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 5, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'lifestyle_pattern', 'label' => 'Lifestyle', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 6, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'personality', 'label' => 'Personality', 'field_type' => 'enum', 'tier' => 'core', 'sort_order' => 7, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'education', 'label' => 'Education', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 8, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'occupation_category', 'label' => 'Occupation', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 9, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'religion', 'label' => 'Religion', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 10, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'politics', 'label' => 'Politics', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 11, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'diet', 'label' => 'Diet', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 12, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'pets', 'label' => 'Pets', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 13, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'communication_style', 'label' => 'Communication', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 14, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'transport', 'label' => 'Transport', 'field_type' => 'enum', 'tier' => 'advanced', 'sort_order' => 15, 'active' => 1, 'max_selections' => 0, 'allow_match_modes' => 1],
        ['field_key' => 'interests', 'label' => 'Interests', 'field_type' => 'chip', 'tier' => 'core', 'sort_order' => 16, 'active' => 1, 'max_selections' => 5, 'allow_match_modes' => 1],
    ];
}

function profile_catalog_legacy_options(): array
{
    $enum = [
        'children_current' => ['none' => 'No children', 'have_kids' => 'Have kids', 'prefer_not_say' => 'Prefer not to say'],
        'children_future' => ['want' => 'Want children', 'open' => 'Open to children', 'dont_want' => "Don't want children", 'unsure' => 'Unsure', 'prefer_not_say' => 'Prefer not to say'],
        'smoking' => ['none' => 'Non-smoker', 'social' => 'Social smoker', 'regular' => 'Regular smoker', 'prefer_not_say' => 'Prefer not to say'],
        'alcohol' => ['none' => 'None', 'social' => 'Social', 'regular' => 'Regular', 'prefer_not_say' => 'Prefer not to say'],
        'activity_level' => ['low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High', 'prefer_not_say' => 'Prefer not to say'],
        'lifestyle_pattern' => ['homebody' => 'Homebody', 'balanced' => 'Balanced', 'outgoing' => 'Outgoing', 'prefer_not_say' => 'Prefer not to say'],
        'personality' => ['introvert' => 'Introvert', 'ambivert' => 'Ambivert', 'extrovert' => 'Extrovert', 'prefer_not_say' => 'Prefer not to say'],
        'education' => ['high_school' => 'High school', 'trade' => 'Trade / TAFE', 'bachelor' => 'Bachelor degree', 'postgrad' => 'Postgraduate', 'prefer_not_say' => 'Prefer not to say'],
        'occupation_category' => ['office' => 'Office / professional', 'trades' => 'Trades', 'health' => 'Health', 'hospitality' => 'Hospitality', 'student' => 'Student', 'other' => 'Other', 'prefer_not_say' => 'Prefer not to say'],
        'religion' => ['none' => 'None', 'christian' => 'Christian', 'muslim' => 'Muslim', 'hindu' => 'Hindu', 'buddhist' => 'Buddhist', 'other' => 'Other', 'prefer_not_say' => 'Prefer not to say'],
        'politics' => ['apolitical' => 'Apolitical', 'moderate' => 'Moderate', 'progressive' => 'Progressive', 'conservative' => 'Conservative', 'prefer_not_say' => 'Prefer not to say'],
        'diet' => ['omnivore' => 'Omnivore', 'vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'other' => 'Other', 'prefer_not_say' => 'Prefer not to say'],
        'pets' => ['none' => 'No pets', 'dog' => 'Dog', 'cat' => 'Cat', 'other' => 'Other pets', 'prefer_not_say' => 'Prefer not to say'],
        'communication_style' => ['text_first' => 'Text first', 'call_ok' => 'Calls ok', 'in_person' => 'In-person preferred', 'prefer_not_say' => 'Prefer not to say'],
        'transport' => ['car' => 'Car', 'public' => 'Public transport', 'bike' => 'Bike', 'walk' => 'Walk', 'prefer_not_say' => 'Prefer not to say'],
        'interests' => ['fitness' => 'Fitness', 'travel' => 'Travel', 'music' => 'Music', 'gaming' => 'Gaming', 'cooking' => 'Cooking', 'outdoors' => 'Outdoors', 'movies' => 'Movies', 'reading' => 'Reading', 'sports' => 'Sports'],
    ];
    $rows = [];
    foreach ($enum as $fieldKey => $opts) {
        $sort = 0;
        foreach ($opts as $slug => $label) {
            $sort++;
            $rows[] = [
                'field_key' => $fieldKey,
                'value_slug' => $slug,
                'label' => $label,
                'sort_order' => $sort,
                'active' => 1,
                'is_sentinel' => $slug === 'prefer_not_say' ? 1 : 0,
            ];
        }
    }
    return $rows;
}

function profile_catalog_legacy_components(): array
{
    return [
        ['component_key' => 'age', 'label' => 'Age range', 'weight' => '0.080', 'sort_order' => 0, 'active' => 1, 'field_keys' => []],
        ['component_key' => 'match_prefer_overlap', 'label' => 'Prefer overlap', 'weight' => '0.230', 'sort_order' => 1, 'active' => 1, 'field_keys' => []],
        ['component_key' => 'lifestyle_alignment', 'label' => 'Lifestyle alignment', 'weight' => '0.180', 'sort_order' => 2, 'active' => 1, 'field_keys' => ['activity_level', 'lifestyle_pattern', 'personality']],
        ['component_key' => 'interests', 'label' => 'Interests', 'weight' => '0.180', 'sort_order' => 3, 'active' => 1, 'field_keys' => ['interests']],
        ['component_key' => 'personality', 'label' => 'Personality', 'weight' => '0.090', 'sort_order' => 4, 'active' => 1, 'field_keys' => ['personality']],
        ['component_key' => 'behavioural', 'label' => 'Behavioural', 'weight' => '0.140', 'sort_order' => 5, 'active' => 1, 'field_keys' => ['smoking', 'alcohol']],
        ['component_key' => 'advanced', 'label' => 'Advanced', 'weight' => '0.100', 'sort_order' => 6, 'active' => 1, 'field_keys' => ['education', 'occupation_category', 'religion', 'politics', 'diet', 'pets', 'communication_style', 'transport']],
    ];
}

function profile_catalog_legacy_compat_rules(): array
{
    $personalityPairs = [
        'introvert|introvert' => 1.0,
        'extrovert|extrovert' => 1.0,
        'ambivert|ambivert' => 1.0,
        'introvert|ambivert' => 0.8,
        'ambivert|introvert' => 0.8,
        'extrovert|ambivert' => 0.8,
        'ambivert|extrovert' => 0.8,
        'introvert|extrovert' => 0.4,
        'extrovert|introvert' => 0.4,
    ];
    $exact = ['match_score' => 1.0, 'mismatch_score' => 0.4, 'sentinel_score' => 0.5];
    $behaviour = ['order' => ['none', 'social', 'regular'], 'adjacent_score' => 0.5, 'far_score' => 0.0, 'sentinel_score' => 0.5];

    $rules = [
        ['field_key' => 'personality', 'rule_type' => 'personality_matrix', 'config_json' => ['pairs' => $personalityPairs, 'sentinel_score' => 0.5], 'priority' => 0],
        ['field_key' => 'smoking', 'rule_type' => 'behaviour_ordinal', 'config_json' => $behaviour, 'priority' => 0],
        ['field_key' => 'alcohol', 'rule_type' => 'behaviour_ordinal', 'config_json' => $behaviour, 'priority' => 0],
    ];
    $exactFields = [
        'children_current', 'children_future', 'activity_level', 'lifestyle_pattern',
        'education', 'occupation_category', 'religion', 'politics', 'diet', 'pets',
        'communication_style', 'transport',
    ];
    foreach ($exactFields as $fieldKey) {
        $rules[] = ['field_key' => $fieldKey, 'rule_type' => 'exact', 'config_json' => $exact, 'priority' => 0];
    }
    return $rules;
}

function profile_catalog_legacy_hard_rules(): array
{
    require_once __DIR__ . '/profile_hard_rules.php';
    return profile_hard_rules_default_seed();
}

function profile_catalog_seed_if_empty(): bool
{
    if (!profile_catalog_tables_exist()) {
        return false;
    }
    $count = (int) db()->query('SELECT COUNT(*) FROM profile_fields')->fetchColumn();
    if ($count > 0) {
        return false;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $fieldStmt = $pdo->prepare(
            'INSERT INTO profile_fields (field_key, label, field_type, tier, sort_order, active, max_selections, allow_match_modes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach (profile_catalog_legacy_fields() as $f) {
            $fieldStmt->execute([
                $f['field_key'], $f['label'], $f['field_type'], $f['tier'],
                $f['sort_order'], $f['active'], $f['max_selections'], $f['allow_match_modes'],
            ]);
        }

        $optStmt = $pdo->prepare(
            'INSERT INTO profile_field_options (field_key, value_slug, label, sort_order, active, is_sentinel)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach (profile_catalog_legacy_options() as $o) {
            $optStmt->execute([
                $o['field_key'], $o['value_slug'], $o['label'],
                $o['sort_order'], $o['active'], $o['is_sentinel'],
            ]);
        }

        $compStmt = $pdo->prepare(
            'INSERT INTO profile_score_components (component_key, label, weight, sort_order, active, field_keys)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach (profile_catalog_legacy_components() as $c) {
            $compStmt->execute([
                $c['component_key'], $c['label'], $c['weight'],
                $c['sort_order'], $c['active'], json_encode($c['field_keys'], JSON_THROW_ON_ERROR),
            ]);
        }

        $ruleStmt = $pdo->prepare(
            'INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority)
             VALUES (?, ?, ?, ?)'
        );
        foreach (profile_catalog_legacy_compat_rules() as $r) {
            $ruleStmt->execute([
                $r['field_key'], $r['rule_type'],
                json_encode($r['config_json'], JSON_THROW_ON_ERROR),
                $r['priority'],
            ]);
        }

        $hardStmt = $pdo->prepare(
            'INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
             VALUES (?, ?, ?, ?)'
        );
        foreach (profile_catalog_legacy_hard_rules() as $h) {
            $hardStmt->execute([
                $h['rule_key'], $h['label'], $h['active'],
                json_encode($h['config_json'], JSON_THROW_ON_ERROR),
            ]);
        }

        $pdo->commit();
        profile_catalog_clear_cache();
        if (function_exists('profile_matching_rules_seed_if_empty')) {
            profile_matching_rules_seed_if_empty();
        }
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        return false;
    }
}

function profile_catalog_load(): array
{
    if (isset($GLOBALS['profile_catalog_cache']) && is_array($GLOBALS['profile_catalog_cache'])) {
        return $GLOBALS['profile_catalog_cache'];
    }

    if (!profile_catalog_tables_exist()) {
        $GLOBALS['profile_catalog_cache'] = [
            'fields' => profile_catalog_legacy_fields(),
            'options' => profile_catalog_legacy_options(),
            'components' => profile_catalog_legacy_components(),
            'compat_rules' => profile_catalog_legacy_compat_rules(),
            'hard_rules' => profile_catalog_legacy_hard_rules(),
            'matching_rules' => profile_matching_rules_from_legacy_catalog(
                profile_catalog_legacy_components(),
                profile_catalog_legacy_hard_rules()
            ),
            'from_db' => false,
        ];
        return $GLOBALS['profile_catalog_cache'];
    }

    profile_catalog_seed_if_empty();
    if (function_exists('profile_matching_rules_seed_if_empty')) {
        profile_matching_rules_seed_if_empty();
    }

    try {
        $fields = db()->query(
            'SELECT field_key, label, field_type, tier, sort_order, active, max_selections, allow_match_modes
             FROM profile_fields ORDER BY sort_order, field_key'
        )->fetchAll();

        if ($fields === []) {
            throw new RuntimeException('profile_fields empty');
        }

        $options = db()->query(
            'SELECT id, field_key, value_slug, label, sort_order, active, is_sentinel
             FROM profile_field_options ORDER BY field_key, sort_order, value_slug'
        )->fetchAll();

        $components = [];
        foreach (db()->query('SELECT * FROM profile_score_components ORDER BY sort_order')->fetchAll() as $row) {
            $row['field_keys'] = json_decode((string) $row['field_keys'], true) ?: [];
            $components[] = $row;
        }

        $compatRules = [];
        foreach (db()->query('SELECT * FROM profile_compat_rules ORDER BY priority, field_key')->fetchAll() as $row) {
            $row['config_json'] = json_decode((string) $row['config_json'], true) ?: [];
            $compatRules[] = $row;
        }

        $hardRules = [];
        foreach (db()->query('SELECT * FROM profile_hard_rules ORDER BY rule_key')->fetchAll() as $row) {
            $row['config_json'] = json_decode((string) $row['config_json'], true) ?: [];
            $hardRules[] = $row;
        }

        $matchingRules = [];
        if (profile_matching_rules_table_exists()) {
            foreach (db()->query('SELECT * FROM profile_matching_rules ORDER BY sort_order, rule_key')->fetchAll() as $row) {
                $matchingRules[] = profile_matching_rules_normalize_row($row);
            }
        }
        if ($matchingRules === []) {
            $matchingRules = profile_matching_rules_from_legacy_catalog(
                $components !== [] ? $components : profile_catalog_legacy_components(),
                $hardRules !== [] ? $hardRules : profile_catalog_legacy_hard_rules()
            );
        } else {
            $components = profile_matching_rules_to_component_shim($matchingRules);
            $hardRules = profile_matching_rules_to_hard_shim($matchingRules);
        }

        $GLOBALS['profile_catalog_cache'] = [
            'fields' => $fields,
            'options' => $options,
            'components' => $components !== [] ? $components : profile_catalog_legacy_components(),
            'compat_rules' => $compatRules,
            'hard_rules' => $hardRules,
            'matching_rules' => $matchingRules,
            'from_db' => true,
        ];
        return $GLOBALS['profile_catalog_cache'];
    } catch (Throwable $e) {
        if (function_exists('app_log_error')) {
            app_log_error('Profile catalog DB load failed; using legacy fallback', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    $GLOBALS['profile_catalog_cache'] = [
        'fields' => profile_catalog_legacy_fields(),
        'options' => profile_catalog_legacy_options(),
        'components' => profile_catalog_legacy_components(),
        'compat_rules' => profile_catalog_legacy_compat_rules(),
        'hard_rules' => profile_catalog_legacy_hard_rules(),
        'matching_rules' => profile_matching_rules_from_legacy_catalog(
            profile_catalog_legacy_components(),
            profile_catalog_legacy_hard_rules()
        ),
        'from_db' => false,
    ];
    return $GLOBALS['profile_catalog_cache'];
}

function profile_catalog_fields(bool $activeOnly = true): array
{
    $catalog = profile_catalog_load();
    $fields = $catalog['fields'];
    if ($activeOnly) {
        $fields = array_values(array_filter($fields, static fn(array $f): bool => (int) ($f['active'] ?? 0) === 1));
    }
    return $fields;
}

function profile_catalog_field(string $fieldKey): ?array
{
    foreach (profile_catalog_load()['fields'] as $field) {
        if ($field['field_key'] === $fieldKey) {
            return $field;
        }
    }
    return null;
}

function profile_catalog_options_for_field(string $fieldKey, bool $activeOnly = true): array
{
    $opts = [];
    foreach (profile_catalog_load()['options'] as $opt) {
        if ($opt['field_key'] !== $fieldKey) {
            continue;
        }
        if ($activeOnly && (int) ($opt['active'] ?? 0) !== 1) {
            continue;
        }
        $opts[$opt['value_slug']] = $opt['label'];
    }
    return $opts;
}

function profile_catalog_components(bool $activeOnly = true): array
{
    $components = profile_catalog_load()['components'];
    if ($activeOnly) {
        $components = array_values(array_filter($components, static fn(array $c): bool => (int) ($c['active'] ?? 0) === 1));
    }
    return $components;
}

function profile_catalog_component(string $componentKey): ?array
{
    foreach (profile_catalog_load()['components'] as $component) {
        if ($component['component_key'] === $componentKey) {
            return $component;
        }
    }
    return null;
}

function profile_catalog_compat_rule(string $fieldKey): ?array
{
    foreach (profile_catalog_load()['compat_rules'] as $rule) {
        if ($rule['field_key'] === $fieldKey) {
            return $rule;
        }
    }
    return null;
}

function profile_catalog_hard_rules(bool $activeOnly = true): array
{
    $rules = profile_catalog_load()['hard_rules'];
    if ($activeOnly) {
        $rules = array_values(array_filter($rules, static fn(array $r): bool => (int) ($r['active'] ?? 0) === 1));
    }
    return $rules;
}

function profile_catalog_matching_rules(bool $activeOnly = true): array
{
    $rules = profile_catalog_load()['matching_rules'] ?? [];
    if ($activeOnly) {
        $rules = array_values(array_filter($rules, static fn(array $r): bool => (int) ($r['active'] ?? 0) === 1));
    }
    return $rules;
}

function profile_matching_rules_to_component_shim(array $matchingRules): array
{
    $components = [];
    foreach ($matchingRules as $rule) {
        if (!profile_matching_rule_is_scoring_type((string) ($rule['rule_type'] ?? ''))) {
            continue;
        }
        $components[] = [
            'component_key' => $rule['rule_key'],
            'label' => $rule['label'],
            'weight' => $rule['weight'],
            'sort_order' => $rule['sort_order'],
            'active' => $rule['active'],
            'field_keys' => $rule['field_keys'] ?? [],
        ];
    }
    usort($components, static fn(array $a, array $b): int => ((int) $a['sort_order']) <=> ((int) $b['sort_order']));
    return $components;
}

function profile_matching_rules_to_hard_shim(array $matchingRules): array
{
    $hard = [];
    foreach ($matchingRules as $rule) {
        $mode = (string) ($rule['hide_mode'] ?? 'none');
        if ($mode === 'none') {
            continue;
        }
        $type = (string) ($rule['rule_type'] ?? 'field_pair_conflict');
        $config = ['type' => $mode === 'conflict_pairs' ? 'field_pair_conflict' : $type];
        if ($mode === 'conflict_pairs') {
            $hide = $rule['hide_config'] ?? [];
            $config['field'] = (string) ($hide['field'] ?? '');
            $config['pairs'] = $hide['pairs'] ?? [];
        }
        $hard[] = [
            'rule_key' => $rule['rule_key'],
            'label' => $rule['label'],
            'active' => $rule['active'],
            'config_json' => $config,
        ];
    }
    return $hard;
}

function profile_catalog_slug_valid(string $slug): bool
{
    return (bool) preg_match('/^[a-z][a-z0-9_]{0,39}$/', $slug);
}

function profile_catalog_weight_target(): float
{
    return 1.0;
}

function profile_catalog_weights_valid(array $weights): bool
{
    $sum = 0.0;
    foreach ($weights as $w) {
        $sum += (float) $w;
    }
    return abs($sum - profile_catalog_weight_target()) < 0.001;
}

function profile_catalog_apply_compat_rule(array $rule, string $a, string $b): float
{
    $config = $rule['config_json'] ?? [];
    $type = $rule['rule_type'] ?? 'exact';
    $sentinel = 'prefer_not_say';

    if ($type === 'personality_matrix') {
        $sentinelScore = (float) ($config['sentinel_score'] ?? 0.5);
        if ($a === $sentinel || $b === $sentinel) {
            return $sentinelScore;
        }
        if ($a === $b) {
            return 1.0;
        }
        $pairs = $config['pairs'] ?? [];
        $key = $a . '|' . $b;
        if (isset($pairs[$key])) {
            return (float) $pairs[$key];
        }
        return 0.4;
    }

    if ($type === 'behaviour_ordinal') {
        $sentinelScore = (float) ($config['sentinel_score'] ?? 0.5);
        if ($a === $sentinel || $b === $sentinel) {
            return $sentinelScore;
        }
        if ($a === $b) {
            return 1.0;
        }
        $order = array_flip($config['order'] ?? []);
        if (!isset($order[$a], $order[$b])) {
            return 0.5;
        }
        $diff = abs($order[$a] - $order[$b]);
        if ($diff === 1) {
            return (float) ($config['adjacent_score'] ?? 0.5);
        }
        return (float) ($config['far_score'] ?? 0.0);
    }

    $sentinelScore = (float) ($config['sentinel_score'] ?? 0.5);
    if ($a === $sentinel || $b === $sentinel) {
        return $sentinelScore;
    }
    if ($a === $b) {
        return (float) ($config['match_score'] ?? 1.0);
    }
    return (float) ($config['mismatch_score'] ?? 0.4);
}

function profile_catalog_compat_score(string $fieldKey, string $a, string $b): float
{
    $rule = profile_catalog_compat_rule($fieldKey);
    if ($rule !== null) {
        return profile_catalog_apply_compat_rule($rule, $a, $b);
    }
    if ($a === 'prefer_not_say' || $b === 'prefer_not_say') {
        return 0.5;
    }
    return $a === $b ? 1.0 : 0.4;
}

function profile_catalog_field_keys_for_tier(string $tier, bool $activeOnly = true): array
{
    $keys = [];
    foreach (profile_catalog_fields($activeOnly) as $field) {
        if (($field['tier'] ?? '') === $tier) {
            $keys[] = $field['field_key'];
        }
    }
    return $keys;
}

function profile_catalog_interests_cap(): int
{
    $field = profile_catalog_field('interests');
    if ($field !== null && (int) ($field['max_selections'] ?? 0) > 0) {
        return (int) $field['max_selections'];
    }
    return 5;
}

require_once __DIR__ . '/profile_matching_rules.php';
