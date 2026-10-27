-- sam_v3: guild bonuses (cabinet → Guild bonuses, Admin → Guild bonuses). Run once on the site database (jymf).
-- One claim per account, server, row (war map or 'none') and period; the primary key stops double claims.
CREATE TABLE IF NOT EXISTS guild_reward_claims (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    row_key VARCHAR(10) NOT NULL,
    period VARCHAR(10) NOT NULL,
    character_id VARCHAR(32) NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, server_id, row_key, period),
    KEY period_row (period, row_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
