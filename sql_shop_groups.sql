-- sam_v3: an item's own group (sub-category) inside its shop and in the inventory. Run once on the site database (jymf);
-- running it again changes nothing. Before it every item is grouped by its type in the game (equipment, gems, materials ...)
-- and site items go to «Предмети сайту»; after it Admin → Магазин can put single items into other groups (skins, runes ...).
-- item_group: a group key from Admin → Магазин → Категорії → Групи; NULL = the game type.
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS item_group VARCHAR(30) NULL DEFAULT NULL COMMENT 'Група предмета (NULL = тип з гри)';
