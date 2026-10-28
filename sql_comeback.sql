-- sam_v3: returning players (cabinet block, settings in Admin → Завдання). Run once on the site database (jymf).
-- Per game account (characters.AccountID = user.userId): its latest game login seen by the role import; a login after a
-- long break sets returned_at (when) and gap_days (how long it was away).
CREATE TABLE IF NOT EXISTS account_activity (
    account_id VARCHAR(64) NOT NULL,
    last_login INT NOT NULL,
    returned_at INT NULL,
    gap_days INT NOT NULL DEFAULT 0,
    PRIMARY KEY (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One comeback gift per return (user + returned_at).
CREATE TABLE IF NOT EXISTS comeback_claims (
    user_id INT NOT NULL,
    returned_at INT NOT NULL,
    gap_days INT NOT NULL,
    rewards VARCHAR(500) NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, returned_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
