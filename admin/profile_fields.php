<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/profile_catalog.php';
require_once __DIR__ . '/../includes/profile_catalog_admin.php';
require_once __DIR__ . '/../includes/profile_catalog_admin_help.php';
$profileFieldAi = __DIR__ . '/../includes/profile_field_ai.php';
if (is_file($profileFieldAi)) {
    require_once $profileFieldAi;
}

$admin = require_admin();
$adminId = (int) $admin['id'];
$adminPage = 'profile_fields';
$catalogReady = profile_catalog_admin_ready();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if (!$catalogReady) {
        flash_set('error', 'Run migration_profile_catalog.sql first.');
        redirect('admin/profile_fields.php');
    }

    if ($action === 'install_defaults') {
        if (profile_catalog_seed_if_empty()) {
            audit_log($adminId, 'profile_catalog_install', 'profile_catalog', 0);
            flash_set('success', 'Default profile catalog installed.');
        } else {
            flash_set('error', 'Catalog already exists or install failed.');
        }
        redirect('admin/profile_fields.php');
    } elseif ($action === 'create_field') {
        $result = profile_catalog_admin_create_field($_POST);
        if ($result['ok']) {
            $createdKey = (string) ($result['field_key'] ?? '');
            audit_log($adminId, 'profile_field_create', 'profile_field', 0);
            if ($createdKey !== '' && function_exists('profile_field_ai_refresh')) {
                profile_field_ai_refresh($createdKey);
            }
            flash_set('success', 'Field created. Review matching suggestions below.');
            redirect('admin/profile_fields.php' . ($createdKey !== '' ? '?edit=' . urlencode($createdKey) : ''));
        }
        flash_set('error', $result['error'] ?? 'Could not create field.');
        redirect('admin/profile_fields.php');
    } elseif ($action === 'update_field') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_update_field($fieldKey, $_POST);
        if ($result['ok']) {
            audit_log($adminId, 'profile_field_update', 'profile_field', 0);
            if ($fieldKey !== '' && function_exists('profile_field_ai_refresh')) {
                profile_field_ai_refresh($fieldKey);
            }
            flash_set('success', 'Field updated. Review matching suggestions below.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update field.');
        }
        redirect('admin/profile_fields.php' . ($fieldKey !== '' ? '?edit=' . urlencode($fieldKey) : ''));
    } elseif ($action === 'delete_field') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_delete_field($fieldKey);
        if ($result['ok']) {
            audit_log($adminId, 'profile_field_delete', 'profile_field', 0);
            flash_set('success', 'Field deleted.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not delete field.');
        }
        redirect('admin/profile_fields.php');
    } elseif ($action === 'toggle_field') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_toggle_field($fieldKey);
        $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        if ($result['ok']) {
            audit_log($adminId, 'profile_field_toggle', 'profile_field', 0);
            if ($wantsJson) {
                json_response(['ok' => true, 'active' => $result['active'] ?? 0]);
            }
        } elseif ($wantsJson) {
            json_response(['ok' => false, 'error' => $result['error'] ?? 'Toggle failed'], 400);
        } else {
            flash_set('error', $result['error'] ?? 'Could not toggle field.');
        }
        redirect('admin/profile_fields.php');
    } elseif ($action === 'create_option') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_create_option($fieldKey, $_POST);
        if ($result['ok']) {
            $optionId = (int) ($result['id'] ?? 0);
            audit_log($adminId, 'profile_option_create', 'profile_option', $optionId);
            if ($fieldKey !== '' && function_exists('profile_field_ai_refresh')) {
                profile_field_ai_refresh($fieldKey);
            }
            flash_set('success', 'Option created. Review matching suggestions below.');
            $suffix = $fieldKey !== '' ? '?field=' . urlencode($fieldKey) : '';
            if ($optionId > 0 && $suffix !== '') {
                $suffix .= '&edit_option=' . $optionId;
            }
            redirect('admin/profile_fields.php' . $suffix);
        }
        flash_set('error', $result['error'] ?? 'Could not create option.');
        redirect('admin/profile_fields.php?field=' . urlencode($fieldKey));
    } elseif ($action === 'batch_create_options') {
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $batchText = (string) ($_POST['options_batch'] ?? '');
        $result = profile_catalog_admin_batch_create_options($fieldKey, $batchText);
        if ($result['ok']) {
            audit_log($adminId, 'profile_option_batch_create', 'profile_option', 0);
            if ($fieldKey !== '' && function_exists('profile_field_ai_refresh')) {
                profile_field_ai_refresh($fieldKey);
            }
            $msg = 'Imported ' . (int) ($result['created'] ?? 0) . ' option(s).';
            $batchErrors = $result['errors'] ?? [];
            if (is_array($batchErrors) && $batchErrors !== []) {
                $msg .= ' Skipped: ' . implode(' ', $batchErrors);
            }
            flash_set($batchErrors === [] ? 'success' : 'info', $msg);
        } else {
            flash_set('error', $result['error'] ?? 'Could not import options.');
        }
        redirect('admin/profile_fields.php?field=' . urlencode($fieldKey));
    } elseif ($action === 'update_option') {
        $id = (int) ($_POST['id'] ?? 0);
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_update_option($id, $_POST);
        if ($result['ok']) {
            audit_log($adminId, 'profile_option_update', 'profile_option', $id);
            if ($fieldKey !== '' && function_exists('profile_field_ai_refresh')) {
                profile_field_ai_refresh($fieldKey);
            }
            flash_set('success', 'Option updated. Review matching suggestions below.');
        } else {
            flash_set('error', $result['error'] ?? 'Could not update option.');
        }
        $suffix = $fieldKey !== '' ? '?field=' . urlencode($fieldKey) : '';
        if ($result['ok'] && $id > 0 && $suffix !== '') {
            $suffix .= '&edit_option=' . $id;
        }
        redirect('admin/profile_fields.php' . $suffix);
    } elseif ($action === 'delete_option') {
        $id = (int) ($_POST['id'] ?? 0);
        $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
        $result = profile_catalog_admin_delete_option($id);
        if ($result['ok']) {
            audit_log($adminId, 'profile_option_delete', 'profile_option', $id);
            $msg = 'Option deleted.';
            $removedProfiles = (int) ($result['removed_profiles'] ?? 0);
            $removedPrefs = (int) ($result['removed_prefs'] ?? 0);
            if ($removedProfiles > 0 || $removedPrefs > 0) {
                $msg .= ' Removed ' . $removedProfiles . ' profile choice(s) and ' . $removedPrefs . ' match preference(s).';
            }
            flash_set('success', $msg);
        } else {
            flash_set('error', $result['error'] ?? 'Could not delete option.');
        }
        redirect('admin/profile_fields.php?field=' . urlencode($fieldKey));
    } elseif ($action === 'toggle_option') {
        $id = (int) ($_POST['id'] ?? 0);
        $result = profile_catalog_admin_toggle_option($id);
        $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        if ($result['ok']) {
            audit_log($adminId, 'profile_option_toggle', 'profile_option', $id);
            if ($wantsJson) {
                json_response(['ok' => true, 'active' => $result['active'] ?? 0]);
            }
        } elseif ($wantsJson) {
            json_response(['ok' => false, 'error' => $result['error'] ?? 'Toggle failed'], 400);
        } else {
            flash_set('error', $result['error'] ?? 'Could not toggle option.');
        }
        redirect('admin/profile_fields.php?field=' . urlencode((string) ($_POST['field_key'] ?? '')));
    }
}

