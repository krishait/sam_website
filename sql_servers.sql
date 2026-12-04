-- sam_v3: game servers' settings (Admin → Сервери, Domain/Servers.php): launch date, how long a server counts as new
-- (it has its own B-Coins wallet then), merge rate into the common B-Coins, G-Coins per day on a new server.
-- Run once on the site database (jymf). A server without a row is an ordinary one (common B-Coins).
CREATE TABLE IF NOT EXISTS server_settings (
    server_id INT NOT NULL,
    launch_at DATETIME NULL,
    new_days INT NOT NULL DEFAULT 60,
    merge_rate DECIMAL(7,3) NOT NULL DEFAULT 1.000,
    gc_daily_limit INT NOT NULL DEFAULT 5000,
    merged_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (server_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
