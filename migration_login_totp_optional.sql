-- Optional TOTP on login (Profile setting). Default off; register/recover/reveal still require TOTP.
ALTER TABLE users
    ADD COLUMN login_totp_required TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER session_version;
