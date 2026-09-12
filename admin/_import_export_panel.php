<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_import_export.php';

$ieSection = $ieSection ?? 'all';
if (!admin_ie_section_valid($ieSection)) {
    $ieSection = 'all';
}
$ieTitle = $ieTitle ?? ('Import / export — ' . admin_ie_section_label($ieSection));
$ieHint = $ieHint ?? admin_ie_section_hint($ieSection);
$ieExportUrl = APP_PATH . '/admin/import_export.php?section=' . rawurlencode($ieSection);
?>
<div class="section-divider import-export-panel" id="import-export">
    <h2><?= e($ieTitle) ?></h2>
    <p class="admin-field-hint"><?= e($ieHint) ?></p>
    <div class="import-export-actions">
        <a href="<?= e($ieExportUrl) ?>" class="btn btn-secondary">Export JSON</a>
        <form method="post" action="<?= e(APP_PATH) ?>/admin/import_export.php" enctype="multipart/form-data" class="import-export-form">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="<?= e($ieSection) ?>">
            <label class="import-export-file">
                <span class="sr-only">JSON file</span>
                <input type="file" name="import_file" accept="application/json,.json" required>
            </label>
            <label class="import-export-confirm">
                <input type="checkbox" name="confirm_import" value="1" required>
                I understand this will change live data
            </label>
            <button type="submit" class="btn btn-primary" data-confirm="Import this file into <?= e(admin_ie_section_label($ieSection)) ?>?">Import JSON</button>
        </form>
    </div>
</div>
