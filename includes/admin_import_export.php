<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_catalog.php';
require_once __DIR__ . '/profile_catalog_admin.php';
require_once __DIR__ . '/profile_matching_rules.php';
require_once __DIR__ . '/ai_settings.php';

const ADMIN_IE_FORMAT = 'sandgroper-admin';
const ADMIN_IE_VERSION = 1;

/** @return list<string> */
function admin_ie_sections(): array
{
    return ['profile_fields', 'matching', 'ai_settings', 'users', 'reports', 'audit'];
}

function admin_ie_section_valid(string $section): bool
{
    return $section === 'all' || in_array($section, admin_ie_sections(), true);
}

function admin_ie_section_label(string $section): string
{
    return match ($section) {
        'all' => 'All admin data',
        'profile_fields' => 'Profile fields',
        'matching' => 'Matching',
        'ai_settings' => 'AI features',
        'users' => 'Users',
        'reports' => 'Reports',
        'audit' => 'Audit log',
        default => $section,
    };
}

function admin_ie_section_hint(string $section): string
{
    return match ($section) {
        'all' => 'Downloads one JSON file with fields, matching, AI toggles, users (no secrets), reports, and audit. Import applies each section that is in the file. Full SQL backup (including passwords and TOTP) is still Download backup.',
        'profile_fields' => 'Replaces the field catalog and options. Member answers for removed field keys stay in the database but are unused. Compatibility rules for removed fields are deleted.',
        'matching' => 'Replaces matching rules, compatibility rules, and the Match % on/off setting. Scoring weights in the file must sum to 1.000.',
        'ai_settings' => 'Exports DeepSeek on/off toggles for Directory Summary and Profile fields suggestions. Import updates both toggles.',
        'users' => 'Exports member profiles and match colours. Passwords, authenticator secrets, and messenger usernames are never included. Import updates existing usernames only — it does not create accounts or change admin flags.',
        'reports' => 'Exports all reports with usernames. Import adds missing reports when both members still exist; it does not delete current reports.',
        'audit' => 'Exports the audit log with admin usernames. Import appends missing rows; it does not delete current entries.',
        default => '',
    };
}

function admin_ie_return_path(string $section): string
{
    return match ($section) {
        'profile_fields' => 'admin/profile_fields.php',
        'matching' => 'admin/profile_matching.php',
        'ai_settings' => 'admin/index.php#ai-settings',
        'users' => 'admin/users.php',
        'reports' => 'admin/reports.php',
        'audit' => 'admin/audit.php',
        default => 'admin/index.php',
    };
}

function admin_ie_encode(array $payload): string
{
    return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function admin_ie_filename(string $section): string
{
    $slug = preg_replace('/[^a-z0-9_]+/', '_', $section) ?: 'admin';
    return 'sandgroper-' . $slug . '-' . date('Y-m-d_His') . '.json';
}

/** @return list<string> */
function admin_ie_requested_sections(string $section): array
{
    return $section === 'all' ? admin_ie_sections() : [$section];
}

function admin_ie_build_payload(string $section): array
{
    if (!admin_ie_section_valid($section)) {
        throw new InvalidArgumentException('Unknown export section.');
    }
    $sections = admin_ie_requested_sections($section);
    $data = [];
    foreach ($sections as $key) {
        $data[$key] = match ($key) {
            'profile_fields' => admin_ie_export_profile_fields(),
            'matching' => admin_ie_export_matching(),
            'ai_settings' => admin_ie_export_ai_settings(),
            'users' => admin_ie_export_users(),
            'reports' => admin_ie_export_reports(),
            'audit' => admin_ie_export_audit(),
            default => [],
        };
    }
    return [
        'format' => ADMIN_IE_FORMAT,
        'version' => ADMIN_IE_VERSION,
        'exported_at' => gmdate('c'),
        'section' => $section,
        'sections' => $sections,
        'data' => $data,
    ];
}

function admin_ie_send_export(string $section, int $adminId): never
{
    $payload = admin_ie_build_payload($section);
    $json = admin_ie_encode($payload);
    audit_log($adminId, 'admin_export_' . $section, 'admin_import_export', 0);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . admin_ie_filename($section) . '"');
    header('Cache-Control: no-store');
    echo $json;
    exit;
}

