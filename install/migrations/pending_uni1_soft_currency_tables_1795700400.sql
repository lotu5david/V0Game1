-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- Prerequisite: migration_1795700100.sql has been applied (users.soft_currency exists).
-- Account-level 星徽 ledger, daily command goals and milestone claims (design 3.6 / 9.1).
-- Timestamps are stored UTC; goal_date is the Asia/Shanghai calendar day.
-- Player-facing 903 remains 氘雾.

CREATE TABLE IF NOT EXISTS `%PREFIX%soft_currency_ledger` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `delta` int(11) NOT NULL,
  `balance_after` bigint(20) NOT NULL,
  `reason` varchar(32) NOT NULL,
  `ref_type` varchar(32) DEFAULT NULL,
  `ref_id` bigint(20) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id_created` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%command_goal_state` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `goal_date` date NOT NULL,
  `goal_key` varchar(32) NOT NULL,
  `progress` int(11) NOT NULL DEFAULT 0,
  `required` int(11) NOT NULL,
  `reward` int(11) NOT NULL,
  `claimed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_date_key` (`user_id`, `goal_date`, `goal_key`),
  KEY `user_date` (`user_id`, `goal_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%milestone_claim` (
  `user_id` int(11) unsigned NOT NULL,
  `milestone_key` varchar(32) NOT NULL,
  `reward` int(11) NOT NULL,
  `claimed_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`, `milestone_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%weekly_diligence_claim` (
  `user_id` int(11) unsigned NOT NULL,
  `week_monday` date NOT NULL,
  `reward` int(11) NOT NULL,
  `claimed_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`, `week_monday`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Event meta for the P0 timers (领取生产 timestamp, 电能比 window start,
-- first-login start). Pending only; do not run on the live 117 database.
CREATE TABLE IF NOT EXISTS `%PREFIX%command_goal_meta` (
  `user_id` int(11) unsigned NOT NULL,
  `goal_date` date NOT NULL,
  `k` varchar(32) NOT NULL,
  `v` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`user_id`, `goal_date`, `k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
