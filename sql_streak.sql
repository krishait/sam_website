-- sam_v3: daily site login streak (cabinet block, Admin → Серія входів). Run once on the site database (jymf).
CREATE TABLE IF NOT EXISTS login_streaks (
    user_id INT NOT NULL,
    last_day DATE NOT NULL,
    streak INT NOT NULL DEFAULT 1,
    best INT NOT NULL DEFAULT 1,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rewards given for a streak day (one row per account and calendar day, so a day never pays twice).
CREATE TABLE IF NOT EXISTS login_streak_rewards (
    user_id INT NOT NULL,
    day DATE NOT NULL,
    streak INT NOT NULL,
    rewards VARCHAR(300) NOT NULL,
    PRIMARY KEY (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
