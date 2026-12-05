-- sam_v3: where queued items came from ("BattlePass", "HeroPath:40", "shop"...), for the in-game letter's title and text
-- (Domain/GameLetter.php, Domain/SendQueue.php). Applied automatically by bin/update.sh (after sql_send_queue.sql).
ALTER TABLE send_queue ADD COLUMN IF NOT EXISTS letter VARCHAR(64) NOT NULL DEFAULT '';
