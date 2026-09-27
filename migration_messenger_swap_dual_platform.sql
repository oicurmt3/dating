-- Allow one user to submit both WhatsApp and Signal on the same swap.
-- BACK UP FIRST. Safe to re-run: skips if PK already includes platform.

SET @has_platform_pk = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'messenger_swap_entries'
      AND index_name = 'PRIMARY'
      AND column_name = 'platform'
);

SET @sql = IF(
    @has_platform_pk > 0,
    'SELECT ''messenger_swap_entries PK already includes platform'' AS note',
    'ALTER TABLE messenger_swap_entries DROP PRIMARY KEY, ADD PRIMARY KEY (swap_id, user_id, platform)'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
