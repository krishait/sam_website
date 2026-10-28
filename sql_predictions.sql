-- sam_v3: guild war predictions (/predictions, Admin → Прогнози). Run once on the site database (jymf).
-- One pick per account, server, ISO week and territory; status turns won / lost when the week is resolved.
CREATE TABLE IF NOT EXISTS predictions (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    week VARCHAR(10) NOT NULL,
    terr_key INT NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    status ENUM('open', 'won', 'lost') NOT NULL DEFAULT 'open',
    rewards VARCHAR(300) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, server_id, week, terr_key),
    KEY week (server_id, week, terr_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The owners after the war, kept once per server, week and territory (resolving twice changes nothing).
CREATE TABLE IF NOT EXISTS prediction_results (
    server_id INT NOT NULL,
    week VARCHAR(10) NOT NULL,
    terr_key INT NOT NULL,
    league_id VARCHAR(20) NOT NULL,
    resolved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (server_id, week, terr_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
