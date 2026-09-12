-- TOTP authenticator storage (replaces recovery words for new auth flow).
-- Run after backup. Safe to re-run (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS user_totp (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  secret_encrypted VARBINARY(255) NOT NULL,
  secret_iv VARBINARY(12) NOT NULL,
  secret_tag VARBINARY(16) NOT NULL,
  enabled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_totp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
