-- sam_v3: moderator elections (/elections, Admin → Вибори модераторів). Run once on the site database (jymf).
-- Without it the elections are hidden. Times are Kyiv time (the site's timezone).
CREATE TABLE IF NOT EXISTS elections (
    id INT NOT NULL AUTO_INCREMENT,
    title_uk VARCHAR(120) NOT NULL,
    title_en VARCHAR(120) NOT NULL DEFAULT '',
    title_ru VARCHAR(120) NOT NULL DEFAULT '',
    text_uk TEXT NOT NULL,
    text_en TEXT NOT NULL,
    text_ru TEXT NOT NULL,
    seats TINYINT NOT NULL DEFAULT 1,
    apply_from DATETIME NOT NULL,
    apply_until DATETIME NOT NULL,
    vote_from DATETIME NOT NULL,
    vote_until DATETIME NOT NULL,
    apply_days SMALLINT NOT NULL DEFAULT 30,
    apply_level SMALLINT NOT NULL DEFAULT 50,
    vote_days SMALLINT NOT NULL DEFAULT 7,
    vote_level SMALLINT NOT NULL DEFAULT 30,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    notified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One application per account and election; rejected ones are not on the ballot.
CREATE TABLE IF NOT EXISTS election_candidates (
    id INT NOT NULL AUTO_INCREMENT,
    election_id INT NOT NULL,
    user_id INT NOT NULL,
    char_server INT NOT NULL,
    char_id VARCHAR(30) NOT NULL,
    char_name VARCHAR(64) NOT NULL DEFAULT '',
    motivation TEXT NOT NULL,
    online_hours VARCHAR(100) NOT NULL DEFAULT '',
    languages VARCHAR(100) NOT NULL DEFAULT '',
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reason VARCHAR(300) NOT NULL DEFAULT '',
    reviewed_by VARCHAR(64) NOT NULL DEFAULT '',
    appointed_at DATETIME NULL,
    appointed_by VARCHAR(64) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY election_user (election_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One vote per account and election (movable while the voting is open); voided votes are not counted.
CREATE TABLE IF NOT EXISTS election_votes (
    election_id INT NOT NULL,
    user_id INT NOT NULL,
    candidate_id INT NOT NULL,
    ip VARCHAR(45) NOT NULL DEFAULT '',
    voided TINYINT(1) NOT NULL DEFAULT 0,
    voided_by VARCHAR(64) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (election_id, user_id),
    KEY candidate (candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
