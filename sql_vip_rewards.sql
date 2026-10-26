-- sam_v3: VIP rewards, per-item shop discounts, last site activity. Run once on the site database (jymf).
-- Every statement is needed only once; the site works before it (no rewards, VIP discount on every item, no "online").

-- VIP rewards: one claim per account and VIP level (the primary key stops double claims).
CREATE TABLE IF NOT EXISTS vip_reward_claims (
    user_id INT NOT NULL,
    level SMALLINT NOT NULL,
    character_id VARCHAR(32) NULL,
    server_id INT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Shop: does the VIP discount apply to the item (1 = yes, as before), and the item's own discount in %.
ALTER TABLE shop_items
    ADD COLUMN vip_discount TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN discount TINYINT UNSIGNED NOT NULL DEFAULT 0;

-- Mini profile "online / last seen": last site activity, written at most once a minute per session.
ALTER TABLE user ADD COLUMN last_seen DATETIME NULL;
