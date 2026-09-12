-- Encrypted WhatsApp/Signal usernames on user profile (optional; used to pre-fill swap).
-- BACK UP FIRST. Safe to re-run (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS user_messenger_handles (
  user_id INT UNSIGNED NOT NULL,
  platform ENUM('whatsapp','signal') NOT NULL,
  value_encrypted VARBINARY(512) NOT NULL,
  value_iv VARBINARY(12) NOT NULL,
  value_tag VARBINARY(16) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, platform),
  CONSTRAINT fk_umh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
