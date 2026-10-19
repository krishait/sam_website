SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `gift_code` (
  `card_num` varchar(25) NOT NULL,
  `title` varchar(45) NOT NULL,
  `content` varchar(128) NOT NULL,
  `itemid` varchar(50) NOT NULL,
  `item_num` int(11) NOT NULL DEFAULT 0,
  `serverid` int(11) NOT NULL DEFAULT 1,
  `userid` int(11) DEFAULT 0,
  `roleid` int(11) DEFAULT 0,
  `used_max` int(11) DEFAULT 0,
  `used_count` int(11) DEFAULT 0,
  `time_expired` int(11) DEFAULT 0,
  `exp` int(11) DEFAULT 0,
  `gold` int(11) DEFAULT 0,
  `ydiamond` int(11) DEFAULT 0,
  `bdiamon` int(11) DEFAULT 0,
  `vipexp` int(11) DEFAULT 0,
  `type` int(11) DEFAULT 0,
  `create_date` date NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `gift_logs` (
  `LogID` int(11) NOT NULL,
  `card_num` varchar(200) NOT NULL,
  `userid` varchar(20) NOT NULL,
  `roleid` bigint(20) NOT NULL DEFAULT 0,
  `serverid` int(15) DEFAULT NULL,
  `itemid` varchar(255) DEFAULT NULL,
  `count` int(255) DEFAULT NULL,
  `time` datetime DEFAULT NULL,
  `ip` varchar(255) DEFAULT NULL,
  `exp` int(11) DEFAULT 0,
  `gold` int(11) DEFAULT 0,
  `ydiamond` int(11) DEFAULT 0,
  `bdiamond` int(11) DEFAULT 0,
  `vipexp` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `mass_mail_jobs` (
  `id` int(11) NOT NULL,
  `server_id` int(11) NOT NULL,
  `status` enum('pending','in_progress','completed','failed') NOT NULL DEFAULT 'pending',
  `control_status` enum('running','paused','stopped') NOT NULL DEFAULT 'running',
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload`)),
  `total_players` int(11) NOT NULL DEFAULT 0,
  `processed_players` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `mass_mail_log` (
  `id` int(11) NOT NULL,
  `job_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `status` enum('success','failed','no_response') NOT NULL,
  `response_data` varchar(255) DEFAULT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

ALTER TABLE `gift_code`
  ADD PRIMARY KEY (`card_num`);

ALTER TABLE `gift_logs`
  ADD PRIMARY KEY (`LogID`);

ALTER TABLE `mass_mail_jobs`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `mass_mail_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `job_id_index` (`job_id`);

ALTER TABLE `gift_logs`
  MODIFY `LogID` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `mass_mail_jobs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `mass_mail_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

SET FOREIGN_KEY_CHECKS = 1;
