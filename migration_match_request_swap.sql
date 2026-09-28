-- Staged messenger usernames for pending outgoing match requests (requester only).
-- Apply to messenger_swap_entries when the target accepts.

CREATE TABLE IF NOT EXISTS match_request_swap_entries (
  match_request_id INT UNSIGNED NOT NULL,
  platform ENUM('whatsapp','signal') NOT NULL,
  value_encrypted VARBINARY(512) NOT NULL,
  value_iv VARBINARY(12) NOT NULL,
  value_tag VARBINARY(16) NOT NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (match_request_id, platform),
  CONSTRAINT fk_mrs_entry_request FOREIGN KEY (match_request_id) REFERENCES match_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
