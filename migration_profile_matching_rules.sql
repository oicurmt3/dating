-- Unified matching rules (score, hide, or both).
-- Run after migration_profile_catalog.sql. Safe to re-run.
-- Run each statement separately in phpMyAdmin if a multi-statement import fails.

CREATE TABLE IF NOT EXISTS profile_matching_rules (
    rule_key VARCHAR(50) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    rule_type VARCHAR(40) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    weight DECIMAL(4,3) NOT NULL DEFAULT 0.000,
    field_keys JSON NOT NULL,
    score_config JSON NOT NULL,
    hide_mode ENUM('none', 'type_default', 'conflict_pairs') NOT NULL DEFAULT 'none',
    hide_config JSON NOT NULL,
    INDEX idx_active_sort (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO profile_matching_rules
    (rule_key, label, rule_type, sort_order, active, weight, field_keys, score_config, hide_mode, hide_config)
SELECT
    c.component_key,
    c.label,
    CASE
        WHEN c.component_key = 'age' THEN 'age'
        WHEN c.component_key = 'match_prefer_overlap' THEN 'match_prefer_overlap'
        WHEN c.component_key = 'interests' THEN 'interests'
        ELSE 'field_score'
    END,
    c.sort_order,
    c.active,
    c.weight,
    c.field_keys,
    '{}',
    'none',
    '{}'
FROM profile_score_components c
ON DUPLICATE KEY UPDATE label = profile_matching_rules.label;

INSERT INTO profile_matching_rules
    (rule_key, label, rule_type, sort_order, active, weight, field_keys, score_config, hide_mode, hide_config)
SELECT
    h.rule_key,
    h.label,
    CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(h.config_json, '$.type')) IN (
            'gender_looking_for', 'distance', 'user_never', 'user_essential', 'field_pair_conflict'
        ) THEN JSON_UNQUOTE(JSON_EXTRACT(h.config_json, '$.type'))
        ELSE 'field_pair_conflict'
    END,
    200,
    h.active,
    0.000,
    '[]',
    '{}',
    CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(h.config_json, '$.type')) = 'field_pair_conflict'
            OR JSON_EXTRACT(h.config_json, '$.pairs') IS NOT NULL
        THEN 'conflict_pairs'
        ELSE 'type_default'
    END,
    CASE
        WHEN JSON_EXTRACT(h.config_json, '$.pairs') IS NOT NULL THEN JSON_OBJECT(
            'field', JSON_UNQUOTE(JSON_EXTRACT(h.config_json, '$.field')),
            'pairs', JSON_EXTRACT(h.config_json, '$.pairs')
        )
        ELSE '{}'
    END
FROM profile_hard_rules h
ON DUPLICATE KEY UPDATE label = profile_matching_rules.label;
