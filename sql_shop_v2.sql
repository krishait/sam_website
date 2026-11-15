-- sam_v3: shop categories the admin can add, and a second price in B-Coins. Run once on the site database (jymf);
-- running it again changes nothing. Before it the shop works as before (built-in categories, one price).
-- category: was an ENUM of the built-in categories; a string lets Admin → Магазин → Категорії add new ones
-- (the existing values stay as they are).
ALTER TABLE shop_items MODIFY category VARCHAR(30) NOT NULL;

-- price_b: the price of a pack in B-Coins; NULL = the same price for every allowed currency (as before).
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS price_b INT NULL DEFAULT NULL COMMENT 'Ціна в B-Coins (NULL = як price)';
