-- After unmatch: former match partner may view unmatcher's messenger handles until visible_until.

CREATE TABLE IF NOT EXISTS match_unmatch_username_retention (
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

CREATE TABLE IF NOT EXISTS match_unmatch_username_retention_entries (
  retention_id INT UNSIGNED NOT NULL,
  platform ENUM('whatsapp','signal') NOT NULL,
  value_encrypted VARBINARY(512) NOT NULL,
  value_iv VARBINARY(12) NOT NULL,
  value_tag VARBINARY(16) NOT NULL,
  PRIMARY KEY (retention_id, platform),
  CONSTRAINT fk_unmatch_entry_retention FOREIGN KEY (retention_id) REFERENCES match_unmatch_username_retention(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
