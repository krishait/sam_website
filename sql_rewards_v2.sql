-- sam_v3: happy hours (Admin → Події → «Щасливі години»: +X% to every top-up on a schedule), the weekly rating rewards
-- (Admin → Нагороди за рейтинг), the holiday calendar (Admin → Святковий календар), the server goals and the account
-- birthday gifts (Admin → Ціль сервера і день народження), the monthly top-up ladder, the bonus statistics and the wheel of fortune. Run on the site database (jymf); safe to run more than once.

-- Events: the new type 'topup' (happy hours).
ALTER TABLE site_events MODIFY type ENUM('xp', 'discount', 'case', 'topup') NOT NULL;

-- Rating rewards: one claim per account, server, rating board and week (the primary key stops double claims).
CREATE TABLE IF NOT EXISTS rating_reward_claims (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    board VARCHAR(10) NOT NULL,
    week VARCHAR(10) NOT NULL,
    place INT NOT NULL,
    ref VARCHAR(32) NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, server_id, board, week),
    KEY week_board (week, board)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Holiday calendar: one gift per account, holiday (its start date) and day; day 0 = the grand prize.
CREATE TABLE IF NOT EXISTS holiday_claims (
    user_id INT NOT NULL,
    cal VARCHAR(10) NOT NULL,
    day TINYINT NOT NULL,
    kind ENUM('free', 'bought', 'grand') NOT NULL,
    price INT NOT NULL DEFAULT 0,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, cal, day),
    KEY cal (cal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Server goals: one claim per account, server, week and goal.
CREATE TABLE IF NOT EXISTS server_goal_claims (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    week VARCHAR(10) NOT NULL,
    goal_id VARCHAR(16) NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, server_id, week, goal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Account birthday: one gift per account and year on the project.
CREATE TABLE IF NOT EXISTS account_birthday_claims (
    user_id INT NOT NULL,
    years SMALLINT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, years)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Monthly top-up ladder: one claim per account, month and step (its G-Coins amount).
CREATE TABLE IF NOT EXISTS topup_ladder_claims (
    user_id INT NOT NULL,
    month CHAR(7) NOT NULL,
    step INT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, month, step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bonus statistics: every reward given through the shared reward code (VipRewards::grant), one row per reward.
CREATE TABLE IF NOT EXISTS bonus_ledger (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    source VARCHAR(32) NOT NULL,
    type ENUM('gc', 'bc', 'premium', 'item') NOT NULL,
    amount INT NOT NULL,
    item_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY created (created_at),
    KEY source_created (source, created_at),
    KEY user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Wheel of fortune: every spin (free: paid = 0) with its sector and prize.
CREATE TABLE IF NOT EXISTS wheel_spins (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    day DATE NOT NULL,
    paid INT NOT NULL DEFAULT 0,
    sector TINYINT NOT NULL,
    prize VARCHAR(300) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY user_day (user_id, day),
    KEY day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;