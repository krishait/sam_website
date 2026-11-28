-- sam_v3: indexes for queries every page runs (VIP level = sum of an account's payments, quest progress from
-- transaction_logs). Run once on the site database (jymf); each index is added only if it is not there yet,
-- so running it twice is harmless. Adding them can take a few seconds on big tables.

-- payments: Vip::totalDonated() sums by username on every page; FirstTopUp / bonuses read by user_id.
SET @x := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = 'idx_username_action');
SET @s := IF(@x = 0, 'ALTER TABLE payments ADD INDEX idx_username_action (username(64), action)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @x := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = 'idx_user_action');
SET @s := IF(@x = 0, 'ALTER TABLE payments ADD INDEX idx_user_action (user_id, action)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- transaction_logs: quests («buy in the shop», «spend GC/BC», «open cases») count an account's rows since a date.
SET @x := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaction_logs' AND INDEX_NAME = 'idx_user_action_date');
SET @s := IF(@x = 0, 'ALTER TABLE transaction_logs ADD INDEX idx_user_action_date (user_id, action_type, transaction_date)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- billnotable(_history): «spend BC» counts an account's in-game bills since a date.
SET @x := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'billnotable')
        - (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'billnotable' AND INDEX_NAME = 'idx_uid_created');
SET @s := IF(@x = 1, 'ALTER TABLE billnotable ADD INDEX idx_uid_created (uid, created_at)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @x := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'billnotable_history')
        - (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'billnotable_history' AND INDEX_NAME = 'idx_uid_created');
SET @s := IF(@x = 1, 'ALTER TABLE billnotable_history ADD INDEX idx_uid_created (uid, created_at)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
