<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/profile_catalog.php';
require_once __DIR__ . '/../includes/profile_catalog_admin.php';
require_once __DIR__ . '/../includes/profile_catalog_admin_help.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'profile_matching';
$catalogReady = profile_catalog_admin_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_matching_settings') {
        $enabled = !empty($_POST['matching_enabled']);
        $result = profile_catalog_admin_update_matching_enabled($enabled);
        if ($result['ok']) {
            audit_log($adminId, 'profile_matching_settings_update', 'profile_matching_settings', 0);
            flash_set('success', $enabled
                ? 'Match % and profile matching enabled.'
                : 'Match % and profile matching disabled.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not save matching settings.');
        }
        redirect('admin/profile_matching.php#matching-settings');
    }

    if (!$catalogReady) {
        flash_set('error', 'Run migration_profile_catalog.sql first.');
        redirect('admin/profile_matching.php');
    }

    if ($action === 'update_matching_rules') {
        $posted = $_POST['rules'] ?? [];
        if (!is_array($posted)) {
            flash_set('error', 'Invalid matching rule data.');
            redirect('admin/profile_matching.php');
        }
        $result = profile_catalog_admin_update_matching_rules($posted);
        if ($result['ok']) {
            audit_log($adminId, 'profile_matching_rules_update', 'profile_matching_rules', 0);
            flash_set('success', 'Matching rules saved.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update matching rules.');
        }
        redirect('admin/profile_matching.php#matching-rules');
    } elseif ($action === 'create_matching_rule') {
        $result = profile_catalog_admin_create_matching_rule($_POST);
        if ($result['ok']) {
            audit_log($adminId, 'profile_matching_rule_create', 'profile_matching_rules', 0);
            flash_set('success', 'Matching rule created. Adjust scoring weights so they sum to 1.000, then save.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not create matching rule.');
        }
        $created = (string) ($result['rule_key'] ?? '');
        redirect('admin/profile_matching.php' . ($created !== '' ? '#rule-' . urlencode($created) : '#add-item'));
    } elseif ($action === 'delete_matching_rule') {
        $ruleKey = trim((string) ($_POST['rule_key'] ?? ''));
        $result = profile_catalog_admin_delete_matching_rule($ruleKey);
        if ($result['ok']) {
            audit_log($adminId, 'profile_matching_rule_delete', 'profile_matching_rules', 0);
            flash_set('success', 'Matching rule deleted. Rebalance scoring weights to 1.000 if needed.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not delete matching rule.');
        }
        redirect('admin/profile_matching.php#matching-rules');
    } elseif ($action === 'update_compat') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $ruleType = trim((string) ($_POST['rule_type'] ?? 'exact'));
        $config = [];
        if ($ruleType === 'personality_matrix') {
            $config = profile_catalog_admin_build_matrix_config($fieldKey, $_POST['matrix'] ?? []);
        } elseif ($ruleType === 'behaviour_ordinal') {
            $config = profile_catalog_admin_build_ordinal_config($_POST);
        } else {
            $config = profile_catalog_admin_build_exact_config($_POST);
        }
        $result = profile_catalog_admin_update_compat_rule($fieldKey, $ruleType, $config);
        if ($result['ok']) {
            audit_log($adminId, 'profile_compat_update', 'profile_compat', 0);
            flash_set('success', 'Compatibility rule updated for ' . $fieldKey . '.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update rule.');
        }
        redirect('admin/profile_matching.php#compat-' . urlencode($fieldKey));
    } elseif ($action === 'create_compat') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $ruleType = trim((string) ($_POST['rule_type'] ?? 'exact'));
        $result = profile_catalog_admin_create_compat_rule($fieldKey, $ruleType);
        if ($result['ok']) {
            audit_log($adminId, 'profile_compat_create', 'profile_compat', 0);
            flash_set('success', 'Compatibility rule created for ' . $fieldKey . '. Configure it below.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not create rule.');
        }
        redirect('admin/profile_matching.php#compat-' . urlencode($fieldKey));
    } elseif ($action === 'delete_compat') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_delete_compat_rule($fieldKey);
        if ($result['ok']) {
            audit_log($adminId, 'profile_compat_delete', 'profile_compat', 0);
            flash_set('success', 'Compatibility rule deleted. Scoring will use fallback values for this field.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not delete rule.');
        }
        redirect('admin/profile_matching.php#compat-rules');
    } elseif ($action === 'reset_defaults') {
        if (profile_catalog_admin_reset_defaults()) {
            audit_log($adminId, 'profile_catalog_reset', 'profile_catalog', 0);
            flash_set('success', 'Profile catalog reset to defaults.');
        } else {
            flash_set('error', 'Reset failed.');
        }
        redirect('admin/profile_matching.php');
    }
}

