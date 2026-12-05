-- sam_v3: bonuses for playing, from the live game events (Domain/GameProgress.php, Domain/HeroPath.php).
-- Applied automatically by bin/update.sh.

-- Battle pass XP from the game: one row per account and day (site time zone): first game login given, XP given (daily cap).
CREATE TABLE IF NOT EXISTS bp_game_xp (
    user_id INT NOT NULL,
    day DATE NOT NULL,
    login TINYINT NOT NULL DEFAULT 0,
    xp INT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- «Шлях героя»: one row per character and level step given (the key stops a second reward).
CREATE TABLE IF NOT EXISTS hero_path_claims (
    cluster_id INT NOT NULL,
    character_id VARCHAR(20) NOT NULL,
    level INT NOT NULL,
    user_id INT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cluster_id, character_id, level),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

