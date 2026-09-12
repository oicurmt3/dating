-- Add "never" match mode: hide candidates who have that option.
ALTER TABLE user_match_option_prefs
    MODIFY COLUMN mode ENUM('hard','prefer','ignore','never') NOT NULL DEFAULT 'ignore';
