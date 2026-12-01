-- sam_v3: live data from the game via hestia (POST /api/game/events). Applied automatically by bin/update.sh.
-- Per game account and server: total topazes ever recharged and the VIP level, as the game reports them on every
-- login and after every top-up.
CREATE TABLE IF NOT EXISTS game_account_vip (
    cluster_id INT NOT NULL,
    account_id VARCHAR(64) NOT NULL,
    total_cash BIGINT NOT NULL DEFAULT 0,
    vip_level INT NOT NULL DEFAULT 0,
    updated_at INT NOT NULL,
    PRIMARY KEY (cluster_id, account_id),
    KEY account_id (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
