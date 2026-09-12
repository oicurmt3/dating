-- Admin moderation: soft-dismiss reports workflow
-- Run on existing databases after deploying admin upgrade.

ALTER TABLE reports
  ADD COLUMN status ENUM('open','dismissed') NOT NULL DEFAULT 'open' AFTER reason,
  ADD COLUMN reviewed_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN reviewed_by INT UNSIGNED NULL DEFAULT NULL,
  ADD INDEX idx_status_created (status, created_at);
