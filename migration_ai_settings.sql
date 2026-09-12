-- Per-feature AI toggles (DeepSeek calls). Run once on live. Safe to re-run.
-- Requires DEEPSEEK_API_KEY in config.local.php; when off, features use PHP/heuristic fallbacks.

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(50) NOT NULL PRIMARY KEY,
    setting_value TINYINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (setting_key, setting_value) VALUES
    ('ai_profile_summary', 1),
    ('ai_field_suggestions', 1)
ON DUPLICATE KEY UPDATE setting_value = setting_value;
