-- sam_v3: G-Coin donations to the guild fund (Domain/GuildFundGc.php, cabinet → Guild bonuses → «Фонд гільдії»).
-- Applied automatically by bin/update.sh, safe to run again.

-- Every donation: G-Coins a member gave to the fund of a guild (final). settled = the payout it went into (NULL = waits).
CREATE TABLE IF NOT EXISTS guild_fund_gc (
    id INT NOT NULL AUTO_INCREMENT,
    server_id INT NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    user_id INT NOT NULL,
    character_id VARCHAR(32) NOT NULL,
    character_name VARCHAR(64) NOT NULL DEFAULT '',
    amount INT NOT NULL,
    settled INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY guild (server_id, league_id, settled),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One payout per guild and period: the pool (donations + what was left over last time), how many active characters
-- shared it, the share of each, the rest carried to the next payout.
CREATE TABLE IF NOT EXISTS guild_fund_gc_payouts (
    id INT NOT NULL AUTO_INCREMENT,
    server_id INT NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    pool INT NOT NULL,
    members INT NOT NULL,
    share INT NOT NULL,
    carried INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY guild (server_id, league_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- What each account got from a payout (share × its active characters in the guild), in B-Coins.
CREATE TABLE IF NOT EXISTS guild_fund_gc_shares (
    payout_id INT NOT NULL,
    user_id INT NOT NULL,
    chars INT NOT NULL,
    amount INT NOT NULL,
    PRIMARY KEY (payout_id, user_id),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
