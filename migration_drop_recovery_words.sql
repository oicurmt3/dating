-- Run after admin completes TOTP enrollment (recovery words no longer used).
-- BACK UP FIRST.

DROP TABLE IF EXISTS recovery_words;
