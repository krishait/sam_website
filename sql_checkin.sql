-- sam_v3: the monthly check-in calendar (cabinet → Завдання, Admin → Завдання → Календар місяця). Run once on the site
-- database (jymf); running it again changes nothing.
-- One row per marked day: free = marked on that day, bought = a missed day bought back for G-Coins (price kept).
CREATE TABLE IF NOT EXISTS checkin_days (
    user_id INT NOT NULL,
    month CHAR(7) NOT NULL,
    day TINYINT NOT NULL,
    kind VARCHAR(8) NOT NULL DEFAULT 'free',
    price INT NOT NULL DEFAULT 0,
    rewards VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, month, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Extra rewards for marked days in a month (taken once per month and milestone).
CREATE TABLE IF NOT EXISTS checkin_bonus (
    user_id INT NOT NULL,
    month CHAR(7) NOT NULL,
    days TINYINT NOT NULL,
    rewards VARCHAR(500) NOT NULL DEFAULT '',
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, month, days)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
