-- Federated login: Google, Facebook, passkeys. Run once; backup first.

CREATE TABLE IF NOT EXISTS user_identities (
    id CHAR(36) NOT NULL PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    provider ENUM('google', 'facebook', 'passkey') NOT NULL,
    provider_user_id VARCHAR(255) NULL DEFAULT NULL,
    credential_id VARBINARY(255) NULL DEFAULT NULL,
    public_key_pem TEXT NULL,
    sign_count INT UNSIGNED NOT NULL DEFAULT 0,
    transports_json JSON NULL,
    metadata_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uq_identity_provider_user (provider, provider_user_id),
    UNIQUE KEY uq_identity_credential (credential_id),
    KEY idx_identity_user (user_id),
    CONSTRAINT fk_identity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
    MODIFY COLUMN username VARCHAR(50) NULL DEFAULT NULL,
    MODIFY COLUMN password_hash VARCHAR(255) NULL DEFAULT NULL;
