-- Profile v3: per-option self toggles + tri-state match prefs.
-- Run once on existing databases after deploying the app update.
-- Backup first (Admin → Download backup).

CREATE TABLE IF NOT EXISTS user_match_option_prefs (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(50) NOT NULL,
    value_slug VARCHAR(50) NOT NULL,
    mode ENUM('hard','prefer','ignore') NOT NULL DEFAULT 'ignore',
    PRIMARY KEY (user_id, field_key, value_slug),
    INDEX idx_match_option_field (field_key, value_slug),
    CONSTRAINT fk_match_option_prefs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Copy ENUM columns into user_profile_values (skip prefer_not_say).
INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'children_current', children_current FROM users
WHERE deleted_at IS NULL AND children_current != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'children_future', children_future FROM users
WHERE deleted_at IS NULL AND children_future != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'smoking', smoking FROM users
WHERE deleted_at IS NULL AND smoking != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'alcohol', alcohol FROM users
WHERE deleted_at IS NULL AND alcohol != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'activity_level', activity_level FROM users
WHERE deleted_at IS NULL AND activity_level != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'lifestyle_pattern', lifestyle_pattern FROM users
WHERE deleted_at IS NULL AND lifestyle_pattern != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'personality', personality FROM users
WHERE deleted_at IS NULL AND personality != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'education', education FROM users
WHERE deleted_at IS NULL AND education != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'occupation_category', occupation_category FROM users
WHERE deleted_at IS NULL AND occupation_category != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'religion', religion FROM users
WHERE deleted_at IS NULL AND religion != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'politics', politics FROM users
WHERE deleted_at IS NULL AND politics != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'diet', diet FROM users
WHERE deleted_at IS NULL AND diet != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'pets', pets FROM users
WHERE deleted_at IS NULL AND pets != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'communication_style', communication_style FROM users
WHERE deleted_at IS NULL AND communication_style != 'prefer_not_say';

INSERT IGNORE INTO user_profile_values (user_id, field_key, value_slug)
SELECT id, 'transport', transport FROM users
WHERE deleted_at IS NULL AND transport != 'prefer_not_say';

-- Migrate field-level match prefs with a target to per-option rows.
INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode)
SELECT user_id, field_key, target_enum,
    CASE mode WHEN 'required' THEN 'hard' WHEN 'preferred' THEN 'prefer' ELSE 'ignore' END
FROM user_match_preferences
WHERE field_key NOT IN ('age_range', 'distance', 'relationship_intent')
  AND target_enum IS NOT NULL
  AND target_enum != ''
  AND mode IN ('required', 'preferred');

-- Migrate dealbreakers chip group to hard match prefs.
INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode)
SELECT user_id, 'smoking', 'none', 'hard'
FROM user_profile_values
WHERE field_key = 'dealbreakers' AND value_slug = 'smoking';

INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode)
SELECT user_id, 'alcohol', 'none', 'hard'
FROM user_profile_values
WHERE field_key = 'dealbreakers' AND value_slug = 'heavy_drinking';

INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode)
SELECT user_id, 'children_future', 'dont_want', 'hard'
FROM user_profile_values
WHERE field_key = 'dealbreakers' AND value_slug = 'no_kids';

INSERT IGNORE INTO user_match_option_prefs (user_id, field_key, value_slug, mode)
SELECT user_id, 'children_future', 'want', 'hard'
FROM user_profile_values
WHERE field_key = 'dealbreakers' AND value_slug = 'wants_kids';

-- Remove deprecated chip groups.
DELETE FROM user_profile_values WHERE field_key IN ('core_values', 'dealbreakers');

-- Remove enum field rows from legacy match prefs table (age/distance kept).
DELETE FROM user_match_preferences
WHERE field_key NOT IN ('age_range', 'distance');
