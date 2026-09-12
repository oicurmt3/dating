-- Messenger username swap (replaces meetups + handoffs + preset messaging tables).
-- BACK UP FIRST. Drops legacy messaging/meetup tables.

DROP TABLE IF EXISTS ai_preset_suggestions;
DROP TABLE IF EXISTS match_messages;
DROP TABLE IF EXISTS handoffs;
DROP TABLE IF EXISTS meetups;
DROP TABLE IF EXISTS preset_messages;

CREATE TABLE IF NOT EXISTS messenger_swaps (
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

CREATE TABLE IF NOT EXISTS messenger_swap_entries (
  swap_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  platform ENUM('whatsapp','signal') NOT NULL,
  value_encrypted VARBINARY(512) NOT NULL,
  value_iv VARBINARY(12) NOT NULL,
  value_tag VARBINARY(16) NOT NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (swap_id, user_id),
  CONSTRAINT fk_entry_swap FOREIGN KEY (swap_id) REFERENCES messenger_swaps(id) ON DELETE CASCADE,
  CONSTRAINT fk_entry_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
