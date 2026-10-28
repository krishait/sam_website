-- sam_v3: player activity (quests now; growth contests and guild goals use the same snapshots). Run once on the site database (jymf).
-- Character snapshots from the hourly role import (Snapshots): 'latest' = the newest values (period ''), 'day' / 'week' = the
-- first values seen in that Kyiv day ('2026-10-28') or ISO week ('2026-W44'). Growth = later values minus a baseline.
-- day / week rows older than 60 days are removed by the import.
CREATE TABLE IF NOT EXISTS char_snapshots (
    cluster SMALLINT NOT NULL,
    kind ENUM('latest', 'day', 'week') NOT NULL,
    period VARCHAR(10) NOT NULL,
    character_id VARCHAR(20) NOT NULL,
    account_id VARCHAR(64) NOT NULL,
    power BIGINT NOT NULL DEFAULT 0,
    level INT NOT NULL DEFAULT 0,
    ap INT NOT NULL DEFAULT 0,
    playtime INT NOT NULL DEFAULT 0,
    mounts INT NOT NULL DEFAULT 0,
    league_id VARCHAR(20) NOT NULL DEFAULT '',
    last_login INT NOT NULL DEFAULT 0,
    captured_at DATETIME NOT NULL,
    PRIMARY KEY (cluster, kind, period, character_id),
    KEY account (account_id, kind, period),
    KEY captured (kind, captured_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Quests: one claim per account, period ('2026-10-28' daily / '2026-W44' weekly) and quest; the key stops double claims.
CREATE TABLE IF NOT EXISTS quest_claims (
    user_id INT NOT NULL,
    period VARCHAR(10) NOT NULL,
    quest_id VARCHAR(16) NOT NULL,
    rewards VARCHAR(500) NOT NULL DEFAULT '',
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, period, quest_id),
    KEY claimed (claimed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