if ($catalogReady) {
    profile_catalog_seed_if_empty();
    if (function_exists('profile_matching_rules_seed_if_empty')) {
        profile_matching_rules_seed_if_empty();
    }
}

$matchingRulesReady = profile_catalog_admin_matching_rules_ready();
$matchingRules = $matchingRulesReady ? profile_catalog_admin_fetch_matching_rules() : [];
$compatRules = $catalogReady ? profile_catalog_admin_fetch_compat_rules() : [];
$allFields = $catalogReady ? profile_catalog_admin_fetch_fields() : [];
$activeFieldKeys = [];
$enumFields = [];
$pairFields = [];
foreach ($allFields as $f) {
    if ((int) ($f['active'] ?? 0) === 1) {
        $activeFieldKeys[] = $f['field_key'];
        $pairFields[] = $f;
    }
    if (($f['field_type'] ?? '') === 'enum' && (int) ($f['active'] ?? 0) === 1) {
        $enumFields[] = $f;
    }
}

$compatByField = [];
foreach ($compatRules as $rule) {
    $compatByField[$rule['field_key']] = $rule;
}

$enumFieldsWithoutRule = [];
foreach ($enumFields as $f) {
    if (!isset($compatByField[$f['field_key']])) {
        $enumFieldsWithoutRule[] = $f;
    }
}

$weightSum = 0.0;
foreach ($matchingRules as $rule) {
    if ((int) $rule['active'] === 1 && (float) $rule['weight'] > 0) {
        $weightSum += (float) $rule['weight'];
    }
}

$matchingSettingsReady = profile_matching_settings_table_exists();
$matchingEnabled = profile_matching_enabled();