if ($catalogReady) {
    profile_catalog_seed_if_empty();
}

$manageField = trim((string) ($_GET['field'] ?? ''));
$editFieldKey = trim((string) ($_GET['edit'] ?? ''));
$editOptionId = (int) ($_GET['edit_option'] ?? 0);
$fields = $catalogReady ? profile_catalog_admin_fetch_fields() : [];
$manageFieldRow = ($manageField !== '' && $catalogReady) ? profile_catalog_admin_fetch_field($manageField) : null;
$options = ($manageFieldRow !== null) ? profile_catalog_admin_fetch_options($manageField) : [];
$fieldCount = $catalogReady ? (int) db()->query('SELECT COUNT(*) FROM profile_fields')->fetchColumn() : 0;

ob_start();
?>
<div class="card">
    <h1>Profile fields</h1>
    <?php require __DIR__ . '/_nav.php'; ?>

    <?php if (!$catalogReady): ?>
    <div class="alert alert-info">Run <code>migration_profile_catalog.sql</code> to enable admin profile catalog.</div>
    <?php elseif ($fieldCount === 0): ?>
    <div class="alert alert-info">
        No profile fields in catalog.
        <form method="post" style="margin-top:0.75rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="install_defaults">
            <button type="submit" class="btn btn-primary btn-sm">Install default catalog</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($catalogReady && $fieldCount > 0): ?>

    <div class="admin-help-banner">
        <?= profile_catalog_admin_fields_intro_html() ?>
        <p class="muted">Saving a field or option refreshes matching and compatibility suggestions. Open <a href="<?= e(APP_PATH) ?>/admin/profile_matching.php">Matching</a> to apply them.</p>
    </div>

    <?php if ($manageFieldRow === null): ?>
    <h2>Add field</h2>
    <form method="post" class="profile-admin-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_field">
        <div class="form-row">
            <div class="form-group">
                <label for="field_key">Field key</label>
                <input type="text" id="field_key" name="field_key" required maxlength="50" pattern="[a-z][a-z0-9_]*" placeholder="e.g. hobbies">
            </div>
            <div class="form-group">
                <label for="label">Label</label>
                <input type="text" id="label" name="label" required maxlength="100">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="field_type">Type</label>
                <select id="field_type" name="field_type">
                    <option value="enum">Enum (Me + match modes)</option>
                    <option value="chip">Chip (multi-select)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="tier">Tier</label>
                <select id="tier" name="tier">
                    <option value="core">Core</option>
                    <option value="advanced">Advanced</option>
                </select>
            </div>
            <div class="form-group">
                <label for="max_selections">Max selections (0 = unlimited)</label>
                <input type="number" id="max_selections" name="max_selections" value="0" min="0" max="20">
            </div>
            <div class="form-group">
                <label for="sort_order">Sort order</label>
                <input type="number" id="sort_order" name="sort_order" value="<?= count($fields) + 1 ?>">
            </div>
        </div>
        <div class="form-group">
            <label><input type="checkbox" name="allow_match_modes" value="1" checked> Allow match modes (No preference / Prefer / Essential / Prefer not / Deal breaker)</label>
        </div>
        <button type="submit" class="btn btn-primary">Add field</button>
    </form>

    <div class="section-divider">
        <h2>Fields</h2>
        <div class="table-scroll">
        <table class="data-table data-table--profile-fields">
            <thead>
                <tr>
                    <th>Key</th>
                    <th>Label</th>
                    <th>Type</th>
                    <th>Tier</th>
                    <th>Max</th>
                    <th>Options</th>
                    <th>Active</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($fields as $f): ?>
            <?php if ($editFieldKey === $f['field_key']): ?>
            <tr class="profile-field-row profile-field-row--edit">
                <td colspan="8">
                    <form method="post" class="profile-edit-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_field">
                        <input type="hidden" name="field_key" value="<?= e($f['field_key']) ?>">
                        <div class="profile-edit-grid">
                            <div class="form-group">
                                <label>Key</label>
                                <input type="text" value="<?= e($f['field_key']) ?>" disabled>
                            </div>
                            <div class="form-group">
                                <label>Label</label>
                                <input type="text" name="label" value="<?= e($f['label']) ?>" required maxlength="100">
                            </div>
                            <div class="form-group">
                                <label>Type</label>
                                <select name="field_type">
                                    <option value="enum"<?= ($f['field_type'] ?? '') === 'enum' ? ' selected' : '' ?>>Enum (Me + match modes)</option>
                                    <option value="chip"<?= ($f['field_type'] ?? '') === 'chip' ? ' selected' : '' ?>>Chip (multi-select)</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Tier</label>
                                <select name="tier">
                                    <option value="core"<?= $f['tier'] === 'core' ? ' selected' : '' ?>>Core</option>
                                    <option value="advanced"<?= $f['tier'] === 'advanced' ? ' selected' : '' ?>>Advanced</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Max selections</label>
                                <input type="number" name="max_selections" value="<?= (int) $f['max_selections'] ?>" min="0" max="20">
                            </div>
                            <div class="form-group">
                                <label>Sort order</label>
                                <input type="number" name="sort_order" value="<?= (int) $f['sort_order'] ?>">
                            </div>
                            <div class="form-group">
                                <label><input type="checkbox" name="active" value="1"<?= (int) $f['active'] ? ' checked' : '' ?>> Active</label>
                            </div>
                            <div class="form-group">
                                <label><input type="checkbox" name="allow_match_modes" value="1"<?= (int) $f['allow_match_modes'] ? ' checked' : '' ?>> Match modes</label>
                            </div>
                            <?php if (function_exists('profile_catalog_admin_render_field_rules_panel')) {
                                profile_catalog_admin_render_field_rules_panel((string) $f['field_key']);
                            } ?>
                            <div class="profile-edit-actions btn-row">
                                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                <a href="<?= e(APP_PATH) ?>/admin/profile_fields.php" class="btn btn-secondary btn-sm">Cancel</a>
                            </div>
                        </div>
                    </form>
                </td>
            </tr>
            <?php else: ?>
            <tr data-field-key="<?= e($f['field_key']) ?>">
                <td data-label="Key"><code><?= e($f['field_key']) ?></code></td>
                <td data-label="Label"><?= e($f['label']) ?></td>
                <td data-label="Type"><?= e($f['field_type']) ?></td>
                <td data-label="Tier"><?= e($f['tier']) ?></td>
                <td data-label="Max"><?= (int) $f['max_selections'] ?: '—' ?></td>
                <td data-label="Options"><?= (int) ($f['option_count'] ?? 0) ?></td>
                <td data-label="Active"><?= (int) $f['active'] ? 'Yes' : 'No' ?></td>
                <td data-label="Actions">
                    <div class="btn-row">
                        <a href="<?= e(APP_PATH) ?>/admin/profile_fields.php?field=<?= e(urlencode($f['field_key'])) ?>" class="btn btn-secondary btn-sm">Options</a>
                        <a href="<?= e(APP_PATH) ?>/admin/profile_fields.php?edit=<?= e(urlencode($f['field_key'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
                        <button type="button"
                            class="btn btn-sm profile-btn-toggle<?= (int) $f['active'] ? ' btn-success' : ' btn-warning' ?>"
                            data-profile-field-toggle
                            data-field-key="<?= e($f['field_key']) ?>"
                            data-active="<?= (int) $f['active'] ?>">
                            <?= (int) $f['active'] ? 'Hide' : 'Unhide' ?>
                        </button>
                        <?php if (!profile_catalog_admin_field_in_use($f['field_key'])): ?>
                        <form method="post" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_field">
                            <input type="hidden" name="field_key" value="<?= e($f['field_key']) ?>">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete field <?= e($f['field_key']) ?>?">Delete</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <?php else: ?>
    <p><a href="<?= e(APP_PATH) ?>/admin/profile_fields.php">← All fields</a></p>
    <h2>Options: <?= e($manageFieldRow['label']) ?> (<code><?= e($manageField) ?></code>)</h2>
    <?php
    $usableOptions = array_filter($options, static fn(array $o): bool => (int) ($o['active'] ?? 0) === 1);
    if ($usableOptions === []):
    ?>
    <div class="alert alert-warning">This field has no active options, so it will not appear on user profiles. Add at least one option below.</div>
    <?php elseif (($manageFieldRow['field_type'] ?? '') === 'enum' && count($usableOptions) === 1 && (int) ($usableOptions[array_key_first($usableOptions)]['is_sentinel'] ?? 0) === 1): ?>
    <div class="alert alert-info">Only <em>prefer not to say</em> is active. Add more options so members can choose meaningful values.</div>
    <?php endif; ?>

    <form method="post" class="profile-admin-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_option">
        <input type="hidden" name="field_key" value="<?= e($manageField) ?>">
        <div class="form-row">
            <div class="form-group">
                <label for="value_slug">Slug</label>
                <input type="text" id="value_slug" name="value_slug" required maxlength="50" pattern="[a-z][a-z0-9_]*">
            </div>
            <div class="form-group">
                <label for="opt_label">Label</label>
                <input type="text" id="opt_label" name="label" required maxlength="100">
            </div>
            <div class="form-group">
                <label for="opt_sort">Sort</label>
                <input type="number" id="opt_sort" name="sort_order" value="<?= count($options) + 1 ?>">
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Add option</button>
    </form>

    <details class="section-divider option-batch-import">
        <summary><strong>Batch import options</strong></summary>
        <form method="post" class="profile-admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="batch_create_options">
            <input type="hidden" name="field_key" value="<?= e($manageField) ?>">
            <div class="form-group">
                <label for="options_batch">One option per line</label>
                <textarea id="options_batch" name="options_batch" rows="8" placeholder="Non-smoker: none&#10;Social smoker&#10;Regular smoker: regular"></textarea>
            </div>
            <p class="admin-field-hint admin-field-hint--below">
                Use <code>Label</code> for an auto slug, or <code>Label: slug</code> when you need a specific slug
                (lowercase letters, numbers, underscores; must start with a letter).
                Blank lines and lines starting with <code>#</code> are ignored.
                Duplicate slugs in the database are skipped; auto slugs get a numeric suffix if needed.
            </p>
            <button type="submit" class="btn btn-primary btn-sm">Import options</button>
        </form>
    </details>

    <div class="section-divider">
        <div class="table-scroll">
        <table class="data-table data-table--profile-options">
            <thead>
                <tr>
                    <th>Slug</th>
                    <th>Label</th>
                    <th>Sort</th>
                    <th>Sentinel</th>
                    <th>Active</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($options as $opt): ?>
            <?php if ($editOptionId === (int) $opt['id']): ?>
            <tr>
                <td colspan="6">
                    <form method="post" class="profile-edit-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_option">
                        <input type="hidden" name="id" value="<?= (int) $opt['id'] ?>">
                        <input type="hidden" name="field_key" value="<?= e($manageField) ?>">
                        <div class="profile-edit-grid">
                            <div class="form-group">
                                <label>Slug</label>
                                <input type="text" value="<?= e($opt['value_slug']) ?>" disabled>
                            </div>
                            <div class="form-group">
                                <label>Label</label>
                                <input type="text" name="label" value="<?= e($opt['label']) ?>" required maxlength="100">
                            </div>
                            <div class="form-group">
                                <label>Sort</label>
                                <input type="number" name="sort_order" value="<?= (int) $opt['sort_order'] ?>">
                            </div>
                            <div class="form-group">
                                <?php if ((int) $opt['is_sentinel']): ?>
                                <input type="hidden" name="active" value="1">
                                <label><input type="checkbox" checked disabled> Active (required for prefer-not-to-say)</label>
                                <?php else: ?>
                                <label><input type="checkbox" name="active" value="1"<?= (int) $opt['active'] ? ' checked' : '' ?>> Active</label>
                                <?php endif; ?>
                            </div>
                            <?php if (function_exists('profile_catalog_admin_render_field_rules_panel')) {
                                profile_catalog_admin_render_field_rules_panel($manageField);
                            } ?>
                            <div class="profile-edit-actions btn-row">
                                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                <a href="<?= e(APP_PATH) ?>/admin/profile_fields.php?field=<?= e(urlencode($manageField)) ?>" class="btn btn-secondary btn-sm">Cancel</a>
                            </div>
                        </div>
                    </form>
                </td>
            </tr>
            <?php else: ?>
            <tr>
                <td data-label="Slug"><code><?= e($opt['value_slug']) ?></code></td>
                <td data-label="Label"><?= e($opt['label']) ?></td>
                <td data-label="Sort"><?= (int) $opt['sort_order'] ?></td>
                <td data-label="Sentinel"><?= (int) $opt['is_sentinel'] ? 'Yes' : 'No' ?></td>
                <td data-label="Active"><?= (int) $opt['active'] ? 'Yes' : 'No' ?></td>
                <td data-label="Actions">
                    <div class="btn-row">
                        <a href="<?= e(APP_PATH) ?>/admin/profile_fields.php?field=<?= e(urlencode($manageField)) ?>&edit_option=<?= (int) $opt['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
                        <?php if (!(int) $opt['is_sentinel']): ?>
                        <button type="button"
                            class="btn btn-sm profile-btn-toggle<?= (int) $opt['active'] ? ' btn-success' : ' btn-warning' ?>"
                            data-profile-option-toggle
                            data-option-id="<?= (int) $opt['id'] ?>"
                            data-field-key="<?= e($manageField) ?>"
                            data-active="<?= (int) $opt['active'] ?>">
                            <?= (int) $opt['active'] ? 'Hide' : 'Unhide' ?>
                        </button>
                        <?php
                        $deleteConfirm = profile_catalog_admin_option_delete_confirm_message(
                            $manageField,
                            (string) $opt['value_slug'],
                            (string) $opt['label']
                        );
                        $optInUse = profile_catalog_admin_option_in_use($manageField, (string) $opt['value_slug']);
                        ?>
                        <form method="post" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_option">
                            <input type="hidden" name="id" value="<?= (int) $opt['id'] ?>">
                            <input type="hidden" name="field_key" value="<?= e($manageField) ?>">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="<?= e($deleteConfirm) ?>"<?= $optInUse ? ' title="In use — confirm to delete and remove member data"' : '' ?>>Delete</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>
    <?php
    $ieSection = 'profile_fields';
    require __DIR__ . '/_import_export_panel.php';
    ?>
</div>
<?php
render_layout('Admin Profile Fields', ob_get_clean(), $admin);
