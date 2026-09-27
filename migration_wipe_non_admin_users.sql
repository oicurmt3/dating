-- Wipe all non-admin users (hard delete). CASCADE removes matches, user_identities, user_totp, etc.
-- BACK UP FIRST. Verify: SELECT id, username, is_admin FROM users;
-- Keeps only rows where is_admin = 1. Prefer: php tools/wipe_non_admin_users.php (auto-backup).

DELETE FROM users WHERE is_admin = 0;
