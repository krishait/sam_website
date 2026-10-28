-- sam_v3: weekly growth contests (/contests, Admin → Змагання). Needs sql_activity.sql (char_snapshots). Run once on the site database (jymf).
-- A finished week of a server is frozen once (contest_weeks), its top places per category kept in contest_results; the admin
-- confirms the delivery of the prizes (status pending → delivered; excluded = no prize, places do not move).
CREATE TABLE IF NOT EXISTS contest_weeks (
    week VARCHAR(10) NOT NULL,
    cluster SMALLINT NOT NULL,
    frozen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at DATETIME NULL,
    delivered_by VARCHAR(100) NULL,
    PRIMARY KEY (week, cluster)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS contest_results (
    week VARCHAR(10) NOT NULL,
    cluster SMALLINT NOT NULL,
    category VARCHAR(10) NOT NULL,
    place SMALLINT NOT NULL,
    user_id INT NOT NULL,
    character_id VARCHAR(20) NOT NULL,
    character_name VARCHAR(64) NOT NULL DEFAULT '',
    gain BIGINT NOT NULL,
    value BIGINT NOT NULL,
    rewards VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('none', 'pending', 'excluded', 'delivered') NOT NULL DEFAULT 'none',
    delivered_at DATETIME NULL,
    PRIMARY KEY (week, cluster, category, place),
    KEY user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
