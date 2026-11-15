-- sam_v3: the account's active sessions (Налаштування → Активні сесії: see them, end one or all others).
-- Run once on the site database (jymf); running it again changes nothing. Without it the settings page shows only the
-- recent logins.
CREATE TABLE IF NOT EXISTS user_sessions (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    key_hash CHAR(64) NOT NULL,
    remember_hash CHAR(64) NULL,
    ip VARCHAR(45) NOT NULL DEFAULT '',
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY key_hash (key_hash),
    KEY user_seen (user_id, last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
