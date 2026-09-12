-- Widen AI profile summary column for longer generated text.
-- Run once after migration_profile_ai_summary.sql. Backup first.

ALTER TABLE users
    MODIFY COLUMN profile_summary VARCHAR(500) NULL DEFAULT NULL;
