-- sam_v3: daily moderator reward (cabinet block, Admin → Модератори). Run once on the site database (jymf).
-- One row per account and Kyiv day, so a day never pays twice. Without it the reward is hidden.
CREATE TABLE IF NOT EXISTS moderator_rewards (
    user_id INT NOT NULL,
    day DATE NOT NULL,
    usertype TINYINT NOT NULL,
    rewards VARCHAR(300) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, day),
    KEY day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
