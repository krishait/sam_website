-- sam_v3: per-account site preferences: the main character (Кабінет → Головний персонаж, Repo/MainCharacter.php).
-- Run once on the site database (jymf).
CREATE TABLE IF NOT EXISTS user_prefs (
    user_id INT NOT NULL,
    main_char VARCHAR(64) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
