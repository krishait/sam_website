-- sam_v3: the inviter's share of the friends' G-Coin purchases (Admin → Запрошення → «Відсоток від донату друзів»).
-- Run once on the site database (jymf); running it again changes nothing. The coins themselves are also a payments
-- row (action referral_share, order <payment>:ref) for the balance audit; this table keeps who brought them.
CREATE TABLE IF NOT EXISTS referral_earnings (
    payment_order VARCHAR(100) NOT NULL,
    referrer_id INT NOT NULL,
    referred_id INT NOT NULL,
    paid INT NOT NULL,
    percent DECIMAL(5,2) NOT NULL,
    amount INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_order),
    KEY referrer (referrer_id, referred_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
