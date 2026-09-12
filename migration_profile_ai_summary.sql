-- AI-generated profile card summaries (cached on users table).
-- Run once on existing databases after deploying profile_summary_ai.php.
-- Backup first.

ALTER TABLE users
    ADD COLUMN profile_summary VARCHAR(280) NULL DEFAULT NULL AFTER pref_distance_km,
    ADD COLUMN profile_summary_hash CHAR(64) NULL DEFAULT NULL AFTER profile_summary,
    ADD COLUMN profile_summary_at DATETIME NULL DEFAULT NULL AFTER profile_summary_hash;