/** @return array{ok:bool,error?:string,message?:string} */
function admin_ie_import_from_upload(string $section, array $file, int $adminId): array
{
    if (!admin_ie_section_valid($section)) {
        return ['ok' => false, 'error' => 'Unknown import section.'];
    }
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE || ($file['tmp_name'] ?? '') === '') {
        return ['ok' => false, 'error' => 'Choose a JSON file to import.'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed. Try a smaller file.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size < 2 || $size > ADMIN_IMPORT_MAX_BYTES) {
        return ['ok' => false, 'error' => 'File must be JSON under 8 MB.'];
    }
    $raw = file_get_contents((string) $file['tmp_name']);
    if ($raw === false || $raw === '') {
        return ['ok' => false, 'error' => 'Could not read the uploaded file.'];
    }
    try {
        $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'File is not valid JSON.'];
    }
    if (!is_array($payload)) {
        return ['ok' => false, 'error' => 'File is not valid JSON.'];
    }
    return admin_ie_import_payload($section, $payload, $adminId);
}

/** @return array{ok:bool,error?:string,message?:string} */
function admin_ie_import_payload(string $section, array $payload, int $adminId): array
{
    if (($payload['format'] ?? '') !== ADMIN_IE_FORMAT) {
        return ['ok' => false, 'error' => 'Not a Sandgroper admin export file.'];
    }
    if ((int) ($payload['version'] ?? 0) !== ADMIN_IE_VERSION) {
        return ['ok' => false, 'error' => 'Unsupported export version.'];
    }
    $data = $payload['data'] ?? null;
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Export file has no data.'];
    }
    $wanted = admin_ie_requested_sections($section);
    $apply = [];
    foreach ($wanted as $key) {
        if (isset($data[$key]) && is_array($data[$key])) {
            $apply[] = $key;
        }
    }
    if ($apply === []) {
        return ['ok' => false, 'error' => 'This file has no ' . admin_ie_section_label($section) . ' data.'];
    }

    $pdo = db();
    $summaries = [];
    try {
        $pdo->beginTransaction();
        foreach ($apply as $key) {
            $result = match ($key) {
                'profile_fields' => admin_ie_import_profile_fields($data[$key]),
                'matching' => admin_ie_import_matching($data[$key]),
                'ai_settings' => admin_ie_import_ai_settings($data[$key]),
                'users' => admin_ie_import_users($data[$key]),
                'reports' => admin_ie_import_reports($data[$key]),
                'audit' => admin_ie_import_audit($data[$key]),
                default => ['ok' => false, 'error' => 'Unknown section.'],
            };
            if (empty($result['ok'])) {
                throw new RuntimeException((string) ($result['error'] ?? 'Import failed.'));
            }
            $summaries[] = (string) ($result['summary'] ?? $key);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }

    profile_catalog_clear_cache();
    audit_log($adminId, 'admin_import_' . $section, 'admin_import_export', 0);
    return ['ok' => true, 'message' => 'Imported: ' . implode('; ', $summaries) . '.'];
}

/** @return array{fields:list<array<string,mixed>>,options:list<array<string,mixed>>} */
function admin_ie_export_profile_fields(): array
{
    if (!profile_catalog_tables_exist()) {
        return ['fields' => [], 'options' => []];
    }
    $fields = [];
    foreach (db()->query('SELECT * FROM profile_fields ORDER BY sort_order, field_key')->fetchAll() ?: [] as $row) {
        $fields[] = [
            'field_key' => (string) $row['field_key'],
            'label' => (string) $row['label'],
            'field_type' => (string) $row['field_type'],
            'tier' => (string) $row['tier'],
            'sort_order' => (int) $row['sort_order'],
            'active' => (int) $row['active'],
            'max_selections' => (int) $row['max_selections'],
            'allow_match_modes' => (int) $row['allow_match_modes'],
        ];
    }
    $options = [];
    foreach (db()->query('SELECT * FROM profile_field_options ORDER BY field_key, sort_order, value_slug')->fetchAll() ?: [] as $row) {
        $options[] = [
            'field_key' => (string) $row['field_key'],
            'value_slug' => (string) $row['value_slug'],
            'label' => (string) $row['label'],
            'sort_order' => (int) $row['sort_order'],
            'active' => (int) $row['active'],
            'is_sentinel' => (int) $row['is_sentinel'],
        ];
    }
    return ['fields' => $fields, 'options' => $options];
}

