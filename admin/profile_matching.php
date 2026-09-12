<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/profile_catalog.php';
require_once __DIR__ . '/../includes/profile_catalog_admin.php';

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'profile_matching';
$catalogReady = profile_catalog_admin_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if (!$catalogReady) {
        flash_set('error', 'Run migration_profile_catalog.sql first.');
        redirect('admin/profile_matching.php');
    }

    if ($action === 'update_components') {
        $posted = $_POST['components'] ?? [];
        if (!is_array($posted)) {
            flash_set('error', 'Invalid component data.');
            redirect('admin/profile_matching.php');
        }
        $result = profile_catalog_admin_update_components($posted);
        if ($result['ok']) {
            audit_log($adminId, 'profile_components_update', 'profile_catalog', 0);
            flash_set('success', 'Score components updated.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update components.');
        }
        redirect('admin/profile_matching.php');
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
    } elseif ($action === 'update_hard_rule') {
        $ruleKey = trim((string) ($_POST['rule_key'] ?? ''));
        $result = profile_catalog_admin_update_hard_rule($ruleKey, $_POST);
        if ($result['ok']) {
            audit_log($adminId, 'profile_hard_rule_update', 'profile_hard_rule', 0);
            flash_set('success', 'Hard rule updated.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update hard rule.');
        }
        redirect('admin/profile_matching.php#hard-' . urlencode($ruleKey));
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
}

$components = $catalogReady ? profile_catalog_admin_fetch_components() : [];
$compatRules = $catalogReady ? profile_catalog_admin_fetch_compat_rules() : [];
$hardRules = $catalogReady ? profile_catalog_admin_fetch_hard_rules() : [];
$allFields = $catalogReady ? profile_catalog_admin_fetch_fields() : [];
$activeFieldKeys = [];
foreach ($allFields as $f) {
    if ((int) ($f['active'] ?? 0) === 1) {
        $activeFieldKeys[] = $f['field_key'];
    }
}

$compatByField = [];
foreach ($compatRules as $rule) {
    $compatByField[$rule['field_key']] = $rule;
}

$weightSum = 0.0;
foreach ($components as $c) {
    $weightSum += (float) $c['weight'];
}

