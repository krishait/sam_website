-- sam_v3: screenshot / art contests (/art-contests, Admin → Конкурси робіт). Run once on the site database (jymf).
-- Without it the contests are hidden. Times are Kyiv time (the site's timezone).
CREATE TABLE IF NOT EXISTS art_contests (
    id INT NOT NULL AUTO_INCREMENT,
    title_uk VARCHAR(120) NOT NULL,
    title_en VARCHAR(120) NOT NULL DEFAULT '',
    title_ru VARCHAR(120) NOT NULL DEFAULT '',
    text_uk TEXT NOT NULL,
    text_en TEXT NOT NULL,
    text_ru TEXT NOT NULL,
    submit_from DATETIME NOT NULL,
    submit_until DATETIME NOT NULL,
    vote_from DATETIME NOT NULL,
    vote_until DATETIME NOT NULL,
    prizes TEXT NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One entry per account and contest; hidden by a moderator = out of the voting and the results.
CREATE TABLE IF NOT EXISTS art_entries (
    id INT NOT NULL AUTO_INCREMENT,
    contest_id INT NOT NULL,
    user_id INT NOT NULL,
    title VARCHAR(100) NOT NULL DEFAULT '',
    image VARCHAR(255) NOT NULL,
    hidden TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY contest_user (contest_id, user_id),
    KEY contest (contest_id, hidden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One vote per account and contest (it can be moved to another entry while the voting is open).
CREATE TABLE IF NOT EXISTS art_votes (
    contest_id INT NOT NULL,
    user_id INT NOT NULL,
    entry_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contest_id, user_id),
    KEY entry (entry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Prizes given after the admin confirmed them («Підтвердити видачу»): once per contest and place.
CREATE TABLE IF NOT EXISTS art_prizes (
    contest_id INT NOT NULL,
    place TINYINT NOT NULL,
    entry_id INT NOT NULL,
    user_id INT NOT NULL,
    rewards VARCHAR(300) NOT NULL,
    votes INT NOT NULL DEFAULT 0,
    given_by VARCHAR(64) NOT NULL DEFAULT '',
    given_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contest_id, place),
    UNIQUE KEY contest_entry (contest_id, entry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
