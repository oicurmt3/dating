-- Admin-editable profile field catalog and matching config.
-- Run once on live. Backup first.

CREATE TABLE IF NOT EXISTS profile_fields (
    field_key VARCHAR(50) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    field_type ENUM('enum', 'chip') NOT NULL DEFAULT 'enum',
    tier ENUM('core', 'advanced') NOT NULL DEFAULT 'core',
    sort_order INT NOT NULL DEFAULT 0,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    max_selections TINYINT UNSIGNED NOT NULL DEFAULT 0,
    allow_match_modes TINYINT UNSIGNED NOT NULL DEFAULT 1,
    INDEX idx_active_sort (active, tier, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_field_options (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    field_key VARCHAR(50) NOT NULL,
    value_slug VARCHAR(50) NOT NULL,
    label VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    is_sentinel TINYINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uk_field_slug (field_key, value_slug),
    INDEX idx_field_active (field_key, active, sort_order),
    CONSTRAINT fk_pfo_field FOREIGN KEY (field_key) REFERENCES profile_fields(field_key) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_score_components (
    component_key VARCHAR(50) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    weight DECIMAL(4,3) NOT NULL DEFAULT 0.000,
    sort_order INT NOT NULL DEFAULT 0,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    field_keys JSON NOT NULL,
    INDEX idx_active_sort (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_compat_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    field_key VARCHAR(50) NOT NULL,
    rule_type ENUM('exact', 'personality_matrix', 'behaviour_ordinal', 'default_mismatch') NOT NULL DEFAULT 'exact',
    config_json JSON NOT NULL,
    priority INT NOT NULL DEFAULT 0,
    UNIQUE KEY uk_field_rule (field_key),
    CONSTRAINT fk_pcr_field FOREIGN KEY (field_key) REFERENCES profile_fields(field_key) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_hard_rules (
    rule_key VARCHAR(50) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    config_json JSON NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
