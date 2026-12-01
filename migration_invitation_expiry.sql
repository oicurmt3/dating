-- Invitation codes expire after 14 days; members can hold up to 10 live codes.
-- Run once on live (phpMyAdmin) BEFORE the code that uses expires_at is uploaded.
-- Safe to re-run. Run migration_invitations.sql first if it has not been run.

ALTER TABLE invitation_codes ADD COLUMN IF NOT EXISTS expires_at DATETIME NULL DEFAULT NULL;

-- Existing unused codes get a 14-day expiry counted from when this runs.
UPDATE invitation_codes
SET expires_at = NOW() + INTERVAL 14 DAY
WHERE used_at IS NULL AND expires_at IS NULL;
