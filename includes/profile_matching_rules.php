<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/profile_hard_rules.php';

/** @return list<string> */
function profile_matching_rule_types(): array
{
    return [
        'field_score',
        'interests',
        'age',
        'match_prefer_overlap',
        'gender_looking_for',
        'distance',
        'user_never',
        'user_essential',
        'field_pair_conflict',
    ];
}

/** @return list<string> */
function profile_matching_rule_addable_types(): array
{
    return ['field_score', 'field_pair_conflict'];
}

/** @return list<string> */
function profile_matching_rule_singleton_types(): array
{
    return [
        'age',
        'match_prefer_overlap',
        'gender_looking_for',
        'distance',
        'user_never',
        'user_essential',
    ];
}

function profile_matching_rule_type_label(string $type): string
{
    return match ($type) {
        'field_score' => 'Field score',
        'interests' => 'Interests overlap',
        'age' => 'Age range',
        'match_prefer_overlap' => 'Prefer overlap',
        'gender_looking_for' => 'Gender & looking-for',
        'distance' => 'Max distance',
        'user_never' => 'Deal breaker (Never)',
        'user_essential' => 'Essential (must-have)',
        'field_pair_conflict' => 'Field clash (option pairs)',
        default => $type,
    };
}

function profile_matching_rule_is_scoring_type(string $type): bool
{
    return in_array($type, ['field_score', 'interests', 'age', 'match_prefer_overlap'], true);
}

function profile_matching_rule_is_hide_only_type(string $type): bool
{
    return !profile_matching_rule_is_scoring_type($type);
}

function profile_matching_rules_table_exists(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $exists = db_table_columns('profile_matching_rules') !== [];
    } catch (Throwable $e) {
        $exists = false;
    }
    return $exists;
}

/** @return list<array<string,mixed>> */
function profile_matching_rules_php_seed(): array
{
    $rules = [];
    foreach (profile_catalog_legacy_components() as $c) {
        $key = (string) $c['component_key'];
        $type = match ($key) {
            'age' => 'age',
            'match_prefer_overlap' => 'match_prefer_overlap',
            'interests' => 'interests',
            default => 'field_score',
        };
        $rules[] = [
            'rule_key' => $key,
            'label' => $c['label'],
            'rule_type' => $type,
            'sort_order' => (int) $c['sort_order'],
            'active' => (int) $c['active'],
            'weight' => (float) $c['weight'],
            'field_keys' => $c['field_keys'] ?? [],
            'score_config' => [],
            'hide_mode' => 'none',
            'hide_config' => [],
        ];
    }
    $sort = 200;
    foreach (profile_hard_rules_default_seed() as $h) {
        $config = $h['config_json'] ?? [];
        $type = (string) ($config['type'] ?? 'field_pair_conflict');
        $hideMode = $type === 'field_pair_conflict' ? 'conflict_pairs' : 'type_default';
        $hideConfig = [];
        if ($hideMode === 'conflict_pairs') {
            $hideConfig = [
                'field' => (string) ($config['field'] ?? ''),
                'pairs' => $config['pairs'] ?? [],
            ];
        }
        $rules[] = [
            'rule_key' => $h['rule_key'],
            'label' => $h['label'],
            'rule_type' => $type,
            'sort_order' => $sort++,
            'active' => (int) $h['active'],
            'weight' => 0.0,
            'field_keys' => [],
            'score_config' => [],
            'hide_mode' => $hideMode,
            'hide_config' => $hideConfig,
        ];
    }
    return $rules;
}

function profile_matching_rules_normalize_row(array $row): array
{
    $fieldKeys = $row['field_keys'] ?? [];
    if (is_string($fieldKeys)) {
        $fieldKeys = json_decode($fieldKeys, true) ?: [];
    }
    if (!is_array($fieldKeys)) {
        $fieldKeys = [];
    }
    $scoreConfig = $row['score_config'] ?? [];
    if (is_string($scoreConfig)) {
        $scoreConfig = json_decode($scoreConfig, true) ?: [];
    }
    if (!is_array($scoreConfig)) {
        $scoreConfig = [];
    }
    $hideConfig = $row['hide_config'] ?? [];
    if (is_string($hideConfig)) {
        $hideConfig = json_decode($hideConfig, true) ?: [];
    }
    if (!is_array($hideConfig)) {
        $hideConfig = [];
    }
    $hideMode = (string) ($row['hide_mode'] ?? 'none');
    if (!in_array($hideMode, ['none', 'type_default', 'conflict_pairs'], true)) {
        $hideMode = 'none';
    }
    $type = (string) ($row['rule_type'] ?? 'field_score');
    if (!in_array($type, profile_matching_rule_types(), true)) {
        $type = 'field_score';
    }
    return [
        'rule_key' => (string) ($row['rule_key'] ?? ''),
        'label' => (string) ($row['label'] ?? ''),
        'rule_type' => $type,
        'sort_order' => (int) ($row['sort_order'] ?? 0),
        'active' => (int) ($row['active'] ?? 0),
        'weight' => (float) ($row['weight'] ?? 0),
        'field_keys' => array_values(array_map('strval', $fieldKeys)),
        'score_config' => $scoreConfig,
        'hide_mode' => $hideMode,
        'hide_config' => $hideConfig,
    ];
}

