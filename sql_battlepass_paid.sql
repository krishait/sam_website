-- sam_v3: buying the paid track of the battle pass for G-Coins (Admin → Бойовий пропуск → «покупка за G-Coins»).
-- Run once on the site database (jymf); running it again changes nothing. Needed only for that mode.
CREATE TABLE IF NOT EXISTS bp_paid (
    user_id INT NOT NULL,
    season CHAR(7) NOT NULL,
    price INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, season)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
