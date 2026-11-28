-- sam_v3: inventory «Відправити вибране» background queue (Domain/SendQueue.php, cron/send_queue.php).
-- Run once on the site database (jymf). One row per stack to send; nothing is taken from the inventory until it is sent.
CREATE TABLE IF NOT EXISTS send_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    batch CHAR(16) NOT NULL,
    slot_id INT NOT NULL,
    item_id INT NOT NULL,
    name VARCHAR(190) NOT NULL DEFAULT '',
    qty INT NOT NULL,
    sent INT NOT NULL DEFAULT 0,
    to_ref VARCHAR(64) NOT NULL,
    to_name VARCHAR(190) NOT NULL DEFAULT '',
    status VARCHAR(12) NOT NULL DEFAULT 'queued',
    note VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY user_status (user_id, status),
    KEY status_id (status, id),
    KEY batch (batch)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