function profile_matching_rules_insert_row(PDO $pdo, array $rule): void
{
    $rule = profile_matching_rules_normalize_row($rule);
    $pdo->prepare(
        'INSERT INTO profile_matching_rules
            (rule_key, label, rule_type, sort_order, active, weight, field_keys, score_config, hide_mode, hide_config)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE rule_key = rule_key'
    )->execute([
        $rule['rule_key'],
        $rule['label'],
        $rule['rule_type'],
        $rule['sort_order'],
        $rule['active'],
        $rule['weight'],
        json_encode($rule['field_keys'], JSON_THROW_ON_ERROR),
        json_encode($rule['score_config'], JSON_THROW_ON_ERROR),
        $rule['hide_mode'],
        json_encode($rule['hide_config'], JSON_THROW_ON_ERROR),
    ]);
}

function profile_matching_rules_seed_if_empty(): bool
{
    if (!profile_matching_rules_table_exists()) {
        return false;
    }
    $count = (int) db()->query('SELECT COUNT(*) FROM profile_matching_rules')->fetchColumn();
    if ($count > 0) {
        return false;
    }

    $pdo = db();
    try {
        $hasComponents = db_table_columns('profile_score_components') !== [];
        if ($hasComponents) {
            $rows = $pdo->query('SELECT * FROM profile_score_components ORDER BY sort_order')->fetchAll() ?: [];
            foreach ($rows as $c) {
                $key = (string) $c['component_key'];
                $type = match ($key) {
                    'age' => 'age',
                    'match_prefer_overlap' => 'match_prefer_overlap',
                    'interests' => 'interests',
                    default => 'field_score',
                };
                profile_matching_rules_insert_row($pdo, [
                    'rule_key' => $key,
                    'label' => $c['label'],
                    'rule_type' => $type,
                    'sort_order' => (int) $c['sort_order'],
                    'active' => (int) $c['active'],
                    'weight' => (float) $c['weight'],
                    'field_keys' => $c['field_keys'] ?? [],
                    'score_config' => [],
                    'hide_mode' => 'none',
                    'hide_config' => [],
                ]);
            }
        }

        $hasHard = db_table_columns('profile_hard_rules') !== [];
        if ($hasHard) {
            $rows = $pdo->query('SELECT * FROM profile_hard_rules ORDER BY rule_key')->fetchAll() ?: [];
            foreach ($rows as $h) {
                $config = json_decode((string) $h['config_json'], true) ?: [];
                $type = profile_hard_rule_type($config);
                $hideMode = $type === 'field_pair_conflict' ? 'conflict_pairs' : 'type_default';
                $hideConfig = $hideMode === 'conflict_pairs'
                    ? ['field' => (string) ($config['field'] ?? ''), 'pairs' => $config['pairs'] ?? []]
                    : [];
                profile_matching_rules_insert_row($pdo, [
                    'rule_key' => $h['rule_key'],
                    'label' => $h['label'],
                    'rule_type' => $type,
                    'sort_order' => 200,
                    'active' => (int) $h['active'],
                    'weight' => 0.0,
                    'field_keys' => [],
                    'score_config' => [],
                    'hide_mode' => $hideMode,
                    'hide_config' => $hideConfig,
                ]);
            }
        }

        $after = (int) $pdo->query('SELECT COUNT(*) FROM profile_matching_rules')->fetchColumn();
        if ($after === 0) {
            foreach (profile_matching_rules_php_seed() as $rule) {
                profile_matching_rules_insert_row($pdo, $rule);
            }
        }
        profile_catalog_clear_cache();
        return true;
    } catch (Throwable $e) {
        if (function_exists('app_log_error')) {
            app_log_error('Matching rules seed failed', ['message' => $e->getMessage()]);
        }
        return false;
    }
}

/** @return list<array<string,mixed>> */
function profile_matching_rules_from_legacy_catalog(array $components, array $hardRules): array
{
    $rules = [];
    foreach ($components as $c) {
        $key = (string) ($c['component_key'] ?? '');
        if ($key === '') {
            continue;
        }
        $type = match ($key) {
            'age' => 'age',
            'match_prefer_overlap' => 'match_prefer_overlap',
            'interests' => 'interests',
            default => 'field_score',
        };
        $rules[] = profile_matching_rules_normalize_row([
            'rule_key' => $key,
            'label' => $c['label'] ?? $key,
            'rule_type' => $type,
            'sort_order' => (int) ($c['sort_order'] ?? 0),
            'active' => (int) ($c['active'] ?? 0),
            'weight' => (float) ($c['weight'] ?? 0),
            'field_keys' => $c['field_keys'] ?? [],
            'score_config' => [],
            'hide_mode' => 'none',
            'hide_config' => [],
        ]);
    }
    $sort = 200;
    foreach ($hardRules as $h) {
        $config = $h['config_json'] ?? [];
        if (!is_array($config)) {
            $config = [];
        }
        $type = profile_hard_rule_type($config);
        $hideMode = $type === 'field_pair_conflict' ? 'conflict_pairs' : 'type_default';
        $rules[] = profile_matching_rules_normalize_row([
            'rule_key' => $h['rule_key'] ?? '',
            'label' => $h['label'] ?? '',
            'rule_type' => $type,
            'sort_order' => $sort++,
            'active' => (int) ($h['active'] ?? 0),
            'weight' => 0.0,
            'field_keys' => [],
            'score_config' => [],
            'hide_mode' => $hideMode,
            'hide_config' => $hideMode === 'conflict_pairs'
                ? ['field' => (string) ($config['field'] ?? ''), 'pairs' => $config['pairs'] ?? []]
                : [],
        ]);
    }
    return $rules;
}

