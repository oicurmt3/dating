<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_catalog.php';
require_once __DIR__ . '/profile_hard_rules.php';
require_once __DIR__ . '/profile_matching_rules.php';

function profile_catalog_admin_ready(): bool
{
    return profile_catalog_tables_exist();
}

function profile_catalog_admin_update_matching_enabled(bool $enabled): array
{
    if (!profile_matching_settings_table_exists()) {
        return ['ok' => false, 'error' => 'Run migration_profile_matching_enabled.sql first.'];
    }
    db()->prepare(
        'INSERT INTO profile_matching_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute(['matching_enabled', $enabled ? 1 : 0]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_field_in_use(string $fieldKey): bool
{
    $stmt = db()->prepare('SELECT 1 FROM user_profile_values WHERE field_key = ? LIMIT 1');
    $stmt->execute([$fieldKey]);
    if ($stmt->fetch()) {
        return true;
    }
    $stmt = db()->prepare('SELECT 1 FROM user_match_option_prefs WHERE field_key = ? LIMIT 1');
    $stmt->execute([$fieldKey]);
    return (bool) $stmt->fetch();
}

/** @return array{profiles:int,prefs:int} */
function profile_catalog_admin_option_usage_counts(string $fieldKey, string $valueSlug): array
{
    $profiles = db()->prepare(
        'SELECT COUNT(*) FROM user_profile_values WHERE field_key = ? AND value_slug = ?'
    );
    $profiles->execute([$fieldKey, $valueSlug]);
    $prefs = db()->prepare(
        'SELECT COUNT(*) FROM user_match_option_prefs WHERE field_key = ? AND value_slug = ?'
    );
    $prefs->execute([$fieldKey, $valueSlug]);
    return [
        'profiles' => (int) $profiles->fetchColumn(),
        'prefs' => (int) $prefs->fetchColumn(),
    ];
}

function profile_catalog_admin_option_in_use(string $fieldKey, string $valueSlug): bool
{
    $usage = profile_catalog_admin_option_usage_counts($fieldKey, $valueSlug);
    return $usage['profiles'] > 0 || $usage['prefs'] > 0;
}

function profile_catalog_admin_option_delete_confirm_message(string $fieldKey, string $valueSlug, string $label): string
{
    $usage = profile_catalog_admin_option_usage_counts($fieldKey, $valueSlug);
    if ($usage['profiles'] === 0 && $usage['prefs'] === 0) {
        return 'Delete option "' . $label . '"?';
    }
    $parts = [];
    if ($usage['profiles'] > 0) {
        $parts[] = $usage['profiles'] . ' profile choice' . ($usage['profiles'] === 1 ? '' : 's');
    }
    if ($usage['prefs'] > 0) {
        $parts[] = $usage['prefs'] . ' match preference' . ($usage['prefs'] === 1 ? '' : 's');
    }
    return 'WARNING: "' . $label . '" is in use (' . implode(', ', $parts) . '). '
        . 'Delete anyway? Those stored values will be removed from member profiles.';
}

function profile_catalog_admin_active_core_count(?string $excludeFieldKey = null): int
{
    $sql = "SELECT COUNT(*) FROM profile_fields WHERE active = 1 AND tier = 'core' AND field_type = 'enum'";
    $params = [];
    if ($excludeFieldKey !== null) {
        $sql .= ' AND field_key != ?';
        $params[] = $excludeFieldKey;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function profile_catalog_admin_fetch_fields(): array
{
    if (!profile_catalog_admin_ready()) {
        return [];
    }
    $fields = db()->query(
        'SELECT f.*, (SELECT COUNT(*) FROM profile_field_options o WHERE o.field_key = f.field_key) AS option_count
         FROM profile_fields f ORDER BY f.sort_order, f.field_key'
    )->fetchAll();
    return $fields ?: [];
}

function profile_catalog_admin_fetch_field(string $fieldKey): ?array
{
    $stmt = db()->prepare('SELECT * FROM profile_fields WHERE field_key = ?');
    $stmt->execute([$fieldKey]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function profile_catalog_admin_fetch_options(string $fieldKey): array
{
    $stmt = db()->prepare(
        'SELECT * FROM profile_field_options WHERE field_key = ? ORDER BY sort_order, value_slug'
    );
    $stmt->execute([$fieldKey]);
    return $stmt->fetchAll() ?: [];
}

function profile_catalog_admin_fetch_option(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM profile_field_options WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function profile_catalog_admin_normalize_field_type(string $type): string
{
    return $type === 'chip' ? 'chip' : 'enum';
}

function profile_catalog_admin_ensure_enum_field_setup(string $fieldKey): void
{
    $stmt = db()->prepare(
        'SELECT 1 FROM profile_field_options WHERE field_key = ? AND value_slug = ? LIMIT 1'
    );
    $stmt->execute([$fieldKey, 'prefer_not_say']);
    if (!$stmt->fetch()) {
        db()->prepare(
            'INSERT INTO profile_field_options (field_key, value_slug, label, sort_order, active, is_sentinel)
             VALUES (?, ?, ?, 99, 1, 1)'
        )->execute([$fieldKey, 'prefer_not_say', 'Prefer not to say']);
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_compat_rules WHERE field_key = ? LIMIT 1');
    $stmt->execute([$fieldKey]);
    if (!$stmt->fetch()) {
        db()->prepare(
            'INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority) VALUES (?, ?, ?, 0)'
        )->execute([
            $fieldKey,
            'exact',
            json_encode(['match_score' => 1.0, 'mismatch_score' => 0.4, 'sentinel_score' => 0.5], JSON_THROW_ON_ERROR),
        ]);
    }
}

function profile_catalog_admin_create_field(array $data): array
{
    $fieldKey = trim((string) ($data['field_key'] ?? ''));
    $label = trim((string) ($data['label'] ?? ''));
    $fieldType = profile_catalog_admin_normalize_field_type((string) ($data['field_type'] ?? ''));
    $tier = ($data['tier'] ?? '') === 'advanced' ? 'advanced' : 'core';
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $maxSelections = max(0, (int) ($data['max_selections'] ?? 0));
    $allowMatch = !empty($data['allow_match_modes']) ? 1 : 0;

    if (!profile_catalog_slug_valid($fieldKey)) {
        return ['ok' => false, 'error' => 'Invalid field key. Use lowercase letters, numbers, underscores.'];
    }
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    if (profile_catalog_admin_fetch_field($fieldKey) !== null) {
        return ['ok' => false, 'error' => 'Field key already exists.'];
    }

    db()->prepare(
        'INSERT INTO profile_fields (field_key, label, field_type, tier, sort_order, active, max_selections, allow_match_modes)
         VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
    )->execute([$fieldKey, $label, $fieldType, $tier, $sortOrder, $maxSelections, $allowMatch]);

    if ($fieldType === 'enum') {
        profile_catalog_admin_ensure_enum_field_setup($fieldKey);
    }

    profile_catalog_clear_cache();
    return ['ok' => true, 'field_key' => $fieldKey];
}

function profile_catalog_admin_update_field(string $fieldKey, array $data): array
{
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return ['ok' => false, 'error' => 'Field not found.'];
    }

    $label = trim((string) ($data['label'] ?? ''));
    $fieldType = profile_catalog_admin_normalize_field_type(
        (string) ($data['field_type'] ?? ($field['field_type'] ?? 'enum'))
    );
    $tier = ($data['tier'] ?? '') === 'advanced' ? 'advanced' : 'core';
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $maxSelections = max(0, (int) ($data['max_selections'] ?? 0));
    $active = !empty($data['active']) ? 1 : 0;
    $allowMatch = !empty($data['allow_match_modes']) ? 1 : 0;
    $oldType = (string) ($field['field_type'] ?? 'enum');

    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }

    $wasCoreEnum = $oldType === 'enum'
        && ($field['tier'] ?? '') === 'core'
        && (int) ($field['active'] ?? 0) === 1;
    $willBeCoreEnum = $fieldType === 'enum' && $tier === 'core' && $active === 1;
    if ($wasCoreEnum && !$willBeCoreEnum && profile_catalog_admin_active_core_count($fieldKey) < 1) {
        return ['ok' => false, 'error' => 'At least one active core enum field is required.'];
    }

    if ($fieldType === 'enum' && $oldType !== 'enum') {
        profile_catalog_admin_ensure_enum_field_setup($fieldKey);
    }

    db()->prepare(
        'UPDATE profile_fields SET label=?, field_type=?, tier=?, sort_order=?, active=?, max_selections=?, allow_match_modes=? WHERE field_key=?'
    )->execute([$label, $fieldType, $tier, $sortOrder, $active, $maxSelections, $allowMatch, $fieldKey]);

    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_toggle_field(string $fieldKey): array
{
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return ['ok' => false, 'error' => 'Field not found.'];
    }
    $newActive = (int) ($field['active'] ?? 0) === 1 ? 0 : 1;
    if ($newActive === 0
        && ($field['field_type'] ?? '') === 'enum'
        && ($field['tier'] ?? '') === 'core'
        && profile_catalog_admin_active_core_count($fieldKey) < 1
    ) {
        return ['ok' => false, 'error' => 'At least one active core enum field is required.'];
    }
    db()->prepare('UPDATE profile_fields SET active = ? WHERE field_key = ?')->execute([$newActive, $fieldKey]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'active' => $newActive];
}

function profile_catalog_admin_delete_field(string $fieldKey): array
{
    if (profile_catalog_admin_field_in_use($fieldKey)) {
        return ['ok' => false, 'error' => 'Field has user data. Deactivate instead.'];
    }
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return ['ok' => false, 'error' => 'Field not found.'];
    }
    db()->prepare('DELETE FROM profile_compat_rules WHERE field_key = ?')->execute([$fieldKey]);
    db()->prepare('DELETE FROM profile_fields WHERE field_key = ?')->execute([$fieldKey]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_slug_from_label(string $label): string
{
    $slug = strtolower($label);
    $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '';
    $slug = trim($slug, '_');
    if ($slug === '') {
        return 'option';
    }
    if (!preg_match('/^[a-z]/', $slug)) {
        $slug = 'opt_' . $slug;
    }
    return mb_substr($slug, 0, 40);
}

function profile_catalog_admin_option_slug_taken(string $fieldKey, string $slug, array $pendingSlugs = []): bool
{
    if (in_array($slug, $pendingSlugs, true)) {
        return true;
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_field_options WHERE field_key = ? AND value_slug = ?');
    $stmt->execute([$fieldKey, $slug]);
    return (bool) $stmt->fetch();
}

function profile_catalog_admin_unique_option_slug(string $fieldKey, string $baseSlug, array $pendingSlugs): string
{
    $baseSlug = mb_substr(trim($baseSlug), 0, 40);
    if ($baseSlug === '') {
        $baseSlug = 'option';
    }
    $slug = $baseSlug;
    $n = 2;
    while (!profile_catalog_slug_valid($slug) || profile_catalog_admin_option_slug_taken($fieldKey, $slug, $pendingSlugs)) {
        $suffix = '_' . $n;
        $slug = mb_substr($baseSlug, 0, max(1, 40 - mb_strlen($suffix))) . $suffix;
        $n++;
        if ($n > 999) {
            break;
        }
    }
    return $slug;
}

/**
 * @return array{label:string, slug:?string}|null
 */
function profile_catalog_admin_parse_option_batch_line(string $line): ?array
{
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
        return null;
    }
    if (str_contains($line, ':')) {
        [$label, $slug] = array_map('trim', explode(':', $line, 2));
        if ($label === '') {
            return null;
        }
        return ['label' => $label, 'slug' => $slug !== '' ? $slug : null];
    }
    return ['label' => $line, 'slug' => null];
}

function profile_catalog_admin_batch_create_options(string $fieldKey, string $text): array
{
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return ['ok' => false, 'error' => 'Field not found.'];
    }
    $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
    $maxStmt = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM profile_field_options WHERE field_key = ?');
    $maxStmt->execute([$fieldKey]);
    $sortOrder = (int) $maxStmt->fetchColumn();

    $pendingSlugs = [];
    $toInsert = [];
    $errors = [];
    $lineNo = 0;

    foreach ($lines as $line) {
        $lineNo++;
        $parsed = profile_catalog_admin_parse_option_batch_line((string) $line);
        if ($parsed === null) {
            continue;
        }
        $label = mb_substr(trim($parsed['label']), 0, 100);
        if ($label === '') {
            $errors[] = 'Line ' . $lineNo . ': label is required.';
            continue;
        }
        $baseSlug = $parsed['slug'] !== null
            ? strtolower(trim($parsed['slug']))
            : profile_catalog_admin_slug_from_label($label);
        if ($parsed['slug'] !== null && !profile_catalog_slug_valid($baseSlug)) {
            $errors[] = 'Line ' . $lineNo . ': invalid slug "' . $baseSlug . '".';
            continue;
        }
        $slug = profile_catalog_admin_unique_option_slug($fieldKey, $baseSlug, $pendingSlugs);
        if (!profile_catalog_slug_valid($slug)) {
            $errors[] = 'Line ' . $lineNo . ': could not derive a valid slug.';
            continue;
        }
        if ($parsed['slug'] !== null && profile_catalog_admin_option_slug_taken($fieldKey, $slug, $pendingSlugs)) {
            $errors[] = 'Line ' . $lineNo . ': slug "' . $slug . '" already exists.';
            continue;
        }
        $sortOrder++;
        $pendingSlugs[] = $slug;
        $toInsert[] = ['label' => $label, 'slug' => $slug, 'sort_order' => $sortOrder];
    }

    if ($toInsert === [] && $errors === []) {
        return ['ok' => false, 'error' => 'No options to import. Add one option per line.'];
    }
    if ($toInsert === []) {
        return ['ok' => false, 'error' => implode(' ', $errors)];
    }

    $insert = db()->prepare(
        'INSERT INTO profile_field_options (field_key, value_slug, label, sort_order, active, is_sentinel)
         VALUES (?, ?, ?, ?, 1, 0)'
    );
    $created = 0;
    foreach ($toInsert as $row) {
        $insert->execute([$fieldKey, $row['slug'], $row['label'], $row['sort_order']]);
        $created++;
    }
    profile_catalog_clear_cache();

    return [
        'ok' => true,
        'created' => $created,
        'errors' => $errors,
    ];
}

function profile_catalog_admin_create_option(string $fieldKey, array $data): array
{
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return ['ok' => false, 'error' => 'Field not found.'];
    }
    $slug = trim((string) ($data['value_slug'] ?? ''));
    $label = trim((string) ($data['label'] ?? ''));
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    if (!profile_catalog_slug_valid($slug)) {
        return ['ok' => false, 'error' => 'Invalid option slug.'];
    }
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_field_options WHERE field_key = ? AND value_slug = ?');
    $stmt->execute([$fieldKey, $slug]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'Option slug already exists for this field.'];
    }
    db()->prepare(
        'INSERT INTO profile_field_options (field_key, value_slug, label, sort_order, active, is_sentinel)
         VALUES (?, ?, ?, ?, 1, 0)'
    )->execute([$fieldKey, $slug, $label, $sortOrder]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'id' => (int) db()->lastInsertId()];
}

function profile_catalog_admin_update_option(int $id, array $data): array
{
    $option = profile_catalog_admin_fetch_option($id);
    if ($option === null) {
        return ['ok' => false, 'error' => 'Option not found.'];
    }
    $label = trim((string) ($data['label'] ?? ''));
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $active = !empty($data['active']) ? 1 : 0;
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    if ((int) ($option['is_sentinel'] ?? 0) === 1 && $active === 0) {
        return ['ok' => false, 'error' => 'Cannot hide the prefer-not-to-say sentinel option.'];
    }
    db()->prepare(
        'UPDATE profile_field_options SET label=?, sort_order=?, active=? WHERE id=?'
    )->execute([$label, $sortOrder, $active, $id]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_toggle_option(int $id): array
{
    $option = profile_catalog_admin_fetch_option($id);
    if ($option === null) {
        return ['ok' => false, 'error' => 'Option not found.'];
    }
    if ((int) ($option['is_sentinel'] ?? 0) === 1) {
        return ['ok' => false, 'error' => 'Cannot hide the prefer-not-to-say sentinel option.'];
    }
    $newActive = (int) ($option['active'] ?? 0) === 1 ? 0 : 1;
    db()->prepare('UPDATE profile_field_options SET active = ? WHERE id = ?')->execute([$newActive, $id]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'active' => $newActive];
}

function profile_catalog_admin_delete_option(int $id): array
{
    $option = profile_catalog_admin_fetch_option($id);
    if ($option === null) {
        return ['ok' => false, 'error' => 'Option not found.'];
    }
    if ((int) ($option['is_sentinel'] ?? 0) === 1) {
        return ['ok' => false, 'error' => 'Cannot delete the prefer-not-to-say sentinel option.'];
    }

    $fieldKey = (string) $option['field_key'];
    $valueSlug = (string) $option['value_slug'];
    $usage = profile_catalog_admin_option_usage_counts($fieldKey, $valueSlug);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM user_profile_values WHERE field_key = ? AND value_slug = ?')
            ->execute([$fieldKey, $valueSlug]);
        $pdo->prepare('DELETE FROM user_match_option_prefs WHERE field_key = ? AND value_slug = ?')
            ->execute([$fieldKey, $valueSlug]);
        $pdo->prepare('DELETE FROM profile_field_options WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Could not delete option.'];
    }

    profile_catalog_clear_cache();
    return [
        'ok' => true,
        'removed_profiles' => $usage['profiles'],
        'removed_prefs' => $usage['prefs'],
    ];
}

function profile_catalog_admin_fetch_components(): array
{
    if (!profile_catalog_admin_ready()) {
        return [];
    }
    $rows = db()->query('SELECT * FROM profile_score_components ORDER BY sort_order')->fetchAll() ?: [];
    foreach ($rows as &$row) {
        $row['field_keys'] = json_decode((string) $row['field_keys'], true) ?: [];
    }
    unset($row);
    return $rows;
}

function profile_catalog_admin_create_component(array $data): array
{
    $componentKey = trim((string) ($data['component_key'] ?? ''));
    $label = trim((string) ($data['label'] ?? ''));
    $weight = (float) ($data['weight'] ?? 0);
    $sortOrder = (int) ($data['sort_order'] ?? 99);
    $active = !empty($data['active']) ? 1 : 0;
    $fieldKeys = $data['field_keys'] ?? [];
    if (!is_array($fieldKeys)) {
        $fieldKeys = [];
    }
    $fieldKeys = array_values(array_unique(array_map('strval', $fieldKeys)));

    if (!profile_catalog_slug_valid($componentKey)) {
        return ['ok' => false, 'error' => 'Invalid component key. Use lowercase letters, numbers, underscores.'];
    }
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_score_components WHERE component_key = ?');
    $stmt->execute([$componentKey]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'Component key already exists.'];
    }
    if ($componentKey === 'match_prefer_overlap' || $componentKey === 'age') {
        $fieldKeys = [];
    }

    db()->prepare(
        'INSERT INTO profile_score_components (component_key, label, weight, sort_order, active, field_keys)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $componentKey,
        $label,
        $weight,
        $sortOrder,
        $active,
        json_encode($fieldKeys, JSON_THROW_ON_ERROR),
    ]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'component_key' => $componentKey];
}

function profile_catalog_admin_delete_component(string $componentKey): array
{
    $componentKey = trim($componentKey);
    if ($componentKey === '') {
        return ['ok' => false, 'error' => 'Component key is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_score_components WHERE component_key = ?');
    $stmt->execute([$componentKey]);
    if (!$stmt->fetch()) {
        return ['ok' => false, 'error' => 'Component not found.'];
    }
    db()->prepare('DELETE FROM profile_score_components WHERE component_key = ?')->execute([$componentKey]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_update_components(array $components): array
{
    $weights = [];
    foreach ($components as $componentKey => $data) {
        $weights[$componentKey] = (float) ($data['weight'] ?? 0);
    }
    if (!profile_catalog_weights_valid($weights)) {
        return ['ok' => false, 'error' => 'Component weights must sum to 1.000 (including age).'];
    }

    foreach ($components as $componentKey => $data) {
        $label = trim((string) ($data['label'] ?? ''));
        $weight = (float) ($data['weight'] ?? 0);
        $sortOrder = (int) ($data['sort_order'] ?? 0);
        $active = !empty($data['active']) ? 1 : 0;
        $fieldKeys = $data['field_keys'] ?? [];
        if (!is_array($fieldKeys)) {
            $fieldKeys = [];
        }
        $fieldKeys = array_values(array_unique(array_map('strval', $fieldKeys)));
        if ($componentKey === 'match_prefer_overlap' || $componentKey === 'age') {
            $fieldKeys = [];
        }
        if ($label === '') {
            return ['ok' => false, 'error' => 'Each component needs a label.'];
        }
        db()->prepare(
            'UPDATE profile_score_components SET label=?, weight=?, sort_order=?, active=?, field_keys=? WHERE component_key=?'
        )->execute([
            $label, $weight, $sortOrder, $active,
            json_encode($fieldKeys, JSON_THROW_ON_ERROR),
            $componentKey,
        ]);
    }
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_fetch_compat_rules(): array
{
    $rows = db()->query('SELECT * FROM profile_compat_rules ORDER BY field_key')->fetchAll() ?: [];
    foreach ($rows as &$row) {
        $row['config_json'] = json_decode((string) $row['config_json'], true) ?: [];
    }
    unset($row);
    return $rows;
}

function profile_catalog_admin_create_compat_rule(string $fieldKey, string $ruleType = 'exact'): array
{
    $fieldKey = trim($fieldKey);
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return ['ok' => false, 'error' => 'Field not found.'];
    }
    if (($field['field_type'] ?? '') !== 'enum') {
        return ['ok' => false, 'error' => 'Compatibility rules apply to enum fields only.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_compat_rules WHERE field_key = ?');
    $stmt->execute([$fieldKey]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'A rule already exists for this field. Edit it below.'];
    }
    $allowed = ['exact', 'personality_matrix', 'behaviour_ordinal', 'default_mismatch'];
    if (!in_array($ruleType, $allowed, true)) {
        $ruleType = 'exact';
    }
    $config = $ruleType === 'behaviour_ordinal'
        ? profile_catalog_admin_build_ordinal_config([])
        : ($ruleType === 'personality_matrix'
            ? ['pairs' => [], 'sentinel_score' => 0.5]
            : profile_catalog_admin_build_exact_config([]));
    db()->prepare(
        'INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority) VALUES (?, ?, ?, 0)'
    )->execute([$fieldKey, $ruleType, json_encode($config, JSON_THROW_ON_ERROR)]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'field_key' => $fieldKey];
}

function profile_catalog_admin_delete_compat_rule(string $fieldKey): array
{
    $fieldKey = trim($fieldKey);
    if ($fieldKey === '') {
        return ['ok' => false, 'error' => 'Field key is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_compat_rules WHERE field_key = ?');
    $stmt->execute([$fieldKey]);
    if (!$stmt->fetch()) {
        return ['ok' => false, 'error' => 'Compatibility rule not found.'];
    }
    db()->prepare('DELETE FROM profile_compat_rules WHERE field_key = ?')->execute([$fieldKey]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_update_compat_rule(string $fieldKey, string $ruleType, array $config): array
{
    $allowed = ['exact', 'personality_matrix', 'behaviour_ordinal', 'default_mismatch'];
    if (!in_array($ruleType, $allowed, true)) {
        return ['ok' => false, 'error' => 'Invalid rule type.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_compat_rules WHERE field_key = ?');
    $stmt->execute([$fieldKey]);
    if (!$stmt->fetch()) {
        db()->prepare(
            'INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority) VALUES (?, ?, ?, 0)'
        )->execute([$fieldKey, $ruleType, json_encode($config, JSON_THROW_ON_ERROR)]);
    } else {
        db()->prepare(
            'UPDATE profile_compat_rules SET rule_type=?, config_json=? WHERE field_key=?'
        )->execute([$ruleType, json_encode($config, JSON_THROW_ON_ERROR), $fieldKey]);
    }
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_fetch_hard_rules(): array
{
    $rows = db()->query('SELECT * FROM profile_hard_rules ORDER BY rule_key')->fetchAll() ?: [];
    foreach ($rows as &$row) {
        $row['config_json'] = json_decode((string) $row['config_json'], true) ?: [];
    }
    unset($row);
    return $rows;
}

function profile_catalog_admin_build_hard_rule_config(array $data): array
{
    $type = trim((string) ($data['hard_rule_type'] ?? 'field_pair_conflict'));
    if (!in_array($type, profile_hard_rule_types(), true)) {
        throw new InvalidArgumentException('Invalid hard rule type.');
    }
    if ($type === 'field_pair_conflict') {
        $field = trim((string) ($data['field'] ?? ''));
        $pairsRaw = trim((string) ($data['pairs'] ?? ''));
        if ($field === '') {
            throw new InvalidArgumentException('Field is required for a field clash rule.');
        }
        $pairs = profile_catalog_admin_parse_pairs_text($pairsRaw);
        if ($pairs === []) {
            throw new InvalidArgumentException('Add at least one conflict pair (slug_a, slug_b per line).');
        }
        return ['type' => $type, 'field' => $field, 'pairs' => $pairs];
    }
    return ['type' => $type];
}

function profile_catalog_admin_create_hard_rule(string $ruleKey, array $data): array
{
    $ruleKey = trim($ruleKey);
    if (!profile_catalog_slug_valid($ruleKey)) {
        return ['ok' => false, 'error' => 'Invalid rule key. Use lowercase letters, numbers, underscores.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_hard_rules WHERE rule_key = ?');
    $stmt->execute([$ruleKey]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'Rule key already exists.'];
    }
    $label = trim((string) ($data['label'] ?? ''));
    $active = !empty($data['active']) ? 1 : 0;
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    try {
        $config = profile_catalog_admin_build_hard_rule_config($data);
    } catch (InvalidArgumentException $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
    db()->prepare(
        'INSERT INTO profile_hard_rules (rule_key, label, active, config_json) VALUES (?, ?, ?, ?)'
    )->execute([$ruleKey, $label, $active, json_encode($config, JSON_THROW_ON_ERROR)]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'rule_key' => $ruleKey];
}

function profile_catalog_admin_delete_hard_rule(string $ruleKey): array
{
    $ruleKey = trim($ruleKey);
    if ($ruleKey === '') {
        return ['ok' => false, 'error' => 'Rule key is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_hard_rules WHERE rule_key = ?');
    $stmt->execute([$ruleKey]);
    if (!$stmt->fetch()) {
        return ['ok' => false, 'error' => 'Hard rule not found.'];
    }
    db()->prepare('DELETE FROM profile_hard_rules WHERE rule_key = ?')->execute([$ruleKey]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_parse_pairs_text(string $pairsRaw): array
{
    $pairs = [];
    foreach (preg_split('/\r\n|\r|\n/', $pairsRaw) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $parts = array_map('trim', explode(',', $line));
        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            $pairs[] = [$parts[0], $parts[1]];
        }
    }
    return $pairs;
}

function profile_catalog_admin_update_hard_rule(string $ruleKey, array $data): array
{
    $label = trim((string) ($data['label'] ?? ''));
    $active = !empty($data['active']) ? 1 : 0;
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    try {
        $config = profile_catalog_admin_build_hard_rule_config($data);
    } catch (InvalidArgumentException $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
    db()->prepare(
        'UPDATE profile_hard_rules SET label=?, active=?, config_json=? WHERE rule_key=?'
    )->execute([$label, $active, json_encode($config, JSON_THROW_ON_ERROR), $ruleKey]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_reset_defaults(): bool
{
    if (!profile_catalog_admin_ready()) {
        return false;
    }
    $pdo = db();
    $pdo->exec('DELETE FROM profile_field_options');
    $pdo->exec('DELETE FROM profile_compat_rules');
    $pdo->exec('DELETE FROM profile_hard_rules');
    $pdo->exec('DELETE FROM profile_score_components');
    if (profile_matching_rules_table_exists()) {
        $pdo->exec('DELETE FROM profile_matching_rules');
    }
    $pdo->exec('DELETE FROM profile_fields');
    profile_catalog_clear_cache();
    $ok = profile_catalog_seed_if_empty();
    if ($ok && function_exists('profile_matching_rules_seed_if_empty')) {
        profile_matching_rules_seed_if_empty();
    }
    return $ok;
}

function profile_catalog_admin_matching_rules_ready(): bool
{
    return profile_matching_rules_table_exists();
}

function profile_catalog_admin_fetch_matching_rules(): array
{
    if (!profile_catalog_admin_matching_rules_ready()) {
        return [];
    }
    profile_matching_rules_seed_if_empty();
    $rows = db()->query('SELECT * FROM profile_matching_rules ORDER BY sort_order, rule_key')->fetchAll() ?: [];
    $out = [];
    foreach ($rows as $row) {
        $out[] = profile_matching_rules_normalize_row($row);
    }
    return $out;
}

function profile_catalog_admin_singleton_type_taken(string $type, ?string $exceptKey = null): bool
{
    if (!in_array($type, profile_matching_rule_singleton_types(), true)) {
        return false;
    }
    $sql = 'SELECT 1 FROM profile_matching_rules WHERE rule_type = ?';
    $params = [$type];
    if ($exceptKey !== null) {
        $sql .= ' AND rule_key != ?';
        $params[] = $exceptKey;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetch();
}

function profile_catalog_admin_create_matching_rule(array $data): array
{
    if (!profile_catalog_admin_matching_rules_ready()) {
        return ['ok' => false, 'error' => 'Run migration_profile_matching_rules.sql first.'];
    }
    $ruleKey = trim((string) ($data['rule_key'] ?? ''));
    $label = trim((string) ($data['label'] ?? ''));
    $type = trim((string) ($data['rule_type'] ?? 'field_score'));
    if (!in_array($type, profile_matching_rule_addable_types(), true)) {
        return ['ok' => false, 'error' => 'You can only add a field score or field clash rule.'];
    }
    if (!profile_catalog_slug_valid($ruleKey)) {
        return ['ok' => false, 'error' => 'Invalid rule key. Use lowercase letters, numbers, underscores.'];
    }
    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_matching_rules WHERE rule_key = ?');
    $stmt->execute([$ruleKey]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'Rule key already exists.'];
    }
    if (profile_catalog_admin_singleton_type_taken($type)) {
        return ['ok' => false, 'error' => 'That system rule type already exists.'];
    }

    $weight = $type === 'field_pair_conflict' ? 0.0 : max(0.0, min(1.0, (float) ($data['weight'] ?? 0)));
    $sortOrder = (int) ($data['sort_order'] ?? 99);
    $active = !empty($data['active']) ? 1 : 0;
    $fieldKeys = $data['field_keys'] ?? [];
    if (!is_array($fieldKeys)) {
        $fieldKeys = [];
    }
    $fieldKeys = array_values(array_unique(array_map('strval', $fieldKeys)));
    $hideMode = 'none';
    $hideConfig = [];
    if ($type === 'field_pair_conflict') {
        $field = trim((string) ($data['field'] ?? ''));
        $pairs = profile_catalog_admin_parse_pairs_text((string) ($data['pairs'] ?? ''));
        if ($field === '' || $pairs === []) {
            return ['ok' => false, 'error' => 'Field clash needs a field and at least one pair (slug_a, slug_b).'];
        }
        $hideMode = 'conflict_pairs';
        $hideConfig = ['field' => $field, 'pairs' => $pairs];
        $fieldKeys = [];
    }

    db()->prepare(
        'INSERT INTO profile_matching_rules
            (rule_key, label, rule_type, sort_order, active, weight, field_keys, score_config, hide_mode, hide_config)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $ruleKey,
        $label,
        $type,
        $sortOrder,
        $active,
        $weight,
        json_encode($fieldKeys, JSON_THROW_ON_ERROR),
        '{}',
        $hideMode,
        json_encode($hideConfig, JSON_THROW_ON_ERROR),
    ]);
    profile_catalog_clear_cache();
    return ['ok' => true, 'rule_key' => $ruleKey];
}

function profile_catalog_admin_delete_matching_rule(string $ruleKey): array
{
    $ruleKey = trim($ruleKey);
    if ($ruleKey === '') {
        return ['ok' => false, 'error' => 'Rule key is required.'];
    }
    $stmt = db()->prepare('SELECT 1 FROM profile_matching_rules WHERE rule_key = ?');
    $stmt->execute([$ruleKey]);
    if (!$stmt->fetch()) {
        return ['ok' => false, 'error' => 'Matching rule not found.'];
    }
    db()->prepare('DELETE FROM profile_matching_rules WHERE rule_key = ?')->execute([$ruleKey]);
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_update_matching_rules(array $posted): array
{
    if (!profile_catalog_admin_matching_rules_ready()) {
        return ['ok' => false, 'error' => 'Run migration_profile_matching_rules.sql first.'];
    }
    $existing = [];
    foreach (profile_catalog_admin_fetch_matching_rules() as $row) {
        $existing[$row['rule_key']] = $row;
    }
    $weights = [];
    foreach ($posted as $ruleKey => $data) {
        if (!isset($existing[$ruleKey]) || !is_array($data)) {
            continue;
        }
        $type = (string) $existing[$ruleKey]['rule_type'];
        $weight = profile_matching_rule_is_hide_only_type($type)
            ? 0.0
            : max(0.0, min(1.0, (float) ($data['weight'] ?? 0)));
        if ((int) (!empty($data['active']) ? 1 : 0) === 1 && $weight > 0) {
            $weights[$ruleKey] = $weight;
        }
    }
    if ($weights !== [] && !profile_catalog_weights_valid($weights)) {
        return ['ok' => false, 'error' => 'Scoring rule weights must sum to 1.000.'];
    }

    foreach ($posted as $ruleKey => $data) {
        if (!isset($existing[$ruleKey]) || !is_array($data)) {
            continue;
        }
        $current = $existing[$ruleKey];
        $type = (string) $current['rule_type'];
        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            return ['ok' => false, 'error' => 'Each rule needs a label.'];
        }
        $active = !empty($data['active']) ? 1 : 0;
        $sortOrder = (int) ($data['sort_order'] ?? $current['sort_order']);
        $weight = profile_matching_rule_is_hide_only_type($type)
            ? 0.0
            : max(0.0, min(1.0, (float) ($data['weight'] ?? 0)));
        $fieldKeys = $current['field_keys'];
        if ($type === 'field_score') {
            $postedKeys = $data['field_keys'] ?? [];
            if (!is_array($postedKeys)) {
                $postedKeys = [];
            }
            $fieldKeys = array_values(array_unique(array_map('strval', $postedKeys)));
        } elseif ($type === 'interests') {
            $fieldKeys = ['interests'];
        } elseif (in_array($type, ['age', 'match_prefer_overlap'], true) || profile_matching_rule_is_hide_only_type($type)) {
            $fieldKeys = [];
        }

        $hideMode = 'none';
        $hideConfig = [];
        if ($type === 'age') {
            $hideMode = !empty($data['hide_age_range']) ? 'type_default' : 'none';
        } elseif (in_array($type, ['gender_looking_for', 'distance', 'user_never', 'user_essential'], true)) {
            $hideMode = 'type_default';
        } elseif ($type === 'field_pair_conflict') {
            $field = trim((string) ($data['field'] ?? ''));
            $pairs = profile_catalog_admin_parse_pairs_text((string) ($data['pairs'] ?? ''));
            if ($field === '' || $pairs === []) {
                return ['ok' => false, 'error' => 'Field clash ' . $ruleKey . ' needs a field and at least one pair.'];
            }
            $hideMode = 'conflict_pairs';
            $hideConfig = ['field' => $field, 'pairs' => $pairs];
        } elseif (in_array($type, ['field_score', 'interests'], true) && !empty($data['hide_pairs'])) {
            $field = trim((string) ($data['hide_field'] ?? ''));
            $allowed = $type === 'interests' ? ['interests'] : $fieldKeys;
            $pairs = profile_catalog_admin_parse_pairs_text((string) ($data['pairs'] ?? ''));
            if ($field === '' || !in_array($field, $allowed, true) || $pairs === []) {
                return ['ok' => false, 'error' => 'Conflict pairs on ' . $ruleKey . ' must use a field from this rule and at least one pair.'];
            }
            $hideMode = 'conflict_pairs';
            $hideConfig = ['field' => $field, 'pairs' => $pairs];
        }

        db()->prepare(
            'UPDATE profile_matching_rules
             SET label=?, sort_order=?, active=?, weight=?, field_keys=?, hide_mode=?, hide_config=?
             WHERE rule_key=?'
        )->execute([
            $label,
            $sortOrder,
            $active,
            $weight,
            json_encode($fieldKeys, JSON_THROW_ON_ERROR),
            $hideMode,
            json_encode($hideConfig, JSON_THROW_ON_ERROR),
            $ruleKey,
        ]);
    }
    profile_catalog_clear_cache();
    return ['ok' => true];
}

function profile_catalog_admin_build_matrix_config(string $fieldKey, array $postedPairs): array
{
    $pairs = [];
    foreach ($postedPairs as $key => $score) {
        if (!is_string($key) || !str_contains($key, '|')) {
            continue;
        }
        $pairs[$key] = max(0.0, min(1.0, (float) $score));
    }
    return ['pairs' => $pairs, 'sentinel_score' => 0.5];
}

function profile_catalog_admin_build_exact_config(array $data): array
{
    return [
        'match_score' => max(0.0, min(1.0, (float) ($data['match_score'] ?? 1.0))),
        'mismatch_score' => max(0.0, min(1.0, (float) ($data['mismatch_score'] ?? 0.4))),
        'sentinel_score' => max(0.0, min(1.0, (float) ($data['sentinel_score'] ?? 0.5))),
    ];
}

function profile_catalog_admin_build_ordinal_config(array $data): array
{
    $orderRaw = trim((string) ($data['order'] ?? ''));
    $order = array_values(array_filter(array_map('trim', explode(',', $orderRaw))));
    if ($order === []) {
        $order = ['none', 'social', 'regular'];
    }
    return [
        'order' => $order,
        'adjacent_score' => max(0.0, min(1.0, (float) ($data['adjacent_score'] ?? 0.5))),
        'far_score' => max(0.0, min(1.0, (float) ($data['far_score'] ?? 0.0))),
        'sentinel_score' => max(0.0, min(1.0, (float) ($data['sentinel_score'] ?? 0.5))),
    ];
}

function profile_catalog_admin_pairs_to_text(array $pairs): string
{
    $lines = [];
    foreach ($pairs as $pair) {
        if (is_array($pair) && count($pair) === 2) {
            $lines[] = $pair[0] . ', ' . $pair[1];
        }
    }
    return implode("\n", $lines);
}

function profile_catalog_admin_render_hard_rule_type_select(
    string $selectedType,
    string $formKey,
    string $layout = 'group',
    ?array $allowedTypes = null
): void {
    $selectId = 'hard-type-' . preg_replace('/[^a-z0-9_-]/i', '-', $formKey);
    $types = $allowedTypes ?? profile_hard_rule_types();
    $optionsHtml = '';
    foreach ($types as $type) {
        if (!in_array($type, profile_hard_rule_types(), true)) {
            continue;
        }
        $sel = $type === $selectedType ? ' selected' : '';
        $optionsHtml .= '<option value="' . e($type) . '"' . $sel . '>' . e(profile_hard_rule_type_label($type)) . '</option>';
    }

    if ($layout === 'meta') {
        echo '<div class="score-component-meta-field hard-rule-meta-field--type">';
        echo '<label class="score-component-meta-label" for="' . e($selectId) . '">Rule type</label>';
        echo '<select id="' . e($selectId) . '" name="hard_rule_type" class="hard-rule-type-select input-sm" data-form="' . e($formKey) . '">';
        echo $optionsHtml;
        echo '</select>';
        echo '</div>';
        return;
    }

    echo '<div class="form-group">';
    echo '<label for="' . e($selectId) . '">Rule type</label>';
    echo '<select id="' . e($selectId) . '" name="hard_rule_type" class="hard-rule-type-select" data-form="' . e($formKey) . '">';
    echo $optionsHtml;
    echo '</select>';
    echo '</div>';
}

function profile_catalog_admin_render_hard_rule_pair_fields(
    array $enumFields,
    array $config,
    string $formKey,
    bool $hidden
): void {
    $field = (string) ($config['field'] ?? '');
    echo '<div class="hard-rule-panel hard-rule-panel-pairs" data-form="' . e($formKey) . '"' . ($hidden ? ' hidden' : '') . '>';
    echo '<div class="form-group">';
    echo '<label>Field</label>';
    echo '<select name="field">';
    foreach ($enumFields as $f) {
        $fk = (string) $f['field_key'];
        $sel = $field === $fk ? ' selected' : '';
        echo '<option value="' . e($fk) . '"' . $sel . '>' . e($f['label']) . ' (' . e($fk) . ')</option>';
    }
    echo '</select>';
    echo '</div>';
    echo '<div class="form-group">';
    echo '<label>Conflict pairs (one per line: slug_a, slug_b)</label>';
    echo '<textarea name="pairs" rows="4">' . e(profile_catalog_admin_pairs_to_text($config['pairs'] ?? [])) . '</textarea>';
    echo '</div>';
    echo '<p class="admin-field-hint admin-field-hint--below">Works both ways — A+B or B+A hides the match.</p>';
    echo '</div>';
}
