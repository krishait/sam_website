-- sam_v3: badges (profile, cabinet → Значки, Admin → Значки). Run once on the site database (jymf).
-- An earned badge stays: one row per account and badge; the key also makes its reward a one-time thing.
CREATE TABLE IF NOT EXISTS user_badges (
    user_id INT NOT NULL,
    badge VARCHAR(20) NOT NULL,
    earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    rewards VARCHAR(300) NOT NULL DEFAULT '',
    PRIMARY KEY (user_id, badge),
    KEY badge (badge)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
