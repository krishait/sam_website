-- sam_v3: new server launch banner with pre-registration (Admin → Новий сервер). Run once on the site database (jymf).
-- One row per campaign (history is kept); only one has active = 1. Times are unix timestamps.
-- texts: {"title": {"uk": "", "en": "", "ru": ""}, "text": {...}}; rewards: the shared reward list (as in VIP / quests).
-- target_server: the cluster id the item rewards are bound to (NULL = not added to the site yet, claiming waits).
CREATE TABLE IF NOT EXISTS launch_campaigns (
    id INT NOT NULL AUTO_INCREMENT,
    server_name VARCHAR(64) NOT NULL,
    launch_at INT NOT NULL,
    claim_until INT NULL,
    target_server INT NULL,
    texts TEXT NOT NULL,
    rewards VARCHAR(2000) NOT NULL DEFAULT '[]',
    image VARCHAR(100) NOT NULL DEFAULT '',
    show_count TINYINT(1) NOT NULL DEFAULT 1,
    email TINYINT(1) NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One pre-registration per account and campaign. notified_at / emailed_at: the launch notice (site / email) went out;
-- claimed_at + rewards: the bonus was taken.
CREATE TABLE IF NOT EXISTS launch_preregs (
    campaign_id INT NOT NULL,
    user_id INT NOT NULL,
    ip VARCHAR(45) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notified_at DATETIME NULL,
    emailed_at DATETIME NULL,
    claimed_at DATETIME NULL,
    rewards VARCHAR(2000) NULL,
    PRIMARY KEY (campaign_id, user_id),
    KEY campaign_ip (campaign_id, ip),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
