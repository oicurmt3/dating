-- Extend report reason options (run once on live DB).
ALTER TABLE reports
    MODIFY COLUMN reason ENUM(
        'harassment',
        'fake',
        'spam',
        'inappropriate',
        'underage',
        'stalking',
        'impersonation',
        'other'
    ) NOT NULL;
