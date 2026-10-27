-- sam_v3: Admin → Overview → mass coin credit. Run once on the site database (jymf).
-- A job is the admin's choice (currency, amount, reason, who); its accounts are fixed in mass_credit_log when the job is
-- made, one row each, and a row is credited only while it is 'pending' (locked in the same transaction as the balance),
-- so a double click, a retry or two admins never credit an account twice.
CREATE TABLE IF NOT EXISTS mass_credit_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    currency VARCHAR(20) NOT NULL,
    amount INT NOT NULL,
    reason VARCHAR(200) NOT NULL,
    filters TEXT NULL,
    total INT NOT NULL DEFAULT 0,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    admin VARCHAR(64) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mass_credit_log (
    job_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'pending',
    new_balance BIGINT NULL,
    error VARCHAR(100) NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (job_id, user_id),
    KEY job_status (job_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
