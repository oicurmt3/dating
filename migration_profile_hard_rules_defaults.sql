-- Seed default hard filter rules (all admin-editable; nothing hard-coded in PHP).
-- Safe to re-run: insert-if-missing only (no duplicate-key warnings).

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'gender_looking_for', 'Gender & looking-for must match', 1, '{"type":"gender_looking_for"}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'gender_looking_for');

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'age_range', 'Within age range', 1, '{"type":"age_range"}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'age_range');

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'distance_max', 'Within max distance', 1, '{"type":"distance"}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'distance_max');

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'user_never', 'Hide Deal breaker traits', 1, '{"type":"user_never"}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'user_never');

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'user_essential', 'Require Essential traits', 1, '{"type":"user_essential"}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'user_essential');

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'children_future_conflict', 'Children future: want vs don''t want', 1,
  '{"type":"field_pair_conflict","field":"children_future","pairs":[["dont_want","want"]]}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'children_future_conflict');

-- Normalise legacy children rule config (idempotent).
UPDATE profile_hard_rules
SET label = 'Children future: want vs don''t want',
    config_json = '{"type":"field_pair_conflict","field":"children_future","pairs":[["dont_want","want"]]}'
WHERE rule_key = 'children_future_conflict';
