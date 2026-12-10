-- sam_v3: deleted accounts (src/Admin/AccountDeletion.php, Admin → player → «Видалити акаунт»).
-- Applied automatically by bin/update.sh, safe to run again.

-- One row per deleted account: who deleted it and why, and a JSON copy of every row the account had on the site
-- before its personal data was removed (to answer a complaint or undo a mistake by hand).
CREATE TABLE IF NOT EXISTS deleted_accounts (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    username VARCHAR(100) NOT NULL DEFAULT '',
    reason VARCHAR(500) NOT NULL DEFAULT '',
    admin_id INT NULL,
    admin_name VARCHAR(100) NOT NULL DEFAULT '',
    snapshot LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
