-- sam_v3: guild war predictions with B-Coin stakes (Admin → Прогнози → «ставки B-Coins»). Run once on the site
-- database (jymf); running it again changes nothing. Old free picks (stake 0) stay and are judged as before.
ALTER TABLE predictions ADD COLUMN IF NOT EXISTS stake INT NOT NULL DEFAULT 0 COMMENT 'B-Coins of the server staked';
ALTER TABLE predictions ADD COLUMN IF NOT EXISTS payout INT NOT NULL DEFAULT 0 COMMENT 'B-Coins paid back (win: stake x multiplier, refund: stake)';
ALTER TABLE predictions MODIFY status ENUM('open', 'won', 'lost', 'refunded') NOT NULL DEFAULT 'open';
