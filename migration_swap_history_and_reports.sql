-- Swap username history (superseded handles visible to match partner).
-- Report reason: dishonest username swap. Optional match context on reports.

CREATE TABLE IF NOT EXISTS messenger_swap_entry_history (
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

ALTER TABLE reports
  MODIFY reason ENUM(
    'harassment', 'fake', 'spam', 'inappropriate', 'underage', 'stalking',
    'impersonation', 'dishonest_swap', 'other'
  ) NOT NULL;

ALTER TABLE reports
  ADD COLUMN match_id INT UNSIGNED NULL DEFAULT NULL AFTER reported_id,
  ADD INDEX idx_report_match (match_id),
  ADD CONSTRAINT fk_report_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE SET NULL;
