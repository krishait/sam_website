-- sam_v3: notification center (the bell in the header). Run once on the site database (jymf).
-- Without it the site still works: messages pop up as toasts, but there is no history.
CREATE TABLE IF NOT EXISTS user_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    type VARCHAR(10) NOT NULL DEFAULT 'info',
    message VARCHAR(1000) NOT NULL,
    link VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    shown_at DATETIME NULL,
    read_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY user_id_id (user_id, id),
    KEY user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
