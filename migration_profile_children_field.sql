-- Merge Children (now) + Children (future) into single Children field. Run once; backup first.

INSERT INTO profile_fields (field_key, label, field_type, tier, sort_order, active, max_selections, allow_match_modes)
SELECT 'children', 'Children', 'enum', 'core', 1, 1, 0, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM profile_fields WHERE field_key = 'children');

INSERT IGNORE INTO profile_field_options (field_key, value_slug, label, sort_order, active, is_sentinel) VALUES
('children', 'none', 'No children', 1, 1, 0),
('children', 'have_kids', 'Have children', 2, 1, 0),
('children', 'want', 'Want children', 3, 1, 0),
('children', 'open', 'Open to children', 4, 1, 0),
('children', 'dont_want', 'Don''t want children', 5, 1, 0),
('children', 'unsure', 'Unsure', 6, 1, 0),
('children', 'prefer_not_say', 'Prefer not to say', 7, 1, 1);

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT user_id, 'children', 'have_kids'
FROM user_profile_values
WHERE field_key = 'children_current' AND value_slug = 'have_kids';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT fut.user_id, 'children', fut.value_slug
FROM user_profile_values fut
WHERE fut.field_key = 'children_future'
  AND fut.value_slug NOT IN ('prefer_not_say')
  AND NOT EXISTS (
      SELECT 1 FROM user_profile_values hk
      WHERE hk.user_id = fut.user_id AND hk.field_key = 'children' AND hk.value_slug = 'have_kids'
  );

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT cur.user_id, 'children', 'none'
FROM user_profile_values cur
WHERE cur.field_key = 'children_current' AND cur.value_slug = 'none'
  AND NOT EXISTS (
      SELECT 1 FROM user_profile_values c
      WHERE c.user_id = cur.user_id AND c.field_key = 'children'
  );

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT cur.user_id, 'children', 'prefer_not_say'
FROM user_profile_values cur
WHERE cur.field_key = 'children_current' AND cur.value_slug = 'prefer_not_say'
  AND NOT EXISTS (
      SELECT 1 FROM user_profile_values fut
      WHERE fut.user_id = cur.user_id AND fut.field_key = 'children_future'
        AND fut.value_slug NOT IN ('prefer_not_say')
  )
  AND NOT EXISTS (
      SELECT 1 FROM user_profile_values c
      WHERE c.user_id = cur.user_id AND c.field_key = 'children'
  );

-- Merge match option prefs (same user + slug on both legacy fields → one row; strongest mode wins).
INSERT INTO user_match_option_prefs (user_id, field_key, value_slug, mode)
SELECT p.user_id, 'children', p.value_slug,
    ELT(
        MAX(FIELD(p.mode, 'ignore', 'prefer', 'prefer_not', 'hard', 'never')),
        'ignore', 'prefer', 'prefer_not', 'hard', 'never'
    )
FROM user_match_option_prefs p
WHERE p.field_key IN ('children_current', 'children_future')
GROUP BY p.user_id, p.value_slug
ON DUPLICATE KEY UPDATE mode = ELT(
    GREATEST(
        FIELD(mode, 'ignore', 'prefer', 'prefer_not', 'hard', 'never'),
        FIELD(VALUES(mode), 'ignore', 'prefer', 'prefer_not', 'hard', 'never')
    ),
    'ignore', 'prefer', 'prefer_not', 'hard', 'never'
);

DELETE FROM user_match_option_prefs
WHERE field_key IN ('children_current', 'children_future');

DELETE fut FROM user_match_preferences fut
INNER JOIN user_match_preferences cur
    ON cur.user_id = fut.user_id AND cur.field_key = 'children_current'
WHERE fut.field_key = 'children_future';

UPDATE user_match_preferences
SET field_key = 'children'
WHERE field_key IN ('children_current', 'children_future');

DELETE FROM user_profile_values WHERE field_key IN ('children_current', 'children_future');

UPDATE profile_fields SET active = 0 WHERE field_key IN ('children_current', 'children_future');

UPDATE profile_fields SET sort_order = 2 WHERE field_key = 'smoking';
UPDATE profile_fields SET sort_order = 3 WHERE field_key = 'alcohol';
UPDATE profile_fields SET sort_order = 4 WHERE field_key = 'activity_level';
UPDATE profile_fields SET sort_order = 5 WHERE field_key = 'lifestyle_pattern';
UPDATE profile_fields SET sort_order = 6 WHERE field_key = 'personality';

INSERT INTO profile_compat_rules (field_key, rule_type, config_json, priority)
SELECT 'children', 'exact', '{"match_score":1,"mismatch_score":0.4,"sentinel_score":0.5}', 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM profile_compat_rules WHERE field_key = 'children');

DELETE FROM profile_compat_rules WHERE field_key IN ('children_current', 'children_future');

UPDATE profile_hard_rules
SET rule_key = 'children_conflict',
    label = 'Children: want vs don''t want',
    config_json = '{"type":"field_pair_conflict","field":"children","pairs":[["dont_want","want"]]}'
WHERE rule_key = 'children_future_conflict';

INSERT INTO profile_hard_rules (rule_key, label, active, config_json)
SELECT 'children_conflict', 'Children: want vs don''t want', 1,
       '{"type":"field_pair_conflict","field":"children","pairs":[["dont_want","want"]]}'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM profile_hard_rules WHERE rule_key IN ('children_conflict', 'children_future_conflict'));

DELETE FROM profile_hard_rules WHERE rule_key = 'children_future_conflict';
