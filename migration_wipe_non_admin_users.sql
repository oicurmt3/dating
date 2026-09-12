-- Wipe all non-admin users (hard delete). CASCADE removes matches, recovery_words, etc.
-- BACK UP FIRST. Verify: SELECT id, username, is_admin FROM users;
-- Keeps only rows where is_admin = 1.

DELETE FROM users WHERE is_admin = 0;