/** @return array{ok:bool,error?:string,summary?:string} */
function admin_ie_import_profile_fields(array $data): array
{
    if (!profile_catalog_tables_exist()) {
        return ['ok' => false, 'error' => 'Run migration_profile_catalog.sql before importing fields.'];
    }
    $fields = $data['fields'] ?? null;
    $options = $data['options'] ?? [];
    if (!is_array($fields) || $fields === []) {
        return ['ok' => false, 'error' => 'Profile fields export has no fields.'];
    }
    if (!is_array($options)) {
        return ['ok' => false, 'error' => 'Profile fields export has invalid options.'];
    }

    $cleanFields = [];
    foreach ($fields as $field) {
        if (!is_array($field)) {
            return ['ok' => false, 'error' => 'Invalid field row.'];
        }
        $key = trim((string) ($field['field_key'] ?? ''));
        $label = trim((string) ($field['label'] ?? ''));
        if (!profile_catalog_slug_valid($key) || $label === '') {
            return ['ok' => false, 'error' => 'Each field needs a valid key and label.'];
        }
        $type = ($field['field_type'] ?? '') === 'chip' ? 'chip' : 'enum';
        $tier = ($field['tier'] ?? '') === 'advanced' ? 'advanced' : 'core';
        $cleanFields[$key] = [
            'field_key' => $key,
            'label' => mb_substr($label, 0, 100),
            'field_type' => $type,
            'tier' => $tier,
            'sort_order' => (int) ($field['sort_order'] ?? 0),
            'active' => !empty($field['active']) ? 1 : 0,
            'max_selections' => max(0, min(20, (int) ($field['max_selections'] ?? 0))),
            'allow_match_modes' => !empty($field['allow_match_modes']) ? 1 : 0,
        ];
    }

    $cleanOptions = [];
    foreach ($options as $option) {
        if (!is_array($option)) {
            return ['ok' => false, 'error' => 'Invalid option row.'];
        }
        $fieldKey = trim((string) ($option['field_key'] ?? ''));
        $slug = trim((string) ($option['value_slug'] ?? ''));
        $label = trim((string) ($option['label'] ?? ''));
        if (!isset($cleanFields[$fieldKey]) || !profile_catalog_slug_valid($slug) || $label === '') {
            return ['ok' => false, 'error' => 'Option ' . $slug . ' is missing a valid field, slug, or label.'];
        }
        $cleanOptions[$fieldKey . ':' . $slug] = [
            'field_key' => $fieldKey,
            'value_slug' => $slug,
            'label' => mb_substr($label, 0, 100),
            'sort_order' => (int) ($option['sort_order'] ?? 0),
            'active' => !empty($option['active']) ? 1 : 0,
            'is_sentinel' => !empty($option['is_sentinel']) ? 1 : 0,
        ];
    }

    $pdo = db();
    $existing = $pdo->query('SELECT field_key FROM profile_fields')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $remove = array_values(array_diff($existing, array_keys($cleanFields)));
    if ($remove !== []) {
        $placeholders = implode(',', array_fill(0, count($remove), '?'));
        $pdo->prepare("DELETE FROM profile_compat_rules WHERE field_key IN ({$placeholders})")->execute($remove);
        $pdo->prepare("DELETE FROM profile_field_options WHERE field_key IN ({$placeholders})")->execute($remove);
        $pdo->prepare("DELETE FROM profile_fields WHERE field_key IN ({$placeholders})")->execute($remove);
    }

    $upsertField = $pdo->prepare(
        'INSERT INTO profile_fields
            (field_key, label, field_type, tier, sort_order, active, max_selections, allow_match_modes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            label = VALUES(label),
            field_type = VALUES(field_type),
            tier = VALUES(tier),
            sort_order = VALUES(sort_order),
            active = VALUES(active),
            max_selections = VALUES(max_selections),
            allow_match_modes = VALUES(allow_match_modes)'
    );
    foreach ($cleanFields as $field) {
        $upsertField->execute([
            $field['field_key'],
            $field['label'],
            $field['field_type'],
            $field['tier'],
            $field['sort_order'],
            $field['active'],
            $field['max_selections'],
            $field['allow_match_modes'],
        ]);
    }

    $keepByField = [];
    foreach ($cleanOptions as $option) {
        $keepByField[$option['field_key']][] = $option['value_slug'];
    }
    foreach (array_keys($cleanFields) as $fieldKey) {
        $keep = $keepByField[$fieldKey] ?? [];
        if ($keep === []) {
            $pdo->prepare('DELETE FROM profile_field_options WHERE field_key = ?')->execute([$fieldKey]);
            continue;
        }
        $placeholders = implode(',', array_fill(0, count($keep), '?'));
        $params = array_merge([$fieldKey], $keep);
        $pdo->prepare(
            "DELETE FROM profile_field_options WHERE field_key = ? AND value_slug NOT IN ({$placeholders})"
        )->execute($params);
    }

    $upsertOption = $pdo->prepare(
        'INSERT INTO profile_field_options
            (field_key, value_slug, label, sort_order, active, is_sentinel)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            label = VALUES(label),
            sort_order = VALUES(sort_order),
            active = VALUES(active),
            is_sentinel = VALUES(is_sentinel)'
    );
    foreach ($cleanOptions as $option) {
        $upsertOption->execute([
            $option['field_key'],
            $option['value_slug'],
            $option['label'],
            $option['sort_order'],
            $option['active'],
            $option['is_sentinel'],
        ]);
    }

    return [
        'ok' => true,
        'summary' => count($cleanFields) . ' fields, ' . count($cleanOptions) . ' options',
    ];
}

/** @return array<string,int> */
function admin_ie_export_ai_settings(): array
{
    $settings = ai_settings_all();
    return [
        'ai_profile_summary' => !empty($settings['ai_profile_summary']) ? 1 : 0,
        'ai_field_suggestions' => !empty($settings['ai_field_suggestions']) ? 1 : 0,
    ];
}

/** @return array{ok:bool,error?:string,summary?:string} */
function admin_ie_import_ai_settings(array $data): array
{
    $update = [];
    foreach (ai_feature_setting_keys() as $key) {
        if (!array_key_exists($key, $data)) {
            return ['ok' => false, 'error' => 'AI settings export is missing ' . $key . '.'];
        }
        $update[$key] = !empty($data[$key]);
    }
    $result = ai_settings_update($update);
    if (empty($result['ok'])) {
        return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Could not import AI settings.')];
    }
    return ['ok' => true, 'summary' => 'AI feature toggles updated'];
}

/** @return array<string,mixed> */
function admin_ie_export_matching(): array
{
    $settings = ['matching_enabled' => profile_matching_enabled() ? 1 : 0];
    $rules = profile_matching_rules_table_exists() ? profile_catalog_admin_fetch_matching_rules() : [];
    $compat = [];
    if (profile_catalog_tables_exist() && db_table_columns('profile_compat_rules') !== []) {
        foreach (profile_catalog_admin_fetch_compat_rules() as $row) {
            $compat[] = [
                'field_key' => (string) $row['field_key'],
                'rule_type' => (string) $row['rule_type'],
                'priority' => (int) ($row['priority'] ?? 0),
                'config_json' => is_array($row['config_json'] ?? null) ? $row['config_json'] : [],
            ];
        }
    }
    return [
        'settings' => $settings,
        'rules' => $rules,
        'compat' => $compat,
    ];
}

/** @return array{ok:bool,error?:string,summary?:string} */
function admin_ie_import_matching(array $data): array
{
    if (!profile_matching_rules_table_exists()) {
        return ['ok' => false, 'error' => 'Run migration_profile_matching_rules.sql before importing matching.'];
    }
    $rules = $data['rules'] ?? null;
    $compat = $data['compat'] ?? [];
    $settings = $data['settings'] ?? [];
    if (!is_array($rules) || $rules === []) {
        return ['ok' => false, 'error' => 'Matching export has no rules.'];
    }
    if (!is_array($compat)) {
        return ['ok' => false, 'error' => 'Matching export has invalid compatibility rules.'];
    }

    $cleanRules = [];
    $weights = [];
    $singletonSeen = [];
    foreach ($rules as $rule) {
        if (!is_array($rule)) {
            return ['ok' => false, 'error' => 'Invalid matching rule row.'];
        }
        $normalized = profile_matching_rules_normalize_row($rule);
        $key = $normalized['rule_key'];
        if (!profile_catalog_slug_valid($key) || $normalized['label'] === '') {
            return ['ok' => false, 'error' => 'Each matching rule needs a valid key and label.'];
        }
        if (isset($cleanRules[$key])) {
            return ['ok' => false, 'error' => 'Duplicate matching rule key: ' . $key];
        }
        $type = $normalized['rule_type'];
        if (in_array($type, profile_matching_rule_singleton_types(), true)) {
            if (isset($singletonSeen[$type])) {
                return ['ok' => false, 'error' => 'Duplicate seeded rule type: ' . $type];
            }
            $singletonSeen[$type] = true;
        }
        if (profile_matching_rule_is_hide_only_type($type)) {
            $normalized['weight'] = 0.0;
        }
        if ($normalized['active'] === 1 && $normalized['weight'] > 0) {
            $weights[$key] = $normalized['weight'];
        }
        $cleanRules[$key] = $normalized;
    }
    if ($weights !== [] && !profile_catalog_weights_valid($weights)) {
        return ['ok' => false, 'error' => 'Imported scoring weights must sum to 1.000.'];
    }

    $allowedCompat = ['exact', 'personality_matrix', 'behaviour_ordinal', 'default_mismatch'];
    $cleanCompat = [];
    foreach ($compat as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Invalid compatibility rule row.'];
        }
        $fieldKey = trim((string) ($row['field_key'] ?? ''));
        $ruleType = (string) ($row['rule_type'] ?? 'exact');
        if (!profile_catalog_slug_valid($fieldKey) || !in_array($ruleType, $allowedCompat, true)) {
            return ['ok' => false, 'error' => 'Invalid compatibility rule for ' . $fieldKey];
        }
        $config = $row['config_json'] ?? [];
        if (!is_array($config)) {
            return ['ok' => false, 'error' => 'Compatibility config for ' . $fieldKey . ' must be an object.'];
        }
        $cleanCompat[$fieldKey] = [
            'field_key' => $fieldKey,
            'rule_type' => $ruleType,
            'priority' => (int) ($row['priority'] ?? 0),
            'config_json' => $config,
        ];
    }

    $pdo = db();
    $pdo->exec('DELETE FROM profile_matching_rules');
    foreach ($cleanRules as $rule) {
        $pdo->prepare(
            'INSERT INTO profile_matching_rules
                (rule_key, label, rule_type, sort_order, active, weight, field_keys, score_config, hide_mode, hide_config)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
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

    if (db_table_columns('profile_compat_rules') !== []) {
        $pdo->exec('DELETE FROM profile_compat_rules');
        $knownFields = [];
        if (profile_catalog_tables_exist()) {
            $knownFields = $pdo->query('SELECT field_key FROM profile_fields')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $knownFields = array_flip($knownFields);
        }
        $insertCompat = $pdo->prepare(
            'INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority) VALUES (?, ?, ?, ?)'
        );
        foreach ($cleanCompat as $row) {
            if ($knownFields !== [] && !isset($knownFields[$row['field_key']])) {
                continue;
            }
            $insertCompat->execute([
                $row['field_key'],
                $row['rule_type'],
                json_encode($row['config_json'], JSON_THROW_ON_ERROR),
                $row['priority'],
            ]);
        }
    }

    if (is_array($settings) && array_key_exists('matching_enabled', $settings) && profile_matching_settings_table_exists()) {
        $pdo->prepare(
            'INSERT INTO profile_matching_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        )->execute(['matching_enabled', !empty($settings['matching_enabled']) ? 1 : 0]);
    }

    return [
        'ok' => true,
        'summary' => count($cleanRules) . ' matching rules, ' . count($cleanCompat) . ' compatibility rules',
    ];
}

/** @return list<string> */
function admin_ie_user_safe_columns(): array
{
    $allowed = [
        'age', 'suburb', 'lat', 'lng', 'gender', 'looking_for',
        'relationship_intent', 'children_current', 'children_future',
        'smoking', 'alcohol', 'activity_level', 'lifestyle_pattern', 'personality',
        'education', 'occupation_category', 'religion', 'politics', 'diet', 'pets',
        'communication_style', 'transport', 'profile_tier',
        'pref_age_min', 'pref_age_max', 'pref_distance_km', 'deleted_at',
    ];
    $existing = db_table_columns('users');
    return array_values(array_intersect($allowed, $existing));
}

/** @return array{users:list<array<string,mixed>>} */
function admin_ie_export_users(): array
{
    if (db_table_columns('users') === []) {
        return ['users' => []];
    }
    $cols = admin_ie_user_safe_columns();
    $select = 'username';
    if ($cols !== []) {
        $select .= ', ' . implode(', ', array_map(
            static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`',
            $cols
        ));
    }
    $rows = db()->query("SELECT {$select} FROM users ORDER BY username")->fetchAll() ?: [];

    $valuesByUser = [];
    if (db_table_columns('user_profile_values') !== []) {
        $valueRows = db()->query(
            'SELECT u.username, v.field_key, v.value_slug
             FROM user_profile_values v
             JOIN users u ON u.id = v.user_id
             ORDER BY u.username, v.field_key, v.value_slug'
        )->fetchAll() ?: [];
        foreach ($valueRows as $row) {
            $valuesByUser[(string) $row['username']][] = [
                'field_key' => (string) $row['field_key'],
                'value_slug' => (string) $row['value_slug'],
            ];
        }
    }

    $optionPrefsByUser = [];
    if (db_table_columns('user_match_option_prefs') !== []) {
        $prefRows = db()->query(
            'SELECT u.username, p.field_key, p.value_slug, p.mode
             FROM user_match_option_prefs p
             JOIN users u ON u.id = p.user_id
             ORDER BY u.username, p.field_key, p.value_slug'
        )->fetchAll() ?: [];
        foreach ($prefRows as $row) {
            $optionPrefsByUser[(string) $row['username']][] = [
                'field_key' => (string) $row['field_key'],
                'value_slug' => (string) $row['value_slug'],
                'mode' => (string) $row['mode'],
            ];
        }
    }

    $fieldPrefsByUser = [];
    if (db_table_columns('user_match_preferences') !== []) {
        $prefCols = db_table_columns('user_match_preferences');
        $selectPrefs = 'u.username, p.field_key, p.mode';
        foreach (['target_enum', 'target_min', 'target_max', 'target_distance_km'] as $extra) {
            if (in_array($extra, $prefCols, true)) {
                $selectPrefs .= ', p.' . $extra;
            }
        }
        $prefRows = db()->query(
            "SELECT {$selectPrefs}
             FROM user_match_preferences p
             JOIN users u ON u.id = p.user_id
             ORDER BY u.username, p.field_key"
        )->fetchAll() ?: [];
        foreach ($prefRows as $row) {
            $item = [
                'field_key' => (string) $row['field_key'],
                'mode' => (string) $row['mode'],
            ];
            foreach (['target_enum', 'target_min', 'target_max', 'target_distance_km'] as $extra) {
                if (array_key_exists($extra, $row)) {
                    $item[$extra] = $row[$extra];
                }
            }
            $fieldPrefsByUser[(string) $row['username']][] = $item;
        }
    }

    $users = [];
    foreach ($rows as $row) {
        $username = (string) $row['username'];
        unset($row['username']);
        $users[] = [
            'username' => $username,
            'profile' => $row,
            'profile_values' => $valuesByUser[$username] ?? [],
            'match_option_prefs' => $optionPrefsByUser[$username] ?? [],
            'match_preferences' => $fieldPrefsByUser[$username] ?? [],
        ];
    }
    return ['users' => $users];
}

/** @return array<string,int> */
function admin_ie_username_ids(): array
{
    $map = [];
    foreach (db()->query('SELECT id, username FROM users')->fetchAll() ?: [] as $row) {
        $map[(string) $row['username']] = (int) $row['id'];
    }
    return $map;
}

/** @return array{ok:bool,error?:string,summary?:string} */
function admin_ie_import_users(array $data): array
{
    $users = $data['users'] ?? null;
    if (!is_array($users)) {
        return ['ok' => false, 'error' => 'Users export has no user list.'];
    }
    $ids = admin_ie_username_ids();
    $safeCols = admin_ie_user_safe_columns();
    $updated = 0;
    $skipped = 0;
    $pdo = db();

    $hasValues = db_table_columns('user_profile_values') !== [];
    $hasOptionPrefs = db_table_columns('user_match_option_prefs') !== [];
    $hasFieldPrefs = db_table_columns('user_match_preferences') !== [];
    $optionModes = ['hard', 'prefer', 'prefer_not', 'ignore', 'never'];
    $fieldModes = ['required', 'preferred', 'ignore'];

    foreach ($users as $item) {
        if (!is_array($item)) {
            return ['ok' => false, 'error' => 'Invalid user row.'];
        }
        $username = trim((string) ($item['username'] ?? ''));
        if ($username === '' || !isset($ids[$username])) {
            $skipped++;
            continue;
        }
        $userId = $ids[$username];
        $profile = $item['profile'] ?? [];
        if (is_array($profile) && $safeCols !== []) {
            $sets = [];
            $params = [];
            foreach ($safeCols as $col) {
                if (!array_key_exists($col, $profile)) {
                    continue;
                }
                $sets[] = '`' . str_replace('`', '``', $col) . '` = ?';
                $params[] = $profile[$col];
            }
            if ($sets !== []) {
                $params[] = $userId;
                $pdo->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
            }
        }

        if ($hasValues) {
            $pdo->prepare('DELETE FROM user_profile_values WHERE user_id = ?')->execute([$userId]);
            $values = $item['profile_values'] ?? [];
            if (is_array($values) && $values !== []) {
                $ins = $pdo->prepare(
                    'INSERT INTO user_profile_values (user_id, field_key, value_slug) VALUES (?, ?, ?)'
                );
                foreach ($values as $value) {
                    if (!is_array($value)) {
                        continue;
                    }
                    $fieldKey = trim((string) ($value['field_key'] ?? ''));
                    $slug = trim((string) ($value['value_slug'] ?? ''));
                    if ($fieldKey === '' || $slug === '') {
                        continue;
                    }
                    $ins->execute([$userId, $fieldKey, $slug]);
                }
            }
        }

        if ($hasOptionPrefs) {
            $pdo->prepare('DELETE FROM user_match_option_prefs WHERE user_id = ?')->execute([$userId]);
            $prefs = $item['match_option_prefs'] ?? [];
            if (is_array($prefs) && $prefs !== []) {
                $ins = $pdo->prepare(
                    'INSERT INTO user_match_option_prefs (user_id, field_key, value_slug, mode) VALUES (?, ?, ?, ?)'
                );
                foreach ($prefs as $pref) {
                    if (!is_array($pref)) {
                        continue;
                    }
                    $mode = (string) ($pref['mode'] ?? 'ignore');
                    if (!in_array($mode, $optionModes, true)) {
                        $mode = 'ignore';
                    }
                    $fieldKey = trim((string) ($pref['field_key'] ?? ''));
                    $slug = trim((string) ($pref['value_slug'] ?? ''));
                    if ($fieldKey === '' || $slug === '') {
                        continue;
                    }
                    $ins->execute([$userId, $fieldKey, $slug, $mode]);
                }
            }
        }

        if ($hasFieldPrefs) {
            $prefCols = db_table_columns('user_match_preferences');
            $pdo->prepare('DELETE FROM user_match_preferences WHERE user_id = ?')->execute([$userId]);
            $prefs = $item['match_preferences'] ?? [];
            if (is_array($prefs) && $prefs !== []) {
                foreach ($prefs as $pref) {
                    if (!is_array($pref)) {
                        continue;
                    }
                    $fieldKey = trim((string) ($pref['field_key'] ?? ''));
                    $mode = (string) ($pref['mode'] ?? 'ignore');
                    if ($fieldKey === '' || !in_array($mode, $fieldModes, true)) {
                        continue;
                    }
                    $row = ['user_id' => $userId, 'field_key' => $fieldKey, 'mode' => $mode];
                    foreach (['target_enum', 'target_min', 'target_max', 'target_distance_km'] as $extra) {
                        if (in_array($extra, $prefCols, true) && array_key_exists($extra, $pref)) {
                            $row[$extra] = $pref[$extra];
                        }
                    }
                    $colSql = implode(', ', array_map(
                        static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`',
                        array_keys($row)
                    ));
                    $placeholders = implode(', ', array_fill(0, count($row), '?'));
                    $pdo->prepare("INSERT INTO user_match_preferences ({$colSql}) VALUES ({$placeholders})")
                        ->execute(array_values($row));
                }
            }
        }
        $updated++;
    }

    return [
        'ok' => true,
        'summary' => $updated . ' users updated, ' . $skipped . ' skipped (unknown username)',
    ];
}

/** @return array{reports:list<array<string,mixed>>} */
function admin_ie_export_reports(): array
{
    if (db_table_columns('reports') === []) {
        return ['reports' => []];
    }
    $hasStatus = db_column_exists('reports', 'status');
    $statusSelect = $hasStatus ? 'r.status' : "'open' AS status";
    $reviewedSelect = db_column_exists('reports', 'reviewed_at') ? 'r.reviewed_at' : 'NULL AS reviewed_at';
    $sql = "SELECT {$statusSelect}, {$reviewedSelect}, r.reason, r.created_at,
                   rep.username AS reporter, tgt.username AS reported,
                   rev.username AS reviewed_by
            FROM reports r
            JOIN users rep ON rep.id = r.reporter_id
            JOIN users tgt ON tgt.id = r.reported_id
            LEFT JOIN users rev ON rev.id = r.reviewed_by
            ORDER BY r.created_at, r.id";
    if (!db_column_exists('reports', 'reviewed_by')) {
        $sql = "SELECT {$statusSelect}, {$reviewedSelect}, r.reason, r.created_at,
                       rep.username AS reporter, tgt.username AS reported,
                       NULL AS reviewed_by
                FROM reports r
                JOIN users rep ON rep.id = r.reporter_id
                JOIN users tgt ON tgt.id = r.reported_id
                ORDER BY r.created_at, r.id";
    }
    $rows = db()->query($sql)->fetchAll() ?: [];
    $reports = [];
    foreach ($rows as $row) {
        $reports[] = [
            'reporter' => (string) $row['reporter'],
            'reported' => (string) $row['reported'],
            'reason' => (string) $row['reason'],
            'status' => (string) $row['status'],
            'created_at' => (string) $row['created_at'],
            'reviewed_at' => $row['reviewed_at'] !== null ? (string) $row['reviewed_at'] : null,
            'reviewed_by' => $row['reviewed_by'] !== null ? (string) $row['reviewed_by'] : null,
        ];
    }
    return ['reports' => $reports];
}

/** @return array{ok:bool,error?:string,summary?:string} */
function admin_ie_import_reports(array $data): array
{
    if (db_table_columns('reports') === []) {
        return ['ok' => false, 'error' => 'Reports table is missing.'];
    }
    $reports = $data['reports'] ?? null;
    if (!is_array($reports)) {
        return ['ok' => false, 'error' => 'Reports export has no report list.'];
    }
    $ids = admin_ie_username_ids();
    $hasStatus = db_column_exists('reports', 'status');
    $hasReviewedAt = db_column_exists('reports', 'reviewed_at');
    $hasReviewedBy = db_column_exists('reports', 'reviewed_by');
    $allowedReasons = ['harassment', 'fake', 'other'];
    $added = 0;
    $skipped = 0;
    $pdo = db();
    $exists = $pdo->prepare(
        'SELECT 1 FROM reports WHERE reporter_id = ? AND reported_id = ? AND reason = ? AND created_at = ? LIMIT 1'
    );

    foreach ($reports as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Invalid report row.'];
        }
        $reporter = trim((string) ($row['reporter'] ?? ''));
        $reported = trim((string) ($row['reported'] ?? ''));
        $reason = (string) ($row['reason'] ?? '');
        $created = trim((string) ($row['created_at'] ?? ''));
        if (!isset($ids[$reporter], $ids[$reported]) || !in_array($reason, $allowedReasons, true) || $created === '') {
            $skipped++;
            continue;
        }
        $exists->execute([$ids[$reporter], $ids[$reported], $reason, $created]);
        if ($exists->fetch()) {
            $skipped++;
            continue;
        }
        $cols = ['reporter_id', 'reported_id', 'reason', 'created_at'];
        $vals = [$ids[$reporter], $ids[$reported], $reason, $created];
        if ($hasStatus) {
            $status = (string) ($row['status'] ?? 'open');
            if (!in_array($status, ['open', 'dismissed'], true)) {
                $status = 'open';
            }
            $cols[] = 'status';
            $vals[] = $status;
        }
        if ($hasReviewedAt && !empty($row['reviewed_at'])) {
            $cols[] = 'reviewed_at';
            $vals[] = $row['reviewed_at'];
        }
        if ($hasReviewedBy && !empty($row['reviewed_by']) && isset($ids[(string) $row['reviewed_by']])) {
            $cols[] = 'reviewed_by';
            $vals[] = $ids[(string) $row['reviewed_by']];
        }
        $colSql = implode(', ', $cols);
        $placeholders = implode(', ', array_fill(0, count($vals), '?'));
        $pdo->prepare("INSERT INTO reports ({$colSql}) VALUES ({$placeholders})")->execute($vals);
        $added++;
    }

    return [
        'ok' => true,
        'summary' => $added . ' reports added, ' . $skipped . ' skipped',
    ];
}

/** @return array{entries:list<array<string,mixed>>} */
function admin_ie_export_audit(): array
{
    if (db_table_columns('audit_log') === []) {
        return ['entries' => []];
    }
    $rows = db()->query(
        'SELECT a.action, a.target_type, a.target_id, a.created_at, u.username AS admin_username
         FROM audit_log a
         JOIN users u ON u.id = a.admin_id
         ORDER BY a.created_at, a.id'
    )->fetchAll() ?: [];
    $entries = [];
    foreach ($rows as $row) {
        $entries[] = [
            'admin_username' => (string) $row['admin_username'],
            'action' => (string) $row['action'],
            'target_type' => (string) $row['target_type'],
            'target_id' => (int) $row['target_id'],
            'created_at' => (string) $row['created_at'],
        ];
    }
    return ['entries' => $entries];
}

/** @return array{ok:bool,error?:string,summary?:string} */
function admin_ie_import_audit(array $data): array
{
    if (db_table_columns('audit_log') === []) {
        return ['ok' => false, 'error' => 'Audit log table is missing.'];
    }
    $entries = $data['entries'] ?? null;
    if (!is_array($entries)) {
        return ['ok' => false, 'error' => 'Audit export has no entries.'];
    }
    $ids = admin_ie_username_ids();
    $added = 0;
    $skipped = 0;
    $pdo = db();
    $exists = $pdo->prepare(
        'SELECT 1 FROM audit_log
         WHERE admin_id = ? AND action = ? AND target_type = ? AND target_id = ? AND created_at = ?
         LIMIT 1'
    );
    $insert = $pdo->prepare(
        'INSERT INTO audit_log (admin_id, action, target_type, target_id, created_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($entries as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Invalid audit row.'];
        }
        $adminName = trim((string) ($row['admin_username'] ?? ''));
        $action = trim((string) ($row['action'] ?? ''));
        $targetType = trim((string) ($row['target_type'] ?? ''));
        $created = trim((string) ($row['created_at'] ?? ''));
        if (!isset($ids[$adminName]) || $action === '' || $targetType === '' || $created === '') {
            $skipped++;
            continue;
        }
        $targetId = (int) ($row['target_id'] ?? 0);
        $exists->execute([$ids[$adminName], $action, $targetType, $targetId, $created]);
        if ($exists->fetch()) {
            $skipped++;
            continue;
        }
        $insert->execute([$ids[$adminName], $action, $targetType, $targetId, $created]);
        $added++;
    }
    return [
        'ok' => true,
        'summary' => $added . ' audit entries added, ' . $skipped . ' skipped',
    ];
}
