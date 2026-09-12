-- Add "prefer_not" match mode: soft score penalty when candidate has that option.
ALTER TABLE user_match_option_prefs
    MODIFY COLUMN mode ENUM('hard','prefer','prefer_not','ignore','never') NOT NULL DEFAULT 'ignore';
