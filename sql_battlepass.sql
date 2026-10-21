-- Battle pass (cabinet → Bonuses). Run once on the site database (the same one as `user`, `payments`).
CREATE TABLE IF NOT EXISTS bp_progress (
    user_id INT NOT NULL,
    season CHAR(7) NOT NULL,              -- 'YYYY-MM': a new month starts from zero
    xp INT NOT NULL DEFAULT 0,
    last_checkin DATE NULL,
    PRIMARY KEY (user_id, season)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bp_claims (
    user_id INT NOT NULL,
    season CHAR(7) NOT NULL,
    level SMALLINT NOT NULL,
    track ENUM('free', 'paid') NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, season, level, track)  -- a reward can be claimed once
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
