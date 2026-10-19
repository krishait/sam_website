SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `account_deletion_queue` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `delete_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `auth_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(128) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `ban_history` (
  `id` int(11) NOT NULL,
  `userId` varchar(100) NOT NULL,
  `username` text NOT NULL,
  `action` text NOT NULL,
  `message` text DEFAULT NULL,
  `banType` varchar(20) DEFAULT NULL,
  `ban_until` datetime DEFAULT NULL,
  `chatban_until` datetime DEFAULT NULL,
  `admin` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `billnotable` (
  `id` int(11) NOT NULL,
  `billno` varchar(64) DEFAULT NULL COMMENT 'ID покупки',
  `uid` varchar(64) DEFAULT NULL COMMENT 'ID акаунта гри',
  `playerid` varchar(64) DEFAULT NULL COMMENT 'ID персонажа',
  `gameid` varchar(16) DEFAULT NULL COMMENT 'ID гри',
  `channelid` varchar(16) DEFAULT NULL COMMENT 'ID способу покупки',
  `cpsid` varchar(64) DEFAULT NULL COMMENT 'ID серверу',
  `goodsid` varchar(64) DEFAULT NULL COMMENT 'Товар',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Час покупки',
  `money` varchar(255) DEFAULT NULL COMMENT 'Ціна товару (Якщо значення NULL то у користувача не вистачило монет на покупку)',
  `coinsleft` varchar(255) DEFAULT NULL COMMENT 'Залишок монет (Якщо значення NULL то у користувача не вистачило монет на покупку)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0=pending, 1=success',
  `bonus_sent` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0=бонус не видано, 1=видано',
  `retry_count` int(11) NOT NULL DEFAULT 0 COMMENT 'Кількість спроб повторної відправки'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `billnotable_history` (
  `id` int(11) NOT NULL,
  `billno` varchar(64) DEFAULT NULL COMMENT 'ID покупки',
  `uid` varchar(64) DEFAULT NULL COMMENT 'ID акаунта гри',
  `playerid` varchar(64) DEFAULT NULL COMMENT 'ID персонажа',
  `gameid` varchar(16) DEFAULT NULL COMMENT 'ID гри',
  `channelid` varchar(16) DEFAULT NULL COMMENT 'ID способу покупки',
  `cpsid` varchar(64) DEFAULT NULL COMMENT 'ID серверу',
  `goodsid` varchar(64) DEFAULT NULL COMMENT 'Товар',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Час покупки',
  `money` varchar(255) DEFAULT NULL COMMENT 'Ціна товару (Якщо значення NULL то у користувача не вистачило монет на покупку)',
  `coinsleft` varchar(255) DEFAULT NULL COMMENT 'Залишок монет (Якщо значення NULL то у користувача не вистачило монет на покупку)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0=pending, 1=success',
  `bonus_sent` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0=бонус не видано, 1=видано',
  `retry_count` int(11) NOT NULL DEFAULT 0 COMMENT 'Кількість спроб повторної відправки'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `characters` (
  `CharacterId` varchar(255) NOT NULL,
  `HostPlayerName` varchar(255) DEFAULT uuid(),
  `CharacterName` varchar(255) DEFAULT NULL,
  `HostPlayerFightPower` varchar(255) DEFAULT NULL,
  `CharacterBattleVallue` varchar(255) DEFAULT NULL,
  `HostPlayerLevel` varchar(10) DEFAULT NULL,
  `Level` varchar(10) DEFAULT NULL,
  `Gender` varchar(10) DEFAULT NULL,
  `ServerAddress` varchar(255) DEFAULT NULL,
  `ServerName` varchar(255) DEFAULT NULL,
  `LastLoginTime` varchar(255) DEFAULT NULL,
  `AccountID` varchar(255) DEFAULT NULL,
  `AccountName` varchar(255) DEFAULT NULL,
  `Password` varchar(255) DEFAULT NULL,
  `ServerClusterId` varchar(255) NOT NULL,
  `CreateTime` varchar(255) DEFAULT NULL,
  `InstanceLineId` varchar(255) DEFAULT NULL,
  `TeamId` varchar(255) DEFAULT NULL,
  `Weapon` varchar(255) DEFAULT NULL,
  `WorldTid` varchar(255) DEFAULT NULL,
  `SkinId` varchar(255) DEFAULT NULL,
  `PositionX` varchar(255) DEFAULT NULL,
  `PositionY` varchar(255) DEFAULT NULL,
  `PositionZ` varchar(255) DEFAULT NULL,
  `CharacterStatus` varchar(10) DEFAULT NULL,
  `HostPlayerWing` varchar(255) DEFAULT NULL,
  `HostPlayerCID` varchar(255) DEFAULT NULL,
  `HostPlayerHP` varchar(255) DEFAULT NULL,
  `HostPlayerMP` varchar(255) DEFAULT NULL,
  `HostPlayerCurRage` varchar(255) DEFAULT NULL,
  `HostPlayerCurShownEffectLvl` varchar(10) DEFAULT NULL,
  `HostPlayerCurShowWingID` varchar(255) DEFAULT NULL,
  `HostPlayerMarriageState` varchar(255) DEFAULT NULL,
  `HostPlayerPKLevel` varchar(10) DEFAULT NULL,
  `HostPlayerPKValue` varchar(10) DEFAULT NULL,
  `HostPlayerRenameTime` varchar(10) DEFAULT NULL,
  `HostPlayerServant` varchar(255) DEFAULT NULL,
  `HostPlayerAchievement` varchar(255) DEFAULT NULL,
  `HostPlayerAtkType` varchar(10) DEFAULT NULL,
  `HostPlayerCampFaction` varchar(255) DEFAULT NULL,
  `HostPlayerCombatVal` varchar(255) DEFAULT NULL,
  `HostPlayerFlowers` varchar(255) DEFAULT NULL,
  `HostPlayerStates` varchar(255) DEFAULT NULL,
  `GameWorldInstanceID` varchar(255) DEFAULT NULL,
  `GameWorldInstInfoName` varchar(255) DEFAULT NULL,
  `GameWorldInstInfomapHeight` varchar(255) DEFAULT NULL,
  `GameWorldInstInfomapWidth` varchar(255) DEFAULT NULL,
  `GameWorldInstInfomapPos` varchar(255) DEFAULT NULL,
  `GameWorldInstInfoleagueWarLine` varchar(10) DEFAULT NULL,
  `GameWorldInstInfoleagueWarPoint` varchar(255) DEFAULT NULL,
  `GameWorldInstInfoInstID` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `chat_groups` (
  `group_id` int(11) NOT NULL,
  `group_name` varchar(255) NOT NULL,
  `creator_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_group_members` (
  `group_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `joined_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `comments` (
  `id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,
  `post_type` enum('guid','gallery') NOT NULL,
  `user_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `comment` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `comment_reactions` (
  `id` int(11) NOT NULL,
  `comment_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `reaction_type` enum('like','dislike') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `daily_purchase_history` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `item_id` int(11) DEFAULT NULL,
  `quantity_purchased` int(11) NOT NULL DEFAULT 0,
  `purchase_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `gallery` (
  `id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT 'title',
  `description` text DEFAULT 'description',
  `media_type` enum('image','video','youtube') DEFAULT NULL,
  `media_path` varchar(255) DEFAULT NULL,
  `tab` enum('screenshots','arts','creativity','Halloween2024','videos') DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `username` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `gifts` (
  `id` int(48) NOT NULL,
  `username` text DEFAULT NULL,
  `gift_type` text DEFAULT NULL,
  `gift_value` int(11) DEFAULT NULL,
  `coins` int(11) DEFAULT NULL,
  `exp` int(11) DEFAULT NULL,
  `rechargebonus` int(11) DEFAULT NULL,
  `Date` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `giveaways` (
  `id` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `prize_pool` int(11) NOT NULL DEFAULT 10000,
  `winners_count` int(11) NOT NULL DEFAULT 5,
  `status` enum('active','processing','completed') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `giveaway_winners` (
  `id` int(11) NOT NULL,
  `giveaway_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `prize_amount` int(11) NOT NULL,
  `won_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `bought_amount` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `guids` (
  `id` int(11) NOT NULL,
  `title` varchar(256) NOT NULL DEFAULT 'title',
  `content` text NOT NULL DEFAULT 'text',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `username` varchar(256) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `gw_channel_kpi` (
  `id` int(11) NOT NULL,
  `server_name` varchar(50) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `channel_id` varchar(50) NOT NULL,
  `channel_name` varchar(50) DEFAULT NULL,
  `metric_type` enum('online','cash','new_users') NOT NULL,
  `value` bigint(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_chat_log` (
  `id` int(11) NOT NULL,
  `server_name` varchar(50) NOT NULL,
  `line_hash` varchar(40) NOT NULL COMMENT 'SHA1 hash of the raw log line',
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `chat_type` varchar(50) DEFAULT NULL,
  `roleid` bigint(20) DEFAULT NULL,
  `level` int(11) DEFAULT NULL,
  `leagueid` bigint(20) DEFAULT NULL,
  `message` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_infinite_realm_stats` (
  `server_name` varchar(50) NOT NULL,
  `id` int(11) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `roleid` bigint(20) NOT NULL,
  `level` int(11) DEFAULT NULL,
  `exp` bigint(20) DEFAULT NULL,
  `fightvalue` bigint(20) DEFAULT NULL,
  `tower_num` int(11) DEFAULT NULL,
  `tower_time` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_payments` (
  `server_name` varchar(50) NOT NULL,
  `id` int(11) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `transactionid` varchar(100) NOT NULL,
  `roleid` bigint(20) DEFAULT NULL,
  `level` int(11) DEFAULT NULL,
  `vip_level` int(11) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `currency` varchar(10) DEFAULT NULL,
  `value_received` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_player_sessions` (
  `server_name` varchar(50) NOT NULL,
  `id` int(11) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `event_type` enum('login','logout') NOT NULL,
  `roleid` bigint(20) NOT NULL,
  `openid` varchar(100) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `level` int(11) DEFAULT NULL,
  `online_time_sec` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_pvp_matches` (
  `server_name` varchar(50) NOT NULL,
  `id` int(11) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `attacker_id` bigint(20) DEFAULT NULL,
  `attacker_rank_old` int(11) DEFAULT NULL,
  `attacker_rank_new` int(11) DEFAULT NULL,
  `defender_id` bigint(20) DEFAULT NULL,
  `defender_rank_old` int(11) DEFAULT NULL,
  `defender_rank_new` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_server_kpi` (
  `id` int(11) NOT NULL,
  `server_name` varchar(50) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `current_online` int(11) DEFAULT NULL,
  `max_online_today` int(11) DEFAULT NULL,
  `current_machines` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `gw_server_status` (
  `server_name` varchar(50) NOT NULL,
  `id` int(11) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `online_users` int(11) DEFAULT NULL,
  `gameid` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 1,
  `last_attempt` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `login_history` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` varchar(255) NOT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `messages` (
  `message_id` int(11) NOT NULL,
  `sender_id` int(11) DEFAULT NULL,
  `receiver_id` int(11) DEFAULT NULL,
  `group_id` int(11) DEFAULT NULL,
  `reply_to_id` int(11) DEFAULT NULL,
  `message_text` mediumtext DEFAULT 'Error send message',
  `file_path` varchar(255) DEFAULT NULL,
  `media_url` mediumtext DEFAULT NULL,
  `timestamp` timestamp NULL DEFAULT current_timestamp(),
  `read_marker` int(10) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `username` varchar(255) DEFAULT NULL,
  `amount` int(11) DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `order_id` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `posts` (
  `id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `content` text NOT NULL DEFAULT 'test',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `username` varchar(255) DEFAULT 'Admin'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `post_reactions` (
  `id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,
  `post_type` enum('guid','gallery') NOT NULL,
  `user_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `shop_items` (
  `id` int(11) NOT NULL,
  `itemid` varchar(255) NOT NULL DEFAULT '-1' COMMENT 'ID предмету для відправки в гру',
  `name_key` varchar(50) NOT NULL COMMENT 'Ключ для перекладу назви',
  `description_key` varchar(100) NOT NULL COMMENT 'Ключ для перекладу опису',
  `icon` varchar(255) NOT NULL DEFAULT 'items/default.png' COMMENT 'Іконка предмету',
  `price` int(11) NOT NULL DEFAULT 100 COMMENT 'Ціна',
  `max_stack` int(11) NOT NULL DEFAULT 1 COMMENT 'Максимум предметів в одному слоту як в магазині так і в інвентарі',
  `category` enum('equipment','gems','blessings','spirits','cores','runes','skins','souvenirs','estates','vipshop','other','siteitem','test') NOT NULL COMMENT 'Категорії',
  `is_visible` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 - видно, 0 - приховано',
  `is_visible_in_shop` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 - видно в магазині, 0 - приховано',
  `is_visible_in_inventory` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 - видно в інвентарі, 0 - приховано',
  `can_be_sent_to_char` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 - можна відправляти, 0 - заборонено',
  `daily_limit` int(11) NOT NULL DEFAULT 0 COMMENT '0 - без ліміту',
  `allowed_currencies` varchar(255) NOT NULL DEFAULT 'goldcoins,coins,coins2,coins3,coins4,coins5' COMMENT 'Дозволені валюти через кому',
  `quantity_per_price` int(11) NOT NULL DEFAULT 1 COMMENT 'Кількість предметів, які гравець отримує за вказану ціну',
  `rarity` varchar(20) NOT NULL DEFAULT 'common' COMMENT 'common, uncommon, rare, epic, legendary, mythic, overlord',
  `can_sell` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Дата та час додавання предмету'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `transaction_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `character_id` varchar(255) DEFAULT NULL,
  `item_id` int(11) NOT NULL,
  `item_ingame_id` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL,
  `action_type` enum('purchase','send_to_char','case_open','sell','admin_penalty','direct_pvp_send','admin_recovery') NOT NULL,
  `server_response` varchar(255) DEFAULT NULL,
  `currency_used` varchar(20) DEFAULT NULL,
  `price_paid` int(11) DEFAULT NULL,
  `transaction_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_restored` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = предмети повернуто'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `transaction_logs_history` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `character_id` varchar(255) DEFAULT NULL,
  `item_id` int(11) NOT NULL,
  `item_ingame_id` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL,
  `action_type` enum('purchase','send_to_char','case_open','sell','admin_penalty','direct_pvp_send','admin_recovery') NOT NULL,
  `server_response` varchar(255) DEFAULT NULL,
  `currency_used` varchar(20) DEFAULT NULL,
  `price_paid` int(11) DEFAULT NULL,
  `transaction_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_restored` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = предмети повернуто'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `typing_status` (
  `user_id` int(11) NOT NULL,
  `typing_to` int(11) NOT NULL,
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `user` (
  `id` int(11) NOT NULL,
  `userId` varchar(100) DEFAULT NULL COMMENT 'UID користувача',
  `username` varchar(100) DEFAULT NULL COMMENT 'Логін користувача',
  `password` varchar(60) DEFAULT NULL COMMENT 'Пароль в вигляді хешу',
  `email` varchar(50) DEFAULT NULL COMMENT 'Електронна пошта',
  `google_id` varchar(255) DEFAULT NULL COMMENT 'ID гугл',
  `telegram_id` varchar(255) DEFAULT NULL COMMENT 'ID телаграм',
  `verified` int(11) NOT NULL DEFAULT 1 COMMENT 'Верифікація (0 ні, 1 так)',
  `ban` int(2) DEFAULT 0 COMMENT 'Блок акаунту (0 ні, 1 так)',
  `ban_until` datetime DEFAULT NULL COMMENT 'Час закінчення блокування',
  `chatban` int(2) DEFAULT NULL COMMENT 'Блок чату (0 ні, 1 так)',
  `chatban_until` datetime DEFAULT NULL COMMENT 'Час закінчення блокування чату',
  `usertype` int(2) NOT NULL DEFAULT 1 COMMENT 'Тип користувача (1 гравець, 2 адміністратор, 3 заморожений гравець, 4 модератор)',
  `trn_date` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Час створення акаунту',
  `message` text DEFAULT NULL COMMENT 'Повідомлення (наприклад останньої причини блокування)',
  `realName` varchar(80) DEFAULT NULL COMMENT 'Додатковий нікнейм який можна змінювати',
  `photo` varchar(100) DEFAULT 'uploads/player_m.gif' COMMENT 'Шлях до файлу аватарки',
  `mobilenumber` varchar(40) DEFAULT '+ 000-000-00-00' COMMENT 'Номер телефону (не використовується)',
  `timerecharge` datetime DEFAULT NULL COMMENT 'Час останнього нарахування бонусних монет',
  `token_deprecated` varchar(512) DEFAULT NULL,
  `regist_token` varchar(100) DEFAULT NULL COMMENT 'Токен верифікації email',
  `regist_token_expiry` varchar(100) DEFAULT NULL COMMENT 'Час закінчення токену верифікації email',
  `reset_token` text DEFAULT NULL COMMENT 'Токен скидання паролю',
  `reset_token_expiry` varchar(100) DEFAULT NULL COMMENT 'Час закінчення токену скидання паролю',
  `last_reset_request` datetime DEFAULT NULL,
  `lang` varchar(10) NOT NULL DEFAULT 'en' COMMENT 'Мова користувача',
  `premium` int(2) DEFAULT 0 COMMENT 'Преміум: 0 не активний, 1 активний',
  `premium_until` datetime DEFAULT NULL COMMENT 'Час закінчення преміума',
  `bonus_svr` int(5) NOT NULL DEFAULT 1 COMMENT 'ID сервера для отримання безкоштовних монет',
  `notify_on_new_login` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Сповіщати про вхід з нового IP? 1=Так, 0=Ні',
  `two_factor_method` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Метод 2FA: 0=Вимкнено, 1=Email, 2=Authenticator',
  `two_factor_code` varchar(10) DEFAULT NULL COMMENT 'Одноразовий 2FA код',
  `two_factor_expiry` datetime DEFAULT NULL COMMENT 'Час життя 2FA коду',
  `two_factor_secret` text DEFAULT NULL COMMENT 'Зашифрований секретний ключ для TOTP'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=COMPACT;

CREATE TABLE `user_balances` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL COMMENT 'UserID',
  `currency_type` varchar(50) NOT NULL COMMENT 'coins, coins2,  coins3,  coins4,  coins5, goldcoins',
  `balance` bigint(20) NOT NULL DEFAULT 0 COMMENT 'Баланс монет',
  `balance_check` varchar(64) DEFAULT NULL COMMENT 'SHA-256 хеш для перевірки цілісності'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `user_case_status` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `case_type` varchar(20) NOT NULL,
  `last_opened_at` datetime DEFAULT NULL,
  `available_count` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_inventory` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `buy_price` decimal(30,15) NOT NULL DEFAULT 0.000000000000000,
  `currency_type` varchar(20) NOT NULL DEFAULT 'coins'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

ALTER TABLE `account_deletion_queue`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_user_id` (`user_id`);

ALTER TABLE `auth_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_token_unique` (`token`),
  ADD KEY `idx_user_id` (`user_id`);

ALTER TABLE `ban_history`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `billnotable`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_billno` (`billno`),
  ADD KEY `idx_billnotable_uid_cluster` (`uid`,`cpsid`),
  ADD KEY `idx_daemon_status_retry` (`status`,`retry_count`),
  ADD KEY `idx_daemon_bonus` (`status`,`bonus_sent`);

ALTER TABLE `billnotable_history`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_billno` (`billno`),
  ADD KEY `idx_billnotable_uid_cluster` (`uid`,`cpsid`),
  ADD KEY `idx_daemon_status_retry` (`status`,`retry_count`),
  ADD KEY `idx_daemon_bonus` (`status`,`bonus_sent`);

ALTER TABLE `characters`
  ADD PRIMARY KEY (`CharacterId`,`ServerClusterId`),
  ADD KEY `account_id_idx` (`AccountID`);

ALTER TABLE `chat_groups`
  ADD PRIMARY KEY (`group_id`);

ALTER TABLE `chat_group_members`
  ADD PRIMARY KEY (`group_id`,`user_id`);

ALTER TABLE `comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `post_index` (`post_id`,`post_type`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `parent_id` (`parent_id`);

ALTER TABLE `comment_reactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_reaction` (`comment_id`,`user_id`),
  ADD KEY `comment_id` (`comment_id`),
  ADD KEY `user_id` (`user_id`);

ALTER TABLE `daily_purchase_history`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_item_date` (`user_id`,`item_id`,`purchase_date`);

ALTER TABLE `gallery`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `gifts`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `giveaways`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `giveaway_winners`
  ADD PRIMARY KEY (`id`),
  ADD KEY `giveaway_id` (`giveaway_id`),
  ADD KEY `user_id` (`user_id`);

ALTER TABLE `guids`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `gw_channel_kpi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_server_channel_time` (`server_name`,`channel_id`,`timestamp`);

ALTER TABLE `gw_chat_log`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_line_hash` (`line_hash`),
  ADD KEY `idx_server_role_time` (`server_name`,`roleid`,`timestamp`);

ALTER TABLE `gw_infinite_realm_stats`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_roleid_server` (`roleid`,`server_name`);

ALTER TABLE `gw_payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_txid_server` (`transactionid`,`server_name`);

ALTER TABLE `gw_player_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_roleid_server` (`roleid`,`server_name`);

ALTER TABLE `gw_pvp_matches`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `gw_server_kpi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_server_time` (`server_name`,`timestamp`);

ALTER TABLE `gw_server_status`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ip_address` (`ip_address`);

ALTER TABLE `login_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`);

ALTER TABLE `messages`
  ADD PRIMARY KEY (`message_id`),
  ADD KEY `sender_id` (`sender_id`),
  ADD KEY `receiver_id` (`receiver_id`),
  ADD KEY `group_id` (`group_id`),
  ADD KEY `reply_to_id` (`reply_to_id`);

ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_id` (`order_id`);

ALTER TABLE `posts`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `post_reactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_post_reaction` (`post_id`,`post_type`,`user_id`);

ALTER TABLE `shop_items`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `transaction_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id_idx` (`user_id`),
  ADD KEY `item_id_idx` (`item_id`),
  ADD KEY `debt_calc_idx` (`user_id`,`action_type`,`currency_used`,`item_id`);

ALTER TABLE `transaction_logs_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id_idx` (`user_id`),
  ADD KEY `item_id_idx` (`item_id`),
  ADD KEY `debt_calc_idx` (`user_id`,`action_type`,`currency_used`,`item_id`);

ALTER TABLE `typing_status`
  ADD PRIMARY KEY (`user_id`);

ALTER TABLE `user`
  ADD UNIQUE KEY `id` (`id`) USING BTREE,
  ADD UNIQUE KEY `google_id` (`google_id`),
  ADD UNIQUE KEY `email` (`email`);

ALTER TABLE `user_balances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_currency` (`user_id`,`currency_type`);

ALTER TABLE `user_case_status`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_case_type` (`user_id`,`case_type`);

ALTER TABLE `user_inventory`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_item_currency` (`user_id`,`item_id`,`currency_type`),
  ADD KEY `item_id` (`item_id`),
  ADD KEY `user_item_idx` (`user_id`,`item_id`);

ALTER TABLE `account_deletion_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `auth_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ban_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `billnotable`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `billnotable_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `chat_groups`
  MODIFY `group_id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `comment_reactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `daily_purchase_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gallery`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gifts`
  MODIFY `id` int(48) NOT NULL AUTO_INCREMENT;

ALTER TABLE `giveaways`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `giveaway_winners`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `guids`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_channel_kpi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_chat_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_infinite_realm_stats`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_player_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_pvp_matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_server_kpi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `gw_server_status`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `login_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `messages`
  MODIFY `message_id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `posts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `post_reactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `shop_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `transaction_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `user`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `user_balances`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `user_case_status`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `user_inventory`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `account_deletion_queue`
  ADD CONSTRAINT `account_deletion_queue_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `auth_tokens`
  ADD CONSTRAINT `auth_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `giveaway_winners`
  ADD CONSTRAINT `giveaway_winners_ibfk_1` FOREIGN KEY (`giveaway_id`) REFERENCES `giveaways` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `giveaway_winners_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `login_history`
  ADD CONSTRAINT `login_history_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`sender_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_balances`
  ADD CONSTRAINT `user_balances_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_case_status`
  ADD CONSTRAINT `user_case_status_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_inventory`
  ADD CONSTRAINT `user_inventory_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `user_inventory_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `shop_items` (`id`) ON DELETE CASCADE;

SET FOREIGN_KEY_CHECKS = 1;
