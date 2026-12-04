-- sam_v3: G-Coins spent per day on a new server's characters (Admin → Сервери → ліміт GC на день, Domain/ServerShop.php).
-- Run once on the site database (jymf).
CREATE TABLE IF NOT EXISTS server_gc_spend (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    day DATE NOT NULL,
    amount INT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, server_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
