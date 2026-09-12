-- Profile card display mode (AI vs manual field list) and per-field card highlights.
-- Run once on live. Backup first.

ALTER TABLE users
    ADD COLUMN profile_card_mode ENUM('ai', 'manual') NOT NULL DEFAULT 'ai' AFTER profile_summary_at;

CREATE TABLE IF NOT EXISTS user_card_profile_fields (
    user_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(50) NOT NULL,
    PRIMARY KEY (user_id, field_key),
    INDEX idx_field_key (field_key),
    CONSTRAINT fk_card_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
