-- sam_v3: bonus for a video or post advertising the server (Кабінет → Друзі → «Бонус за пост», Admin → Пости в соцмережах).
-- Run once on the site database (jymf); running it again changes nothing. url_hash keeps one submission per link.
CREATE TABLE IF NOT EXISTS social_posts (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    platform VARCHAR(20) NOT NULL,
    url VARCHAR(500) NOT NULL,
    url_hash CHAR(40) NOT NULL,
    comment VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reason VARCHAR(300) NOT NULL DEFAULT '',
    rewards VARCHAR(500) NOT NULL DEFAULT '',
    reviewer_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY url_hash (url_hash),
    KEY user_time (user_id, created_at),
    KEY status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
