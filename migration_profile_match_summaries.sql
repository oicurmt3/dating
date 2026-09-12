-- Cached AI/PHP profile match summaries (viewer + target, lazy on Summary click).
-- Run once on existing databases. Backup first.

CREATE TABLE IF NOT EXISTS profile_match_summaries (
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