ob_start();
?>
<div class="card">
    <h1>Profile matching</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <div class="section-divider matching-settings-panel" id="matching-settings">
        <h2>Match % feature</h2>
        <?php if (!$matchingSettingsReady): ?>
        <div class="alert alert-info">Run <code>migration_profile_matching_enabled.sql</code> to enable this toggle.</div>
        <?php else: ?>
        <form method="post" class="profile-admin-form matching-settings-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_matching_settings">
            <div class="matching-settings-row">
                <label class="matching-settings-toggle">
                    <input type="checkbox" name="matching_enabled" value="1"<?= $matchingEnabled ? ' checked' : '' ?>>
                    Enable Match % and profile matching
                </label>
                <button type="submit" class="btn btn-primary btn-sm">Save</button>
            </div>
            <p class="admin-field-hint admin-field-hint--below">When off, the Directory lists eligible members without match %, matching hide rules, or Best match sort. Settings below stay saved for when you turn matching back on.</p>
        </form>
        <?php if (!$matchingEnabled): ?>
        <div class="alert alert-warning">Matching is currently <strong>off</strong> for all members.</div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if (!$catalogReady): ?>
    <div class="alert alert-info">Run <code>migration_profile_catalog.sql</code> first, then install defaults on Profile fields.</div>
    <?php else: ?>

    <div class="admin-help-banner">
        <?= profile_catalog_admin_page_intro_html() ?>
        <p class="muted">Full reference: <code>MATCHING.md</code> in the project root.</p>
    </div>

    <div class="section-divider" id="add-item">
        <h2>Add matching item</h2>
        <p class="muted">Choose an item type, fill in the form, then add. Use the sections below to edit or delete existing items. Gender, distance, Essential, Never, age, and Prefer overlap are already seeded.</p>
        <div class="form-group">
            <label for="matching-item-type">Item type</label>
            <select id="matching-item-type" class="matching-item-type-select">
                <option value="rule">Matching rule</option>
                <option value="compat">Compatibility rule</option>
            </select>
        </div>

        <div class="matching-add-panel matching-add-panel-rule" data-add-panel="rule">
            <?php if (!$matchingRulesReady): ?>
            <div class="alert alert-info">Run <code>migration_profile_matching_rules.sql</code> to add matching rules.</div>
            <?php else: ?>
            <form method="post" class="profile-admin-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_matching_rule">
                <div class="form-row">
                    <div class="form-group">
                        <label for="add-rule-type">Rule type</label>
                        <select id="add-rule-type" name="rule_type" class="matching-add-rule-type">
                            <option value="field_score">Field score</option>
                            <option value="field_pair_conflict">Field clash</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Rule key</label>
                        <input type="text" name="rule_key" required maxlength="50" pattern="[a-z0-9_]+" placeholder="e.g. values_alignment">
                    </div>
                    <div class="form-group">
                        <label>Label</label>
                        <input type="text" name="label" required maxlength="100">
                    </div>
                    <div class="form-group matching-add-weight-group">
                        <label>Weight</label>
                        <input type="number" step="0.001" min="0" max="1" name="weight" value="0.05">
                    </div>
                    <div class="form-group">
                        <label>Sort order</label>
                        <input type="number" name="sort_order" value="99">
                    </div>
                </div>
                <p class="admin-field-hint admin-field-hint--below">Rule key: lowercase letters, numbers, underscores. Gender, distance, Essential, Never, age, and Prefer overlap are already seeded — add only field score or field clash.</p>
                <div class="form-group">
                    <label><input type="checkbox" name="active" value="1" checked> Active</label>
                </div>
                <div class="matching-add-score-fields">
                    <div class="form-group">
                        <label>Fields in this rule</label>
                        <div class="component-field-picker">
                            <?php foreach ($activeFieldKeys as $fk): ?>
                            <label class="component-field-chip">
                                <input type="checkbox" name="field_keys[]" value="<?= e($fk) ?>">
                                <?= e($fk) ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="matching-add-clash-fields" hidden>
                    <div class="form-group">
                        <label>Field</label>
                        <select name="field">
                            <?php foreach ($pairFields as $f): ?>
                            <option value="<?= e($f['field_key']) ?>"><?= e($f['label']) ?> (<?= e($f['field_key']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Conflict pairs (one per line: slug_a, slug_b)</label>
                        <textarea name="pairs" rows="3" placeholder="dont_want, want"></textarea>
                    </div>
                    <p class="admin-field-hint admin-field-hint--below">Works both ways — A+B or B+A hides the match.</p>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Add matching rule</button>
            </form>
            <?php endif; ?>
        </div>

        <div class="matching-add-panel matching-add-panel-compat" data-add-panel="compat" hidden>
            <form method="post" class="profile-admin-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_compat">
                <div class="form-row">
                    <div class="form-group">
                        <label>Profile field</label>
                        <select name="field_key" required>
                            <?php if ($enumFieldsWithoutRule === []): ?>
                            <option value="">All enum fields already have rules</option>
                            <?php else: ?>
                            <?php foreach ($enumFieldsWithoutRule as $f): ?>
                            <option value="<?= e($f['field_key']) ?>"><?= e($f['label']) ?> (<?= e($f['field_key']) ?>)</option>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Initial rule type</label>
                        <select name="rule_type">
                            <option value="exact">Exact match / mismatch</option>
                            <option value="personality_matrix">Personality matrix</option>
                            <option value="behaviour_ordinal">Behaviour ordinal</option>
                        </select>
                    </div>
                </div>
                <p class="admin-field-hint admin-field-hint--below"><?= e(profile_catalog_admin_compat_intro()) ?></p>
                <button type="submit" class="btn btn-primary btn-sm"<?= $enumFieldsWithoutRule === [] ? ' disabled' : '' ?>>Add compatibility rule</button>
            </form>
        </div>
    </div>

    <div class="section-divider" id="matching-rules">
        <h2>Matching rules</h2>
        <?php if (!$matchingRulesReady): ?>
        <div class="alert alert-info">Run <code>migration_profile_matching_rules.sql</code> then refresh this page.</div>
        <?php else: ?>
        <form method="post" id="profile-matching-rules-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_matching_rules">
            <p class="muted">Scoring weights (active, above 0): <span id="weight-sum-display"><?= number_format($weightSum, 3) ?></span> / 1.000. Hide-only rules are not counted.</p>
            <?php profile_catalog_admin_render_help_box(
                profile_catalog_admin_matching_rules_intro_html(),
                'How matching rules work'
            ); ?>
            <div class="score-component-list matching-rule-list">
                <?php foreach ($matchingRules as $rule):
                    $rk = $rule['rule_key'];
                    $type = $rule['rule_type'];
                    $fkeys = $rule['field_keys'] ?? [];
                    $hideMode = $rule['hide_mode'];
                    $hideConfig = $rule['hide_config'] ?? [];
                    $isScoring = profile_matching_rule_is_scoring_type($type);
                    $pairFieldOptions = $type === 'interests'
                        ? array_values(array_filter($pairFields, static fn(array $f): bool => $f['field_key'] === 'interests'))
                        : ($type === 'field_score'
                            ? array_values(array_filter($pairFields, static fn(array $f): bool => in_array($f['field_key'], $fkeys, true)))
                            : $pairFields);
                ?>
                <div class="score-component-item matching-rule-card" id="rule-<?= e($rk) ?>">
                    <?php if ($type === 'field_score'): ?>
                    <div class="score-component-fields">
                        <span class="score-component-fields-label">Fields in this rule</span>
                        <div class="component-field-picker">
                            <?php foreach ($activeFieldKeys as $fk): ?>
                            <label class="component-field-chip">
                                <input type="checkbox" name="rules[<?= e($rk) ?>][field_keys][]" value="<?= e($fk) ?>"<?= in_array($fk, $fkeys, true) ? ' checked' : '' ?>>
                                <?= e($fk) ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php elseif ($type === 'match_prefer_overlap'): ?>
                    <p class="muted score-component-fields-note">Uses all Prefer / Prefer not buttons — no field list. Essential and Never hiding are separate rules.</p>
                    <?php elseif ($type === 'age'): ?>
                    <p class="muted score-component-fields-note">Uses the viewer’s age min–max slider vs their age.</p>
                    <?php elseif ($type === 'interests'): ?>
                    <p class="muted score-component-fields-note">Counts shared interest chips (overlap, capped).</p>
                    <?php endif; ?>
                    <div class="score-component-meta">
                        <div class="score-component-meta-field">
                            <span class="score-component-meta-label">Key</span>
                            <code><?= e($rk) ?></code>
                        </div>
                        <div class="score-component-meta-field">
                            <span class="score-component-meta-label">Type</span>
                            <span><?= e(profile_matching_rule_type_label($type)) ?></span>
                        </div>
                        <div class="score-component-meta-field score-component-meta-field--grow">
                            <label class="score-component-meta-label" for="rule-label-<?= e($rk) ?>">Label</label>
                            <input type="text" id="rule-label-<?= e($rk) ?>" name="rules[<?= e($rk) ?>][label]" value="<?= e($rule['label']) ?>" required maxlength="100" class="input-sm">
                        </div>
                        <?php if ($isScoring): ?>
                        <div class="score-component-meta-field">
                            <label class="score-component-meta-label" for="rule-weight-<?= e($rk) ?>">Weight</label>
                            <input type="number" step="0.001" min="0" max="1" id="rule-weight-<?= e($rk) ?>" name="rules[<?= e($rk) ?>][weight]" value="<?= e((string) $rule['weight']) ?>" class="input-sm component-weight-input" data-weight-input>
                        </div>
                        <?php endif; ?>
                        <div class="score-component-meta-field">
                            <label class="score-component-meta-label" for="rule-sort-<?= e($rk) ?>">Sort</label>
                            <input type="number" id="rule-sort-<?= e($rk) ?>" name="rules[<?= e($rk) ?>][sort_order]" value="<?= (int) $rule['sort_order'] ?>" class="input-sm">
                        </div>
                        <div class="score-component-meta-field score-component-meta-field--active">
                            <span class="score-component-meta-label">Active</span>
                            <label><input type="checkbox" name="rules[<?= e($rk) ?>][active]" value="1"<?= (int) $rule['active'] ? ' checked' : '' ?>> Yes</label>
                        </div>
                        <div class="score-component-meta-field score-component-meta-field--actions">
                            <button type="submit"
                                    form="delete-rule-<?= e($rk) ?>"
                                    class="btn btn-danger btn-sm"
                                    data-confirm="Delete matching rule <?= e($rk) ?>?">Delete</button>
                        </div>
                    </div>
                    <?php if ($type === 'age'): ?>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="rules[<?= e($rk) ?>][hide_age_range]" value="1"<?= $hideMode === 'type_default' ? ' checked' : '' ?>>
                            Hide people outside the viewer’s age range
                        </label>
                    </div>
                    <?php elseif (in_array($type, ['gender_looking_for', 'distance', 'user_never', 'user_essential'], true)): ?>
                    <p class="admin-field-hint admin-field-hint--below">Hides from Directory when this rule is active. Inactive rules are ignored but kept for later.</p>
                    <?php elseif (in_array($type, ['field_score', 'interests'], true)): ?>
                    <div class="matching-rule-hide-pairs">
                        <label>
                            <input type="checkbox" name="rules[<?= e($rk) ?>][hide_pairs]" value="1" class="matching-hide-pairs-toggle" data-rule="<?= e($rk) ?>"<?= $hideMode === 'conflict_pairs' ? ' checked' : '' ?>>
                            Hide on conflict pairs
                        </label>
                        <div class="matching-hide-pairs-panel" data-rule="<?= e($rk) ?>"<?= $hideMode !== 'conflict_pairs' ? ' hidden' : '' ?>>
                            <div class="form-group">
                                <label>Field</label>
                                <select name="rules[<?= e($rk) ?>][hide_field]">
                                    <?php foreach ($pairFieldOptions as $f): ?>
                                    <option value="<?= e($f['field_key']) ?>"<?= ($hideConfig['field'] ?? '') === $f['field_key'] ? ' selected' : '' ?>><?= e($f['label']) ?> (<?= e($f['field_key']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Conflict pairs (one per line: slug_a, slug_b)</label>
                                <textarea name="rules[<?= e($rk) ?>][pairs]" rows="3"><?= e(profile_catalog_admin_pairs_to_text($hideConfig['pairs'] ?? [])) ?></textarea>
                            </div>
                            <p class="admin-field-hint admin-field-hint--below">Pairs must use a field from this rule. Works both ways.</p>
                        </div>
                    </div>
                    <?php elseif ($type === 'field_pair_conflict'): ?>
                    <div class="form-group">
                        <label>Field</label>
                        <select name="rules[<?= e($rk) ?>][field]">
                            <?php foreach ($pairFields as $f): ?>
                            <option value="<?= e($f['field_key']) ?>"<?= ($hideConfig['field'] ?? '') === $f['field_key'] ? ' selected' : '' ?>><?= e($f['label']) ?> (<?= e($f['field_key']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Conflict pairs (one per line: slug_a, slug_b)</label>
                        <textarea name="rules[<?= e($rk) ?>][pairs]" rows="3"><?= e(profile_catalog_admin_pairs_to_text($hideConfig['pairs'] ?? [])) ?></textarea>
                    </div>
                    <p class="admin-field-hint admin-field-hint--below">Works both ways — A+B or B+A hides the match.</p>
                    <?php endif; ?>
                    <?php profile_catalog_admin_render_help_box('<p>' . e(profile_catalog_admin_matching_rule_help($type, $rk)) . '</p>'); ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if ($matchingRules === []): ?>
            <p class="muted">No matching rules yet. Add one above.</p>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">Save matching rules</button>
        </form>
        <?php foreach ($matchingRules as $rule): ?>
        <form method="post" id="delete-rule-<?= e($rule['rule_key']) ?>" class="inline-delete-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_matching_rule">
            <input type="hidden" name="rule_key" value="<?= e($rule['rule_key']) ?>">
        </form>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="section-divider" id="compat-rules">
        <h2>Compatibility rules</h2>
        <?php profile_catalog_admin_render_help_box(profile_catalog_admin_compat_intro_html(), 'How compatibility rules work'); ?>
        <?php foreach ($enumFields as $field):
            $fk = $field['field_key'];
            $rule = $compatByField[$fk] ?? null;
            if ($rule === null) {
                continue;
            }
            $ruleType = $rule['rule_type'] ?? 'exact';
            $config = $rule['config_json'] ?? [];
            $fieldOpts = profile_catalog_admin_fetch_options($fk);
            $activeSlugs = [];
            foreach ($fieldOpts as $opt) {
                if ((int) ($opt['active'] ?? 0) === 1 && (int) ($opt['is_sentinel'] ?? 0) !== 1) {
                    $activeSlugs[] = $opt['value_slug'];
                }
            }
        ?>
        <div class="compat-rule-card" id="compat-<?= e($fk) ?>">
            <h3><?= e($field['label']) ?> (<code><?= e($fk) ?></code>)</h3>
            <?php profile_catalog_admin_render_help_box(
                profile_catalog_admin_compat_field_hint_html($fk, (string) $field['label'], $ruleType),
                'About this field'
            ); ?>
            <form method="post" class="profile-admin-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_compat">
                <input type="hidden" name="field_key" value="<?= e($fk) ?>">
                <div class="form-group">
                    <label>Rule type</label>
                    <select name="rule_type" class="compat-rule-type-select" data-field="<?= e($fk) ?>">
                        <option value="exact"<?= $ruleType === 'exact' ? ' selected' : '' ?>>Exact match / mismatch</option>
                        <option value="personality_matrix"<?= $ruleType === 'personality_matrix' ? ' selected' : '' ?>>Personality matrix</option>
                        <option value="behaviour_ordinal"<?= $ruleType === 'behaviour_ordinal' ? ' selected' : '' ?>>Behaviour ordinal</option>
                    </select>
                </div>

                <div class="compat-panel compat-panel-exact" data-field="<?= e($fk) ?>"<?= $ruleType !== 'exact' ? ' hidden' : '' ?>>
                    <div class="compat-score-toolbar">
                        <div class="compat-score-field">
                            <label>Match score</label>
                            <input type="number" step="0.1" min="0" max="1" name="match_score" value="<?= e((string) ($config['match_score'] ?? 1.0)) ?>">
                        </div>
                        <div class="compat-score-field">
                            <label>Mismatch score</label>
                            <input type="number" step="0.1" min="0" max="1" name="mismatch_score" value="<?= e((string) ($config['mismatch_score'] ?? 0.4)) ?>">
                        </div>
                        <div class="compat-score-field">
                            <label>Sentinel score</label>
                            <input type="number" step="0.1" min="0" max="1" name="sentinel_score" value="<?= e((string) ($config['sentinel_score'] ?? 0.5)) ?>">
                        </div>
                        <div class="compat-score-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Save rule</button>
                            <button type="submit"
                                    form="delete-compat-<?= e($fk) ?>"
                                    class="btn btn-danger btn-sm"
                                    data-confirm="Delete compatibility rule for <?= e($fk) ?>?">Delete</button>
                        </div>
                    </div>
                    <p class="admin-field-hint admin-field-hint--below"><?= profile_catalog_admin_compat_exact_hint_html() ?></p>
                </div>

                <div class="compat-panel compat-panel-ordinal" data-field="<?= e($fk) ?>"<?= $ruleType !== 'behaviour_ordinal' ? ' hidden' : '' ?>>
                    <div class="form-group">
                        <label>Order (comma-separated slugs, low → high)</label>
                        <input type="text" name="order" value="<?= e(implode(', ', $config['order'] ?? ['none', 'social', 'regular'])) ?>">
                    </div>
                    <div class="compat-score-toolbar">
                        <div class="compat-score-field">
                            <label>Adjacent score</label>
                            <input type="number" step="0.1" min="0" max="1" name="adjacent_score" value="<?= e((string) ($config['adjacent_score'] ?? 0.5)) ?>">
                        </div>
                        <div class="compat-score-field">
                            <label>Far score</label>
                            <input type="number" step="0.1" min="0" max="1" name="far_score" value="<?= e((string) ($config['far_score'] ?? 0.0)) ?>">
                        </div>
                        <div class="compat-score-field">
                            <label>Sentinel score</label>
                            <input type="number" step="0.1" min="0" max="1" name="sentinel_score" value="<?= e((string) ($config['sentinel_score'] ?? 0.5)) ?>">
                        </div>
                        <div class="compat-score-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Save rule</button>
                            <button type="submit"
                                    form="delete-compat-<?= e($fk) ?>"
                                    class="btn btn-danger btn-sm"
                                    data-confirm="Delete compatibility rule for <?= e($fk) ?>?">Delete</button>
                        </div>
                    </div>
                    <p class="admin-field-hint admin-field-hint--below">Same level = 1.0 automatically. One step apart on the list = adjacent. Two or more steps = far. “Prefer not to say” = sentinel.</p>
                </div>

                <?php if (count($activeSlugs) >= 2): ?>
                <div class="compat-panel compat-panel-matrix" data-field="<?= e($fk) ?>"<?= $ruleType !== 'personality_matrix' ? ' hidden' : '' ?>>
                    <div class="table-scroll">
                    <table class="compat-matrix">
                        <thead>
                            <tr>
                                <th></th>
                                <?php foreach ($activeSlugs as $col): ?>
                                <th><code><?= e($col) ?></code></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($activeSlugs as $rowSlug): ?>
                        <tr>
                            <th><code><?= e($rowSlug) ?></code></th>
                            <?php foreach ($activeSlugs as $colSlug):
                                $pairKey = $rowSlug . '|' . $colSlug;
                                $val = $config['pairs'][$pairKey] ?? ($rowSlug === $colSlug ? 1.0 : 0.4);
                            ?>
                            <td>
                                <input type="number" step="0.1" min="0" max="1" name="matrix[<?= e($pairKey) ?>]" value="<?= e((string) $val) ?>" class="input-xs">
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <div class="compat-score-toolbar compat-score-toolbar--after-matrix">
                        <div class="compat-score-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Save rule</button>
                            <button type="submit"
                                    form="delete-compat-<?= e($fk) ?>"
                                    class="btn btn-danger btn-sm"
                                    data-confirm="Delete compatibility rule for <?= e($fk) ?>?">Delete</button>
                        </div>
                    </div>
                    <p class="admin-field-hint admin-field-hint--below">Diagonal (same vs same) is always 1.0. Empty cells default to 0.4. “Prefer not to say” uses 0.5.</p>
                </div>
                <?php else: ?>
                <div class="compat-panel compat-panel-matrix" data-field="<?= e($fk) ?>"<?= $ruleType !== 'personality_matrix' ? ' hidden' : '' ?>>
                    <p class="muted">Add at least two active options to this field before the matrix can be edited.</p>
                    <div class="compat-score-toolbar">
                        <div class="compat-score-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Save rule</button>
                            <button type="submit"
                                    form="delete-compat-<?= e($fk) ?>"
                                    class="btn btn-danger btn-sm"
                                    data-confirm="Delete compatibility rule for <?= e($fk) ?>?">Delete</button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </form>
        </div>
        <?php endforeach; ?>
        <?php foreach ($enumFields as $field):
            if (isset($compatByField[$field['field_key']])) {
                continue;
            }
        ?>
        <div class="compat-rule-card compat-rule-card--missing" id="compat-<?= e($field['field_key']) ?>">
            <h3><?= e($field['label']) ?> (<code><?= e($field['field_key']) ?></code>)</h3>
            <p class="muted">No rule yet — using fallback scoring (same 1.0, different 0.4, prefer not to say 0.5). Add a rule above or here:</p>
            <form method="post" class="profile-admin-form inline-form-row">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_compat">
                <input type="hidden" name="field_key" value="<?= e($field['field_key']) ?>">
                <select name="rule_type">
                    <option value="exact">Exact</option>
                    <option value="personality_matrix">Matrix</option>
                    <option value="behaviour_ordinal">Ordinal</option>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm">Add rule</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
    <?php foreach ($compatRules as $rule): ?>
    <form method="post" id="delete-compat-<?= e($rule['field_key']) ?>" class="inline-delete-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_compat">
        <input type="hidden" name="field_key" value="<?= e($rule['field_key']) ?>">
    </form>
    <?php endforeach; ?>

    <?php
    $ieSection = 'matching';
    require __DIR__ . '/_import_export_panel.php';
    ?>

    <div class="section-divider">
        <h2>Reset</h2>
        <p class="muted">Restore all fields, options, matching rules, and compatibility rules to factory defaults. User profile data is not deleted.</p>
        <form method="post" onsubmit="return confirm('Reset entire profile catalog to defaults?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_defaults">
            <button type="submit" class="btn btn-danger btn-sm">Reset catalog to defaults</button>
        </form>
    </div>

    <?php endif; ?>
</div>
<?php
render_layout('Admin Profile Matching', ob_get_clean(), $admin);
