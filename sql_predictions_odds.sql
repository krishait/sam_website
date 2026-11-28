-- sam_v3: guild-war predictions with odds per guild (Admin → Прогнози → «Коефіцієнти»). Run once on the site database (jymf).
-- The payout multiplier is locked into each stake when it is made; stakes made before keep the flat multiplier (NULL).
SET @x := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'predictions' AND COLUMN_NAME = 'multiplier');
SET @s := IF(@x = 0, 'ALTER TABLE predictions ADD COLUMN multiplier DECIMAL(6,2) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