ob_start();
?>
<div class="card">
    <h1>Profile matching</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <?php if (!$catalogReady): ?>
    <div class="alert alert-info">Run <code>migration_profile_catalog.sql</code> first, then install defaults on Profile fields.</div>
    <?php else: ?>

    <p class="muted">Age score uses a fixed weight of 0.08. Component weights below must sum to <strong>0.92</strong>.</p>

    <form method="post" id="profile-components-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_components">
        <h2>Score components</h2>
        <p class="muted">Current sum: <span id="weight-sum-display"><?= number_format($weightSum, 3) ?></span> / 0.920</p>
        <div class="table-scroll">
        <table class="data-table data-table--profile-components">
            <thead>
                <tr>
                    <th>Key</th>
                    <th>Label</th>
                    <th>Weight</th>
                    <th>Sort</th>
                    <th>Active</th>
                    <th>Fields in component</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($components as $c): ?>
            <?php $ck = $c['component_key']; $fkeys = $c['field_keys'] ?? []; ?>
            <tr>
                <td data-label="Key"><code><?= e($ck) ?></code></td>
                <td data-label="Label">
                    <input type="text" name="components[<?= e($ck) ?>][label]" value="<?= e($c['label']) ?>" required maxlength="100" class="input-sm">
                </td>
                <td data-label="Weight">
                    <input type="number" step="0.001" min="0" max="1" name="components[<?= e($ck) ?>][weight]" value="<?= e((string) $c['weight']) ?>" class="input-sm component-weight-input" data-weight-input>
                </td>
                <td data-label="Sort">
                    <input type="number" name="components[<?= e($ck) ?>][sort_order]" value="<?= (int) $c['sort_order'] ?>" class="input-sm">
                </td>
                <td data-label="Active">
                    <label><input type="checkbox" name="components[<?= e($ck) ?>][active]" value="1"<?= (int) $c['active'] ? ' checked' : '' ?>> Yes</label>
                </td>
                <td data-label="Fields">
                    <?php if ($ck === 'match_prefer_overlap'): ?>
                    <span class="muted">Uses all user prefer modes (no field list)</span>
                    <?php else: ?>
                    <div class="component-field-picker">
                        <?php foreach ($activeFieldKeys as $fk): ?>
                        <label class="component-field-chip">
                            <input type="checkbox" name="components[<?= e($ck) ?>][field_keys][]" value="<?= e($fk) ?>"<?= in_array($fk, $fkeys, true) ? ' checked' : '' ?>>
                            <?= e($fk) ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <button type="submit" class="btn btn-primary">Save components</button>
    </form>

    <div class="section-divider" id="compat-rules">
        <h2>Compatibility rules</h2>
        <?php foreach ($allFields as $field):
            if (($field['field_type'] ?? '') !== 'enum' || (int) ($field['active'] ?? 0) !== 1) {
                continue;
            }
            $fk = $field['field_key'];
            $rule = $compatByField[$fk] ?? null;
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
                    <div class="form-row">
                        <div class="form-group">
                            <label>Match score</label>
                            <input type="number" step="0.1" min="0" max="1" name="match_score" value="<?= e((string) ($config['match_score'] ?? 1.0)) ?>">
                        </div>
                        <div class="form-group">
                            <label>Mismatch score</label>
                            <input type="number" step="0.1" min="0" max="1" name="mismatch_score" value="<?= e((string) ($config['mismatch_score'] ?? 0.4)) ?>">
                        </div>
                        <div class="form-group">
                            <label>Sentinel score</label>
                            <input type="number" step="0.1" min="0" max="1" name="sentinel_score" value="<?= e((string) ($config['sentinel_score'] ?? 0.5)) ?>">
                        </div>
                    </div>
                </div>

                <div class="compat-panel compat-panel-ordinal" data-field="<?= e($fk) ?>"<?= $ruleType !== 'behaviour_ordinal' ? ' hidden' : '' ?>>
                    <div class="form-group">
                        <label>Order (comma-separated slugs)</label>
                        <input type="text" name="order" value="<?= e(implode(', ', $config['order'] ?? ['none', 'social', 'regular'])) ?>">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Adjacent score</label>
                            <input type="number" step="0.1" min="0" max="1" name="adjacent_score" value="<?= e((string) ($config['adjacent_score'] ?? 0.5)) ?>">
                        </div>
                        <div class="form-group">
                            <label>Far score</label>
                            <input type="number" step="0.1" min="0" max="1" name="far_score" value="<?= e((string) ($config['far_score'] ?? 0.0)) ?>">
                        </div>
                        <div class="form-group">
                            <label>Sentinel score</label>
                            <input type="number" step="0.1" min="0" max="1" name="sentinel_score" value="<?= e((string) ($config['sentinel_score'] ?? 0.5)) ?>">
                        </div>
                    </div>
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
                </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary btn-sm">Save rule</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="section-divider" id="hard-rules">
        <h2>Hard filter rules</h2>
        <p class="muted">Global conflicts applied before directory scoring (in addition to per-user Essential match prefs).</p>
        <?php foreach ($hardRules as $hr):
            $config = $hr['config_json'] ?? [];
        ?>
        <div class="hard-rule-card" id="hard-<?= e($hr['rule_key']) ?>">
            <h3><?= e($hr['label']) ?> (<code><?= e($hr['rule_key']) ?></code>)</h3>
            <form method="post" class="profile-admin-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_hard_rule">
                <input type="hidden" name="rule_key" value="<?= e($hr['rule_key']) ?>">
                <div class="form-group">
                    <label>Label</label>
                    <input type="text" name="label" value="<?= e($hr['label']) ?>" required maxlength="100">
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="active" value="1"<?= (int) $hr['active'] ? ' checked' : '' ?>> Active</label>
                </div>
                <div class="form-group">
                    <label>Field key</label>
                    <input type="text" name="field" value="<?= e((string) ($config['field'] ?? '')) ?>" required maxlength="50">
                </div>
                <div class="form-group">
                    <label>Conflict pairs (one per line: slug_a, slug_b)</label>
                    <textarea name="pairs" rows="4"><?= e(profile_catalog_admin_pairs_to_text($config['pairs'] ?? [])) ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Save hard rule</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="section-divider">
        <h2>Reset</h2>
        <p class="muted">Restore all fields, options, components, and rules to factory defaults. User profile data is not deleted.</p>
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
