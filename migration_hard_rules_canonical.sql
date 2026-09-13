-- Optional one-time sync: copy active hide rows from profile_matching_rules into profile_hard_rules
-- when a live DB diverged before the simple-matching redesign.
-- Safe to skip if profile_hard_rules is already seeded (no rows inserted).
--
-- phpMyAdmin: run each statement below separately (select one block, then Go).

-- Statement 1: built-in hide rules (gender, age, distance, Essential, Never)
INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT
    IF(m.rule_key = 'age', 'age_range', m.rule_key),
    m.label,
    m.active,
    JSON_OBJECT('type', IF(m.rule_type = 'age', 'age_range', m.rule_type))
FROM profile_matching_rules AS m
LEFT JOIN profile_hard_rules AS h
    ON h.rule_key = IF(m.rule_key = 'age', 'age_range', m.rule_key)
WHERE m.active = 1
  AND m.hide_mode = 'type_default'
  AND m.rule_type IN ('gender_looking_for', 'age_range', 'age', 'distance', 'user_never', 'user_essential')
  AND h.rule_key IS NULL;

-- Statement 2: field clash rules (conflict pairs)
INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT
    m.rule_key,
    m.label,
    m.active,
    JSON_SET(m.hide_config, '$.type', 'field_pair_conflict')
FROM profile_matching_rules AS m
LEFT JOIN profile_hard_rules AS h ON h.rule_key = m.rule_key
WHERE m.active = 1
  AND m.hide_mode = 'conflict_pairs'
  AND JSON_EXTRACT(m.hide_config, '$.field') IS NOT NULL
  AND JSON_LENGTH(JSON_EXTRACT(m.hide_config, '$.pairs')) > 0
  AND h.rule_key IS NULL;
