-- Profile v2: structured toggles, preferences, matching.
-- Run once on existing databases after deploying the app update.

ALTER TABLE users
    ADD COLUMN lat DECIMAL(9,6) NULL DEFAULT NULL AFTER suburb,
    ADD COLUMN lng DECIMAL(9,6) NULL DEFAULT NULL AFTER lat,
    ADD COLUMN relationship_intent ENUM('casual','dating','serious','unsure','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER looking_for,
    ADD COLUMN children_current ENUM('none','have_kids','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER relationship_intent,
    ADD COLUMN children_future ENUM('want','open','dont_want','unsure','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER children_current,
    ADD COLUMN smoking ENUM('none','social','regular','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER children_future,
    ADD COLUMN alcohol ENUM('none','social','regular','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER smoking,
    ADD COLUMN activity_level ENUM('low','moderate','high','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER alcohol,
    ADD COLUMN lifestyle_pattern ENUM('homebody','balanced','outgoing','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER activity_level,
    ADD COLUMN personality ENUM('introvert','ambivert','extrovert','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER lifestyle_pattern,
    ADD COLUMN education ENUM('high_school','trade','bachelor','postgrad','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER personality,
    ADD COLUMN occupation_category ENUM('office','trades','health','hospitality','student','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER education,
    ADD COLUMN religion ENUM('none','christian','muslim','hindu','buddhist','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER occupation_category,
    ADD COLUMN politics ENUM('apolitical','moderate','progressive','conservative','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER religion,
    ADD COLUMN diet ENUM('omnivore','vegetarian','vegan','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER politics,
    ADD COLUMN pets ENUM('none','dog','cat','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER diet,
    ADD COLUMN communication_style ENUM('text_first','call_ok','in_person','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER pets,
    ADD COLUMN transport ENUM('car','public','bike','walk','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say' AFTER communication_style,
    ADD COLUMN profile_tier TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER transport,
    ADD COLUMN pref_age_min TINYINT UNSIGNED NOT NULL DEFAULT 18 AFTER profile_tier,
    ADD COLUMN pref_age_max TINYINT UNSIGNED NOT NULL DEFAULT 99 AFTER pref_age_min,
    ADD COLUMN pref_distance_km SMALLINT UNSIGNED NOT NULL DEFAULT 50 AFTER pref_age_max;

CREATE TABLE IF NOT EXISTS user_profile_values (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(40) NOT NULL,
    value_slug VARCHAR(40) NOT NULL,
    PRIMARY KEY (user_id, field_key, value_slug),
    INDEX idx_field_value (field_key, value_slug),
    CONSTRAINT fk_profile_values_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_match_preferences (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(40) NOT NULL,
    mode ENUM('required','preferred','ignore') NOT NULL DEFAULT 'ignore',
    target_enum VARCHAR(40) NULL DEFAULT NULL,
    target_min TINYINT UNSIGNED NULL DEFAULT NULL,
    target_max TINYINT UNSIGNED NULL DEFAULT NULL,
    target_distance_km SMALLINT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (user_id, field_key),
    CONSTRAINT fk_match_prefs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_directory_match ON users (deleted_at, last_active, gender, lat, lng);
CREATE INDEX idx_profile_tier ON users (profile_tier, last_active);

-- Mark existing users with a suburb as profile-complete (they registered before profile_tier existed).
UPDATE users SET profile_tier = 1 WHERE deleted_at IS NULL AND suburb != '' AND profile_tier = 0;
