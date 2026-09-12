<?php
declare(strict_types=1);

/** @return list<string> */
function ai_feature_setting_keys(): array
{
    return ['ai_profile_summary', 'ai_field_suggestions'];
}

function app_settings_table_exists(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $exists = db_table_columns('app_settings') !== [];
    } catch (Throwable $e) {
        $exists = false;
    }
    return $exists;
}

function ai_settings_clear_cache(): void
{
    unset($GLOBALS['ai_settings_cache']);
}

function ai_feature_enabled(string $key): bool
{
    if (!in_array($key, ai_feature_setting_keys(), true)) {
        return false;
    }
    if (!app_settings_table_exists()) {
        return true;
    }
    if (!isset($GLOBALS['ai_settings_cache']) || !is_array($GLOBALS['ai_settings_cache'])) {
        $GLOBALS['ai_settings_cache'] = [];
        $stmt = db()->query('SELECT setting_key, setting_value FROM app_settings');
        while ($row = $stmt->fetch()) {
            if (!is_array($row)) {
                continue;
            }
            $GLOBALS['ai_settings_cache'][(string) $row['setting_key']] = (int) $row['setting_value'] === 1;
        }
    }
    return (bool) ($GLOBALS['ai_settings_cache'][$key] ?? true);
}

function ai_profile_summary_enabled(): bool
{
    return ai_feature_enabled('ai_profile_summary');
}

function ai_field_suggestions_enabled(): bool
{
    return ai_feature_enabled('ai_field_suggestions');
}

/** @return array{ai_profile_summary:bool,ai_field_suggestions:bool} */
function ai_settings_all(): array
{
    return [
        'ai_profile_summary' => ai_profile_summary_enabled(),
        'ai_field_suggestions' => ai_field_suggestions_enabled(),
    ];
}

/** @param array<string,mixed> $settings */
function ai_settings_update(array $settings): array
{
    if (!app_settings_table_exists()) {
        return ['ok' => false, 'error' => 'Run migration_ai_settings.sql first.'];
    }
    $stmt = db()->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach (ai_feature_setting_keys() as $key) {
        $enabled = !empty($settings[$key]);
        $stmt->execute([$key, $enabled ? 1 : 0]);
    }
    ai_settings_clear_cache();
    return ['ok' => true];
}
