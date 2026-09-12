-- Restore Directory visibility for users who had profiles before profile_tier was added.
-- Safe to run multiple times.

UPDATE users
SET profile_tier = 1
WHERE deleted_at IS NULL
  AND suburb != ''
  AND profile_tier = 0;
