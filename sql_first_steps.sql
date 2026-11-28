-- sam_v3: «Перші кроки» checklist reward for new accounts (Domain/FirstSteps.php). Run once on the site database (jymf).
-- One row per account that took the reward; the primary key stops a second claim.
CREATE TABLE IF NOT EXISTS first_steps_claims (
    user_id INT NOT NULL,
    rewards TEXT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
