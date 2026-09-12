<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_catalog.php';

function profile_catalog_admin_ready(): bool
{
    return profile_catalog_tables_exist();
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

function profile_catalog_admin_option_in_use(string $fieldKey, string $valueSlug): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM user_profile_values WHERE field_key = ? AND value_slug = ? LIMIT 1'
    );
    $stmt->execute([$fieldKey, $valueSlug]);
    if ($stmt->fetch()) {
        return true;
    }
    $stmt = db()->prepare(
        'SELECT 1 FROM user_match_option_prefs WHERE field_key = ? AND value_slug = ? LIMIT 1'
    );
    $stmt->execute([$fieldKey, $valueSlug]);
    return (bool) $stmt->fetch();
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

function profile_catalog_admin_create_field(array $data): array
{
    $fieldKey = trim((string) ($data['field_key'] ?? ''));
    $label = trim((string) ($data['label'] ?? ''));
    $fieldType = ($data['field_type'] ?? '') === 'chip' ? 'chip' : 'enum';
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
        db()->prepare(
            'INSERT INTO profile_field_options (field_key, value_slug, label, sort_order, active, is_sentinel)
             VALUES (?, ?, ?, 99, 1, 1)'
        )->execute([$fieldKey, 'prefer_not_say', 'Prefer not to say']);
        db()->prepare(
            'INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority)
             VALUES (?, ?, ?, 0)'
        )->execute([
            $fieldKey,
            'exact',
            json_encode(['match_score' => 1.0, 'mismatch_score' => 0.4, 'sentinel_score' => 0.5], JSON_THROW_ON_ERROR),
        ]);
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
    $tier = ($data['tier'] ?? '') === 'advanced' ? 'advanced' : 'core';
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $maxSelections = max(0, (int) ($data['max_selections'] ?? 0));
    $active = !empty($data['active']) ? 1 : 0;
    $allowMatch = !empty($data['allow_match_modes']) ? 1 : 0;

    if ($label === '') {
        return ['ok' => false, 'error' => 'Label is required.'];
    }
    if ($active === 0
        && ($field['field_type'] ?? '') === 'enum'
        && ($field['tier'] ?? '') === 'core'
        && profile_catalog_admin_active_core_count($fieldKey) < 1
    ) {
        return ['ok' => false, 'error' => 'At least one active core enum field is required.'];
    }

    db()->prepare(
        'UPDATE profile_fields SET label=?, tier=?, sort_order=?, active=?, max_selections=?, allow_match_modes=? WHERE field_key=?'
    )->execute([$label, $tier, $sortOrder, $active, $maxSelections, $allowMatch, $fieldKey]);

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
    if (profile_catalog_admin_option_in_use((string) $option['field_key'], (string) $option['value_slug'])) {
        return ['ok' => false, 'error' => 'Option has user data. Deactivate instead.'];
    }
    db()->prepare('DELETE FROM profile_field_options WHERE id = ?')->execute([$id]);
    profile_catalog_clear_cache();
    return ['ok' => true];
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

function profile_catalog_admin_update_components(array $components): array
{
    $weights = [];
    foreach ($components as $componentKey => $data) {
        $weights[$componentKey] = (float) ($data['weight'] ?? 0);
    }
    if (!profile_catalog_weights_valid($weights)) {
        return ['ok' => false, 'error' => 'Component weights must sum to 0.92 (age uses fixed 0.08).'];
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

function profile_catalog_admin_update_hard_rule(string $ruleKey, array $data): array
{
    $label = trim((string) ($data['label'] ?? ''));
    $active = !empty($data['active']) ? 1 : 0;
    $field = trim((string) ($data['field'] ?? ''));
    $pairsRaw = trim((string) ($data['pairs'] ?? ''));
    if ($label === '' || $field === '') {
        return ['ok' => false, 'error' => 'Label and field are required.'];
    }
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
    if ($pairs === []) {
        return ['ok' => false, 'error' => 'Add at least one conflict pair (slug_a, slug_b per line).'];
    }
    $config = ['field' => $field, 'pairs' => $pairs];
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
    $pdo->exec('DELETE FROM profile_fields');
    profile_catalog_clear_cache();
    return profile_catalog_seed_if_empty();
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
