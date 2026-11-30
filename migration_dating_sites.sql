-- Dating-site profile links: admin-managed site list + encrypted member links.
-- BACK UP FIRST. Safe to re-run (IF NOT EXISTS / INSERT IGNORE).
-- Hostnames below are a starting list. Verify each one in Admin → Dating sites before members rely on it.
-- Databases created from an earlier version of this file may still have unused supports_url /
-- supports_username columns on dating_sites. The app ignores them; they can be left or dropped.

CREATE TABLE IF NOT EXISTS dating_sites (
    slug VARCHAR(32) NOT NULL PRIMARY KEY,
    label VARCHAR(80) NOT NULL,
    hosts TEXT NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_dating_profiles (
    user_id INT UNSIGNED NOT NULL,
    site_slug VARCHAR(32) NOT NULL,
    value_encrypted VARBINARY(1024) NOT NULL,
    value_iv VARBINARY(12) NOT NULL,
    value_tag VARBINARY(16) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, site_slug),
    CONSTRAINT fk_udp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_udp_site FOREIGN KEY (site_slug) REFERENCES dating_sites(slug) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO dating_sites (slug, label, hosts, enabled, sort_order) VALUES
('pof', 'Plenty of Fish', 'pof.com\nwww.pof.com', 1, 10),
('match', 'Match', 'match.com\nwww.match.com', 1, 20),
('zoosk', 'Zoosk', 'zoosk.com\nwww.zoosk.com', 1, 30),
('tinder', 'Tinder', 'tinder.com\nwww.tinder.com', 1, 40),
('bumble', 'Bumble', 'bumble.com\nwww.bumble.com', 1, 50),
('okcupid', 'OkCupid', 'okcupid.com\nwww.okcupid.com', 1, 60),
('redhotpie', 'RedHotPie', 'redhotpie.com\nwww.redhotpie.com', 1, 70);
