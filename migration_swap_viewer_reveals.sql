-- When each viewer first completed swap reveal (step-up/TOTP). Used to filter past partner usernames.

CREATE TABLE IF NOT EXISTS messenger_swap_viewer_reveals (
  swap_id INT UNSIGNED NOT NULL,
  viewer_user_id INT UNSIGNED NOT NULL,
  first_revealed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (swap_id, viewer_user_id),
  CONSTRAINT fk_swap_viewer_reveal_swap FOREIGN KEY (swap_id) REFERENCES messenger_swaps(id) ON DELETE CASCADE,
  CONSTRAINT fk_swap_viewer_reveal_user FOREIGN KEY (viewer_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
