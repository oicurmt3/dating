-- Add question/reply pairing to preset_messages (run once on live DB)
ALTER TABLE preset_messages
  ADD COLUMN preset_role ENUM('question', 'reply') NOT NULL DEFAULT 'question' AFTER category,
  ADD COLUMN pair_slug VARCHAR(50) NOT NULL DEFAULT '' AFTER preset_role,
  ADD INDEX idx_pair_role (pair_slug, preset_role, active, sort_order);
