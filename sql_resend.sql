-- sam_v3: Admin → Re-send (after a game server's database was restored from a backup). Run once on the site database (jymf).
-- One row per re-sent letter; the unique key makes sure no letter is sent twice.
CREATE TABLE IF NOT EXISTS resend_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rkey VARCHAR(40) NOT NULL,
    letter SMALLINT UNSIGNED NOT NULL,
    cluster INT NOT NULL,
    character_id VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL,
    response VARCHAR(255) NULL,
    admin VARCHAR(64) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY rkey_letter (rkey, letter),
    KEY cluster_char (cluster, character_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
