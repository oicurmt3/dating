-- Shared usernames now stay until unmatch (no 24-hour expiry).
-- Run once on the live database after uploading the code.
-- Clears the expiry on shares that are already active.
UPDATE messenger_swaps
SET visible_until = NULL
WHERE status = 'active';
