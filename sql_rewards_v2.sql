-- sam_v3: happy hours (Admin → Події → «Щасливі години»: +X% to every top-up on a schedule), the weekly rating rewards
-- (Admin → Нагороди за рейтинг), the holiday calendar (Admin → Святковий календар), the server goals and the account
-- birthday gifts (Admin → Ціль сервера і день народження). Run on the site database (jymf); safe to run more than once.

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