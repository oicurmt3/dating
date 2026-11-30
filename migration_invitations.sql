-- Invitation-only sign-up. Run once on live (phpMyAdmin). Safe to re-run.
-- Invite-only stays OFF until an admin switches it on in Admin → Invitations.
-- Codes are single-use. used_at IS NULL means the code is still unused.

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(50) NOT NULL PRIMARY KEY,
    setting_value TINYINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (setting_key, setting_value) VALUES
    ('invite_only', 0)
ON DUPLICATE KEY UPDATE setting_value = setting_value;

CREATE TABLE IF NOT EXISTS invitation_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(16) NOT NULL,
    owner_user_id INT UNSIGNED NULL DEFAULT NULL,
    used_by_user_id INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uq_invitation_code (code),
    UNIQUE KEY uq_invitation_used_by (used_by_user_id),
    INDEX idx_invitation_owner (owner_user_id, used_at),
    CONSTRAINT fk_invitation_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_invitation_used_by FOREIGN KEY (used_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
