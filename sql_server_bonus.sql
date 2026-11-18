-- sam_v3: temporary server bonuses and the new player bonus (cabinet block, Admin → Бонуси серверів).
-- Run once on the site database (jymf); running it again changes nothing.

-- A bonus for the players of one game server for a while: everybody with a character there, everybody but some
-- accounts, or only some accounts (users = JSON list of user ids). Up to 5 rewards (rewards = JSON, as the VIP gifts).
-- starts_at / ends_at: unix times.
CREATE TABLE IF NOT EXISTS server_bonuses (
    id INT NOT NULL AUTO_INCREMENT,
    server_id INT NOT NULL,
    title VARCHAR(500) NOT NULL DEFAULT '',
    starts_at INT NOT NULL,
    ends_at INT NOT NULL,
    audience VARCHAR(10) NOT NULL DEFAULT 'all',
    users TEXT NULL,
    rewards TEXT NOT NULL,
    created_by VARCHAR(100) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY period (ends_at, starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One claim per bonus and account.
CREATE TABLE IF NOT EXISTS server_bonus_claims (
    bonus_id INT NOT NULL,
    user_id INT NOT NULL,
    rewards TEXT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bonus_id, user_id),
    KEY user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The new player bonus: once per account (settings in storage/data/newbie_bonus.json).
CREATE TABLE IF NOT EXISTS newbie_bonus_claims (
    user_id INT NOT NULL,
    rewards TEXT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
