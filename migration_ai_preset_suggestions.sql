-- Cache for AI-ranked preset message IDs (Messages dropdown)
-- Run once on live DB after DeepSeek is configured (optional feature)

CREATE TABLE IF NOT EXISTS ai_preset_suggestions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    match_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    mode ENUM('opener', 'reply') NOT NULL,
    context_hash CHAR(64) NOT NULL,
    ranked_ids JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_match_user_mode_hash (match_id, user_id, mode, context_hash),
    INDEX idx_created (created_at),
    CONSTRAINT fk_ai_sug_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_sug_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
