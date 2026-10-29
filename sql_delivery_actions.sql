-- sam_v3: admin actions on a send to a character (Admin → player → item operations: «Відправити повторно» /
-- «Повернути в інвентар сайту»). Run once on the site database (jymf). Without it the buttons are hidden.
-- One row per send (rkey = 'tl:<transaction_logs.id>' or 'tlh:<transaction_logs_history.id>', like resend_log): the
-- primary key is the claim, so a send is acted on once - re-send and return exclude each other; only a failed re-send
-- (nothing or not everything reached the game) can be tried again or its rest returned.
CREATE TABLE IF NOT EXISTS delivery_actions (
    rkey VARCHAR(40) NOT NULL,
    action ENUM('resend', 'return') NOT NULL,
    status ENUM('sending', 'ok', 'failed', 'uncertain', 'returned') NOT NULL,
    quantity INT NOT NULL,
    done_qty INT NOT NULL DEFAULT 0,
    cluster INT NOT NULL DEFAULT 0,
    admin VARCHAR(64) NOT NULL DEFAULT '',
    response VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rkey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
