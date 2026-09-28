-- Cap public display names (users.username) at 16 characters. Backup first.
-- App validation: DISPLAY_NAME_MAX_LEN in includes/config.php.

-- Rename any row still over 16 chars (unique: user{id} fits pattern and length).
UPDATE users
SET username = CONCAT('user', id)
WHERE username IS NOT NULL
  AND CHAR_LENGTH(username) > 16;

ALTER TABLE users
    MODIFY COLUMN username VARCHAR(16) NULL DEFAULT NULL;
