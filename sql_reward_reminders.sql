-- sam_v3: «Нагорода згорить» reminders (cron/reward_reminders.php). Run once on the site database (jymf).
-- One row per account and reminded reward; old rows are removed by the cron after 60 days.
CREATE TABLE IF NOT EXISTS reward_reminders (
    user_id INT NOT NULL,
    rkey VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, rkey),
    KEY created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
