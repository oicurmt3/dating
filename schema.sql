-- Secure Dating WebApp Schema (MySQL 8.0+)
-- WARNING: Fresh install ONLY. DROP TABLE deletes all users and data.
-- On a live database use migration_*.sql files instead. Back up first (Admin → Download backup).
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS profile_field_options;
DROP TABLE IF EXISTS profile_compat_rules;
DROP TABLE IF EXISTS profile_matching_rules;
DROP TABLE IF EXISTS profile_hard_rules;
DROP TABLE IF EXISTS profile_score_components;
DROP TABLE IF EXISTS profile_fields;
DROP TABLE IF EXISTS profile_match_summaries;
DROP TABLE IF EXISTS user_card_profile_fields;
DROP TABLE IF EXISTS user_match_option_prefs;
DROP TABLE IF EXISTS user_match_preferences;
DROP TABLE IF EXISTS user_profile_values;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS rate_limits;
DROP TABLE IF EXISTS reports;
DROP TABLE IF EXISTS blocks;
DROP TABLE IF EXISTS messenger_swap_entries;
DROP TABLE IF EXISTS messenger_swaps;
DROP TABLE IF EXISTS matches;
DROP TABLE IF EXISTS match_requests;
DROP TABLE IF EXISTS user_identities;
DROP TABLE IF EXISTS user_totp;
DROP TABLE IF EXISTS invitation_codes;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(16) NULL DEFAULT NULL,
    password_hash VARCHAR(255) NULL DEFAULT NULL,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    login_totp_required TINYINT UNSIGNED NOT NULL DEFAULT 0,
    age TINYINT UNSIGNED NOT NULL,
    suburb VARCHAR(100) NOT NULL DEFAULT '',
    lat DECIMAL(9,6) NULL DEFAULT NULL,
    lng DECIMAL(9,6) NULL DEFAULT NULL,
    interests TEXT NOT NULL,
    gender ENUM('male', 'female') NOT NULL,
    looking_for ENUM('male', 'female', 'any') NOT NULL,
    relationship_intent ENUM('casual','dating','serious','unsure','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    children_current ENUM('none','have_kids','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    children_future ENUM('want','open','dont_want','unsure','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    smoking ENUM('none','social','regular','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    alcohol ENUM('none','social','regular','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    activity_level ENUM('low','moderate','high','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    lifestyle_pattern ENUM('homebody','balanced','outgoing','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    personality ENUM('introvert','ambivert','extrovert','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    education ENUM('high_school','trade','bachelor','postgrad','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    occupation_category ENUM('office','trades','health','hospitality','student','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    religion ENUM('none','christian','muslim','hindu','buddhist','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    politics ENUM('apolitical','moderate','progressive','conservative','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    diet ENUM('omnivore','vegetarian','vegan','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    pets ENUM('none','dog','cat','other','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    communication_style ENUM('text_first','call_ok','in_person','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    transport ENUM('car','public','bike','walk','prefer_not_say') NOT NULL DEFAULT 'prefer_not_say',
    profile_tier TINYINT UNSIGNED NOT NULL DEFAULT 0,
    pref_age_min TINYINT UNSIGNED NOT NULL DEFAULT 18,
    pref_age_max TINYINT UNSIGNED NOT NULL DEFAULT 99,
    pref_distance_km SMALLINT UNSIGNED NOT NULL DEFAULT 50,
    profile_summary VARCHAR(500) NULL DEFAULT NULL,
    profile_summary_hash CHAR(64) NULL DEFAULT NULL,
    profile_summary_at DATETIME NULL DEFAULT NULL,
    profile_card_mode ENUM('ai', 'manual') NOT NULL DEFAULT 'ai',
    is_admin TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_active DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    activity_ack_at DATETIME NULL DEFAULT NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uk_username (username),
    INDEX idx_last_active (last_active),
    INDEX idx_directory (deleted_at, last_active),
    INDEX idx_directory_match (deleted_at, last_active, gender, lat, lng),
    INDEX idx_profile_tier (profile_tier, last_active),
    CONSTRAINT chk_age CHECK (age >= 18)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_profile_values (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(40) NOT NULL,
    value_slug VARCHAR(40) NOT NULL,
    PRIMARY KEY (user_id, field_key, value_slug),
    INDEX idx_field_value (field_key, value_slug),
    CONSTRAINT fk_profile_values_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_card_profile_fields (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(50) NOT NULL,
    PRIMARY KEY (user_id, field_key),
    INDEX idx_field_key (field_key),
    CONSTRAINT fk_card_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_match_preferences (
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

CREATE TABLE user_match_option_prefs (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(50) NOT NULL,
    value_slug VARCHAR(50) NOT NULL,
    mode ENUM('hard','prefer','prefer_not','ignore','never') NOT NULL DEFAULT 'ignore',
    PRIMARY KEY (user_id, field_key, value_slug),
    INDEX idx_match_option_field (field_key, value_slug),
    CONSTRAINT fk_match_option_prefs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profile_match_summaries (
    viewer_id INT UNSIGNED NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    content_hash CHAR(64) NOT NULL,
    summary VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (viewer_id, target_id),
    INDEX idx_target (target_id),
    CONSTRAINT fk_pms_viewer FOREIGN KEY (viewer_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pms_target FOREIGN KEY (target_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profile_fields (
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

CREATE TABLE profile_field_options (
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

CREATE TABLE profile_score_components (
    component_key VARCHAR(50) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    weight DECIMAL(4,3) NOT NULL DEFAULT 0.000,
    sort_order INT NOT NULL DEFAULT 0,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    field_keys JSON NOT NULL,
    INDEX idx_active_sort (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profile_compat_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    field_key VARCHAR(50) NOT NULL,
    rule_type ENUM('exact', 'personality_matrix', 'behaviour_ordinal', 'default_mismatch') NOT NULL DEFAULT 'exact',
    config_json JSON NOT NULL,
    priority INT NOT NULL DEFAULT 0,
    UNIQUE KEY uk_field_rule (field_key),
    CONSTRAINT fk_pcr_field FOREIGN KEY (field_key) REFERENCES profile_fields(field_key) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profile_hard_rules (
    rule_key VARCHAR(50) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    config_json JSON NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profile_matching_rules (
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

CREATE TABLE user_totp (
    user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    secret_encrypted VARBINARY(255) NOT NULL,
    secret_iv VARBINARY(12) NOT NULL,
    secret_tag VARBINARY(16) NOT NULL,
    enabled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_totp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_identities (
    id CHAR(36) NOT NULL PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    provider ENUM('google', 'facebook', 'passkey') NOT NULL,
    provider_user_id VARCHAR(255) NULL DEFAULT NULL,
    credential_id VARBINARY(255) NULL DEFAULT NULL,
    public_key_pem TEXT NULL,
    sign_count INT UNSIGNED NOT NULL DEFAULT 0,
    transports_json JSON NULL,
    metadata_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uq_identity_provider_user (provider, provider_user_id),
    UNIQUE KEY uq_identity_credential (credential_id),
    KEY idx_identity_user (user_id),
    CONSTRAINT fk_identity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE match_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_id INT UNSIGNED NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'accepted', 'declined') NOT NULL DEFAULT 'pending',
    declined_until DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_request_pair (requester_id, target_id),
    INDEX idx_target_status (target_id, status),
    CONSTRAINT fk_request_requester FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_request_target FOREIGN KEY (target_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE match_request_swap_entries (
    match_request_id INT UNSIGNED NOT NULL,
    platform ENUM('whatsapp','signal') NOT NULL,
    value_encrypted VARBINARY(512) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (match_request_id, platform),
    CONSTRAINT fk_mrs_entry_request FOREIGN KEY (match_request_id) REFERENCES match_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE match_unmatch_username_retention (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    viewer_user_id INT UNSIGNED NOT NULL,
    unmatcher_user_id INT UNSIGNED NOT NULL,
    unmatcher_username VARCHAR(16) NOT NULL,
    visible_until DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_unmatch_viewer_until (viewer_user_id, visible_until),
    CONSTRAINT fk_unmatch_viewer FOREIGN KEY (viewer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_unmatch_unmatcher FOREIGN KEY (unmatcher_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE match_unmatch_username_retention_entries (
    retention_id INT UNSIGNED NOT NULL,
    platform ENUM('whatsapp','signal') NOT NULL,
    value_encrypted VARBINARY(512) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    PRIMARY KEY (retention_id, platform),
    CONSTRAINT fk_unmatch_entry_retention FOREIGN KEY (retention_id) REFERENCES match_unmatch_username_retention(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE matches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_a_id INT UNSIGNED NOT NULL,
    user_b_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_match_pair (user_a_id, user_b_id),
    CONSTRAINT fk_match_a FOREIGN KEY (user_a_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_match_b FOREIGN KEY (user_b_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messenger_swaps (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    match_id INT UNSIGNED NOT NULL,
    status ENUM('pending','active','declined','cancelled','expired') NOT NULL DEFAULT 'pending',
    requested_by INT UNSIGNED NOT NULL,
    accepted_at DATETIME NULL DEFAULT NULL,
    visible_until DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_swap_match (match_id),
    INDEX idx_swap_status (status, created_at),
    CONSTRAINT fk_swap_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
    CONSTRAINT fk_swap_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messenger_swap_entries (
    swap_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    platform ENUM('whatsapp','signal') NOT NULL,
    value_encrypted VARBINARY(512) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (swap_id, user_id, platform),
    CONSTRAINT fk_entry_swap FOREIGN KEY (swap_id) REFERENCES messenger_swaps(id) ON DELETE CASCADE,
    CONSTRAINT fk_entry_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messenger_swap_entry_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    swap_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    platform ENUM('whatsapp','signal') NOT NULL,
    value_encrypted VARBINARY(512) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    superseded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_swap_history_partner (swap_id, user_id, superseded_at),
    CONSTRAINT fk_swap_hist_swap FOREIGN KEY (swap_id) REFERENCES messenger_swaps(id) ON DELETE CASCADE,
    CONSTRAINT fk_swap_hist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messenger_swap_viewer_reveals (
    swap_id INT UNSIGNED NOT NULL,
    viewer_user_id INT UNSIGNED NOT NULL,
    first_revealed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (swap_id, viewer_user_id),
    CONSTRAINT fk_swap_viewer_reveal_swap FOREIGN KEY (swap_id) REFERENCES messenger_swaps(id) ON DELETE CASCADE,
    CONSTRAINT fk_swap_viewer_reveal_user FOREIGN KEY (viewer_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_messenger_handles (
    user_id INT UNSIGNED NOT NULL,
    platform ENUM('whatsapp','signal') NOT NULL,
    value_encrypted VARBINARY(512) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, platform),
    CONSTRAINT fk_umh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS user_dating_profiles;
DROP TABLE IF EXISTS dating_sites;

CREATE TABLE dating_sites (
    slug VARCHAR(32) NOT NULL PRIMARY KEY,
    label VARCHAR(80) NOT NULL,
    hosts TEXT NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_dating_profiles (
    user_id INT UNSIGNED NOT NULL,
    site_slug VARCHAR(32) NOT NULL,
    value_encrypted VARBINARY(1024) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, site_slug),
    CONSTRAINT fk_udp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_udp_site FOREIGN KEY (site_slug) REFERENCES dating_sites(slug) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO dating_sites (slug, label, hosts, enabled, sort_order) VALUES
('pof', 'Plenty of Fish', 'pof.com\nwww.pof.com', 1, 10),
('match', 'Match', 'match.com\nwww.match.com', 1, 20),
('zoosk', 'Zoosk', 'zoosk.com\nwww.zoosk.com', 1, 30),
('tinder', 'Tinder', 'tinder.com\nwww.tinder.com', 1, 40),
('bumble', 'Bumble', 'bumble.com\nwww.bumble.com', 1, 50),
('okcupid', 'OkCupid', 'okcupid.com\nwww.okcupid.com', 1, 60),
('redhotpie', 'RedHotPie', 'redhotpie.com\nwww.redhotpie.com', 1, 70);

CREATE TABLE blocks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blocker_id INT UNSIGNED NOT NULL,
    blocked_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_block_pair (blocker_id, blocked_id),
    CONSTRAINT fk_block_blocker FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_block_blocked FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_id INT UNSIGNED NOT NULL,
    reported_id INT UNSIGNED NOT NULL,
    match_id INT UNSIGNED NULL DEFAULT NULL,
    reason ENUM('harassment', 'fake', 'spam', 'inappropriate', 'underage', 'stalking', 'impersonation', 'dishonest_swap', 'other') NOT NULL,
    status ENUM('open','dismissed') NOT NULL DEFAULT 'open',
    reviewed_at DATETIME NULL DEFAULT NULL,
    reviewed_by INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reported (reported_id),
    INDEX idx_report_match (match_id),
    INDEX idx_status_created (status, created_at),
    CONSTRAINT fk_report_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_report_reported FOREIGN KEY (reported_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_report_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    key_hash CHAR(64) NOT NULL,
    action VARCHAR(50) NOT NULL,
    count INT UNSIGNED NOT NULL DEFAULT 1,
    window_start DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX idx_rate_lookup (key_hash, action, window_start),
    INDEX idx_rate_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(50) NOT NULL,
    target_id INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_created (created_at),
    CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invitation_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(16) NOT NULL,
    owner_user_id INT UNSIGNED NULL DEFAULT NULL,
    used_by_user_id INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at DATETIME NULL DEFAULT NULL,
    expires_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uq_invitation_code (code),
    UNIQUE KEY uq_invitation_used_by (used_by_user_id),
    INDEX idx_invitation_owner (owner_user_id, used_at),
    CONSTRAINT fk_invitation_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_invitation_used_by FOREIGN KEY (used_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
