-- sam_v3: weekly guild goals (cabinet → Guild bonuses, guild pages, Admin → Guild bonuses). Needs sql_activity.sql (char_snapshots).
-- Run once on the site database (jymf). One claim per account, server, ISO week and goal - whatever guild it is in, so
-- moving between guilds gives nothing twice.
CREATE TABLE IF NOT EXISTS guild_goal_claims (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    week VARCHAR(10) NOT NULL,
    goal_id VARCHAR(16) NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    character_id VARCHAR(32) NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, server_id, week, goal_id),
    KEY guild (server_id, league_id, week)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
