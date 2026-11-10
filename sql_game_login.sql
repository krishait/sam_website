-- Google sign-in for the game client (src/Domain/GameLogin.php). Run once.
CREATE TABLE IF NOT EXISTS game_login (
    id CHAR(32) NOT NULL PRIMARY KEY,
    secret_hash CHAR(64) NOT NULL,
    code CHAR(4) NOT NULL,
    status ENUM('pending', 'approved', 'denied', 'done') NOT NULL DEFAULT 'pending',
    user_id INT NULL,
    error VARCHAR(32) NULL,
    ip_address VARCHAR(45) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
