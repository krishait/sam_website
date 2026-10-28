-- sam_v3: guild treasury (cabinet → Guild bonuses → Guild treasury). Run once on the site database (jymf).
-- Lots: items a guild member put in from the site inventory, until they are taken (or withdrawn) - quantity is what is left.
-- unit_price + currency: how the donor's stack was bought, so a withdrawal gives the donor back exactly what they had.
CREATE TABLE IF NOT EXISTS guild_treasury (
    id INT NOT NULL AUTO_INCREMENT,
    server_id INT NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    item_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(30,15) NOT NULL DEFAULT 0,
    currency VARCHAR(20) NOT NULL,
    donor_user_id INT NOT NULL,
    donor_character_id VARCHAR(32) NOT NULL,
    donor_name VARCHAR(64) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY guild (server_id, league_id),
    KEY donor (donor_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every donation, take and withdrawal (Admin → user → item operations, the guild's recent activity, the daily take limit).
CREATE TABLE IF NOT EXISTS guild_treasury_log (
    id INT NOT NULL AUTO_INCREMENT,
    lot_id INT NOT NULL,
    server_id INT NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    action ENUM('donate', 'take', 'withdraw') NOT NULL,
    user_id INT NOT NULL,
    character_id VARCHAR(32) NOT NULL,
    character_name VARCHAR(64) NOT NULL DEFAULT '',
    donor_user_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY user_action (user_id, action, created_at),
    KEY guild (server_id, league_id, created_at),
    KEY donor (donor_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
