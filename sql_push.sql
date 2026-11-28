-- sam_v3: web push subscriptions (Settings → Сповіщення на телефоні, Domain/WebPush.php). Run once on the site database (jymf).
-- One row per browser; a subscription the push service reports as gone (404/410) is deleted.
CREATE TABLE IF NOT EXISTS push_subscriptions (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    endpoint VARCHAR(1000) NOT NULL,
    p256dh VARCHAR(200) NOT NULL DEFAULT '',
    auth VARCHAR(100) NOT NULL DEFAULT '',
    agent VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY endpoint_hash (endpoint_hash),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
