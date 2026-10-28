-- sam_v3: scheduled events (Admin → Події): battle pass XP multiplier, shop discount hours, limited-time case.
-- Run once on the site database (jymf). Without it there are no events and nothing changes.
-- starts_at / ends_at are Kyiv time (the site's timezone).
CREATE TABLE IF NOT EXISTS site_events (
    id INT NOT NULL AUTO_INCREMENT,
    type ENUM('xp', 'discount', 'case') NOT NULL,
    title_uk VARCHAR(100) NOT NULL,
    title_en VARCHAR(100) NOT NULL DEFAULT '',
    title_ru VARCHAR(100) NOT NULL DEFAULT '',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    params TEXT NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY period (enabled, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Limited-time case: how many times each account opened it (the per-account limit) and what it won.
CREATE TABLE IF NOT EXISTS site_event_opens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT NOT NULL,
    user_id INT NOT NULL,
    prize VARCHAR(300) NOT NULL,
    paid INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY event_user (event_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
