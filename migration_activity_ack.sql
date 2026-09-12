-- Persist when the user last acknowledged directory activity notifications.
-- Run once on live. Backup first.

ALTER TABLE users
    ADD COLUMN activity_ack_at DATETIME NULL DEFAULT NULL AFTER last_active;
