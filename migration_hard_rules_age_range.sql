-- Add age range as a built-in hard rule (existing installs).
-- Safe to re-run: insert-if-missing only.

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'age_range', 'Within age range', 1, '{"type":"age_range"}'
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key = 'age_range');
