-- Global on/off for Match % and profile matching (Directory scoring, hard filters, Best match sort).
-- Run once on live. Safe to re-run.

CREATE TABLE IF NOT EXISTS profile_matching_settings (
    setting_key VARCHAR(50) NOT NULL PRIMARY KEY,
    setting_value TINYINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO profile_matching_settings (setting_key, setting_value)
VALUES ('matching_enabled', 1)
ON DUPLICATE KEY UPDATE setting_value = setting_value;
