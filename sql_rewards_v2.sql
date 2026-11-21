-- sam_v3: happy hours (Admin → Події → «Щасливі години»: +X% to every top-up on a schedule) and the weekly rating rewards
-- (Admin → Нагороди за рейтинг). Run on the site database (jymf); safe to run more than once.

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