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

    if (!$catalogReady) {
        flash_set('error', 'Run migration_profile_catalog.sql first.');
        redirect('admin/profile_matching.php');
    }

    if ($action === 'create_hard_rule') {
        $result = profile_catalog_admin_create_hard_rule(trim((string) ($_POST['rule_key'] ?? '')), $_POST);
        if ($result['ok']) {
            audit_log($adminId, 'profile_hard_rule_create', 'profile_hard_rules', 0);
            flash_set('success', 'Field clash rule created.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not create hard rule.');
        }
        $created = (string) ($result['rule_key'] ?? '');
        redirect('admin/profile_matching.php' . ($created !== '' ? '#rule-' . urlencode($created) : '#add-item'));
    } elseif ($action === 'update_hard_rule') {
        $ruleKey = trim((string) ($_POST['rule_key'] ?? ''));
        $result = profile_catalog_admin_update_hard_rule($ruleKey, $_POST);
        if ($result['ok']) {
            audit_log($adminId, 'profile_hard_rule_update', 'profile_hard_rules', 0);
            flash_set('success', 'Hard rule saved.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update hard rule.');
        }
        redirect('admin/profile_matching.php#rule-' . urlencode($ruleKey));
    } elseif ($action === 'delete_hard_rule') {
        $ruleKey = trim((string) ($_POST['rule_key'] ?? ''));
        $result = profile_catalog_admin_delete_hard_rule($ruleKey);
        if ($result['ok']) {
            audit_log($adminId, 'profile_hard_rule_delete', 'profile_hard_rules', 0);
            flash_set('success', 'Hard rule deleted.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not delete hard rule.');
        }
        redirect('admin/profile_matching.php');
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

$hardRules = $catalogReady ? profile_catalog_admin_fetch_hard_rules() : [];
$hardRulesByCategory = profile_hard_rules_grouped_by_category($hardRules);
$allFields = $catalogReady ? profile_catalog_admin_fetch_fields() : [];
$enumFields = [];
foreach ($allFields as $f) {
    if (($f['field_type'] ?? '') === 'enum' && (int) ($f['active'] ?? 0) === 1) {
        $enumFields[] = $f;
    }
}

ob_start();
?>
<div class="card">
    <h1>Hard rules</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <?php if (!$catalogReady): ?>
    <div class="alert alert-info">Run <code>migration_profile_catalog.sql</code> first, then install defaults on Profile fields.</div>
    <?php else: ?>

    <div class="admin-help-banner">
        <?= profile_catalog_admin_hard_rules_page_intro_html() ?>
        <p class="muted">Full reference: <code>MATCHING.md</code> in the project root.</p>
    </div>

    <div class="section-divider" id="add-item">
        <h2>Add field clash rule</h2>
        <p class="muted">Only <strong>Field clash</strong> rules are added here. Gender, age, distance, Essential, and Deal breaker are seeded system rules — toggle them in the sections below.</p>
        <form method="post" class="profile-admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_hard_rule">
            <input type="hidden" name="hard_rule_type" value="field_pair_conflict">
            <div class="form-row">
                <div class="form-group">
                    <label>Rule key</label>
                    <input type="text" name="rule_key" required maxlength="50" pattern="[a-z0-9_]+" placeholder="e.g. pets_conflict">
                </div>
                <div class="form-group">
                    <label>Label</label>
                    <input type="text" name="label" required maxlength="100" placeholder="e.g. Pets: allergic vs has pets">
                </div>
            </div>
            <?php profile_catalog_admin_render_hard_rule_pair_fields($enumFields, [], 'add', false); ?>
            <div class="form-group">
                <label><input type="checkbox" name="active" value="1" checked> Active</label>
            </div>
            <p class="admin-field-hint admin-field-hint--below">Rule key: lowercase letters, numbers, underscores. One clash pair per line: <code>slug_a, slug_b</code>.</p>
            <button type="submit" class="btn btn-primary btn-sm">Add field clash rule</button>
        </form>
    </div>

    <div class="section-divider" id="hard-rules">
        <h2>Active hard rules</h2>
        <?php profile_catalog_admin_render_help_box(
            profile_catalog_admin_hard_rules_intro_html(),
            'How hard rules work'
        ); ?>
        <?php if ($hardRules === []): ?>
        <p class="muted">No hard rules yet. Add a field clash above or reset the catalog to factory defaults.</p>
        <?php else: ?>
        <?php foreach (profile_hard_rule_category_order() as $category):
            $categoryRules = $hardRulesByCategory[$category] ?? [];
            if ($categoryRules === []) {
                continue;
            }
        ?>
        <section class="hard-rule-category-section" id="hard-rules-<?= e($category) ?>">
            <div class="hard-rule-category-heading">
                <h3><?= e(profile_hard_rule_category_label($category)) ?></h3>
                <p class="muted"><?= e(profile_hard_rule_category_description($category)) ?></p>
            </div>
            <?php foreach ($categoryRules as $rule):
                $rk = (string) $rule['rule_key'];
                $config = is_array($rule['config_json'] ?? null) ? $rule['config_json'] : [];
                $type = profile_hard_rule_type($config);
                $isPairs = $type === 'field_pair_conflict';
                $isFixed = profile_hard_rule_type_is_fixed($type);
            ?>
            <div class="hard-rule-card hard-rule-card--<?= e($category) ?>" id="rule-<?= e($rk) ?>">
                <div class="hard-rule-card-header">
                    <h4><?= e($rule['label']) ?> (<code><?= e($rk) ?></code>)</h4>
                    <span class="hard-rule-category-badge"><?= e(profile_hard_rule_category_label($category)) ?></span>
                </div>
                <form method="post" class="profile-admin-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_hard_rule">
                    <input type="hidden" name="rule_key" value="<?= e($rk) ?>">
                    <input type="hidden" name="hard_rule_type" value="<?= e($type) ?>">
                    <div class="hard-rule-meta score-component-meta">
                        <div class="score-component-meta-field hard-rule-meta-field--type">
                            <span class="score-component-meta-label">Rule type</span>
                            <span class="hard-rule-type-label"><?= e(profile_hard_rule_type_label($type)) ?></span>
                        </div>
                        <div class="score-component-meta-field score-component-meta-field--grow">
                            <label class="score-component-meta-label" for="hard-label-<?= e($rk) ?>">Label</label>
                            <input type="text" id="hard-label-<?= e($rk) ?>" name="label" value="<?= e($rule['label']) ?>" required maxlength="100" class="input-sm">
                        </div>
                        <div class="score-component-meta-field score-component-meta-field--active">
                            <span class="score-component-meta-label">Active</span>
                            <label><input type="checkbox" name="active" value="1"<?= (int) ($rule['active'] ?? 0) ? ' checked' : '' ?>> Yes</label>
                        </div>
                        <div class="score-component-meta-field score-component-meta-field--actions">
                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                            <?php if (!$isFixed): ?>
                            <button type="submit"
                                    form="delete-hard-<?= e($rk) ?>"
                                    class="btn btn-danger btn-sm"
                                    data-confirm="Delete hard rule <?= e($rk) ?>?">Delete</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($isFixed): ?>
                    <p class="admin-field-hint admin-field-hint--below">System rule — toggle Active or edit the label. Members control the values on Profile<?= $category === 'basics' ? ' / setup' : '' ?>.</p>
                    <?php else: ?>
                    <?php profile_catalog_admin_render_hard_rule_pair_fields($enumFields, $config, $rk, false); ?>
                    <?php endif; ?>
                    <?php profile_catalog_admin_render_help_box(profile_catalog_admin_hard_rule_type_help_html($type)); ?>
                </form>
            </div>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
        <?php foreach ($hardRules as $rule):
            $config = is_array($rule['config_json'] ?? null) ? $rule['config_json'] : [];
            $type = profile_hard_rule_type($config);
            if (profile_hard_rule_type_is_fixed($type)) {
                continue;
            }
        ?>
        <form method="post" id="delete-hard-<?= e($rule['rule_key']) ?>" class="inline-delete-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_hard_rule">
            <input type="hidden" name="rule_key" value="<?= e($rule['rule_key']) ?>">
        </form>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php
    $ieSection = 'matching';
    require __DIR__ . '/_import_export_panel.php';
    ?>

    <div class="section-divider">
        <h2>Reset</h2>
        <p class="muted">Restore all fields, options, and hard rules to factory defaults. User profile data is not deleted.</p>
        <form method="post" onsubmit="return confirm('Reset entire profile catalog to defaults?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_defaults">
            <button type="submit" class="btn btn-danger btn-sm">Reset catalog to defaults</button>
        </form>
    </div>

    <?php endif; ?>
</div>
<?php
render_layout('Admin Hard rules', ob_get_clean(), $admin);
