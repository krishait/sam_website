-- sam_v3: referrals "invite a friend" (cabinet → Запроси друга, Admin → Запрошення). Run once on the site database (jymf).
-- One row per invited account (an account is invited once); suspicious = it registered from an IP the inviter used.
CREATE TABLE IF NOT EXISTS referrals (
    referred_id INT NOT NULL,
    referrer_id INT NOT NULL,
    ip VARCHAR(45) NOT NULL DEFAULT '',
    suspicious TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (referred_id),
    KEY referrer (referrer_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The reward once per invited account and side (the inviter's and the friend's).
CREATE TABLE IF NOT EXISTS referral_claims (
    referred_id INT NOT NULL,
    side ENUM('referrer', 'friend') NOT NULL,
    user_id INT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (referred_id, side),
    KEY user (user_id, claimed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
