-- sam_v3: backup of legacy B-Coins balances (coins2..coins5 of old servers, e.g. a closed free PvP server, or any
-- currency that is not G-Coins, the common B-Coins or a new server's wallet). Admin → Сервери → «Очистити старі
-- рахунки» / bin/clear_legacy_balances.php copies each row here (balance and its signature as they were) before it
-- sets the balance to 0; «Відновити» writes them back. Domain/LegacyBalances. Run once (jymf).
CREATE TABLE IF NOT EXISTS legacy_balances (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    currency_type VARCHAR(50) NOT NULL,
    balance BIGINT NOT NULL,
    balance_check VARCHAR(64) NULL,
    check_ok TINYINT NOT NULL DEFAULT 1,
    cleared_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cleared_by VARCHAR(64) NOT NULL DEFAULT '',
    restored_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY currency_restored (currency_type, restored_at),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
