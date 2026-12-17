-- P0 additive schema for the play redesign (2026-12-02, Asia/Shanghai).
-- Additive only: keep metal/crystal/deuterium columns; add silica* and soft_currency.
-- PHP may alias 903 as deut; the database column remains deuterium.
-- Do not UPDATE vars universe=0 formulas. Do not create universe 2. Do not rename columns.
-- This file does not insert universe=1 formula overlays and does not convert live stocks or ships.
-- Those pending scripts must not run on the live 117 database until a full backup and a public announcement.
-- Shared new columns have defaults so an un-deployed schema change does not by itself rewrite universe 1 gameplay.
-- Third mineral, player-facing: 氘雾 (never 氖雾).

-- vars: 904 cost / production / storage slots (universe=0 rows stay at 0 / NULL; formulas unchanged)
ALTER TABLE `%PREFIX%vars`
  ADD COLUMN `cost904` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `cost911`;

ALTER TABLE `%PREFIX%vars`
  ADD COLUMN `production904` varchar(255) DEFAULT NULL AFTER `production911`;

ALTER TABLE `%PREFIX%vars`
  ADD COLUMN `storage904` varchar(255) DEFAULT NULL AFTER `storage903`;

-- planets: fourth mineral stock, cache, bonus, fractional carry, warehouse shares, new buildings
ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica` double(50,6) unsigned NOT NULL DEFAULT 0.000000 AFTER `deuterium_bonus_percent`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica_perhour` double(50,6) NOT NULL DEFAULT 0.000000 AFTER `silica`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica_max` double(50,0) unsigned NOT NULL DEFAULT 0 AFTER `silica_perhour`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica_bonus_percent` float(5,3) unsigned NOT NULL DEFAULT 0 AFTER `silica_max`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `metal_frac` double(12,10) unsigned NOT NULL DEFAULT 0 AFTER `silica_bonus_percent`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `crystal_frac` double(12,10) unsigned NOT NULL DEFAULT 0 AFTER `metal_frac`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `deuterium_frac` double(12,10) unsigned NOT NULL DEFAULT 0 AFTER `crystal_frac`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica_frac` double(12,10) unsigned NOT NULL DEFAULT 0 AFTER `deuterium_frac`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `store_share_metal` tinyint(3) unsigned NOT NULL DEFAULT 40 AFTER `silica_frac`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `store_share_crystal` tinyint(3) unsigned NOT NULL DEFAULT 30 AFTER `store_share_metal`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `store_share_deuterium` tinyint(3) unsigned NOT NULL DEFAULT 20 AFTER `store_share_crystal`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `store_share_silica` tinyint(3) unsigned NOT NULL DEFAULT 10 AFTER `store_share_deuterium`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica_mine` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `deuterium_sintetizer`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `resource_bunker` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `deuterium_store`;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `silica_mine_porcent` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL DEFAULT '10' AFTER `deuterium_sintetizer_porcent`;

-- users: account-level 星徽 (per universe user row, not on accounts) and 物质分离 tech level
ALTER TABLE `%PREFIX%users`
  ADD COLUMN `soft_currency` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `market_sales`;

ALTER TABLE `%PREFIX%users`
  ADD COLUMN `matter_separation_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `fuel_efficiency_tech`;

-- fleets / logs: silica cargo (星徽 is never loaded onto a fleet)
ALTER TABLE `%PREFIX%fleets`
  ADD COLUMN `resource_silica` double(50,0) unsigned NOT NULL DEFAULT 0 AFTER `resource_deuterium`;

ALTER TABLE `%PREFIX%log_fleets`
  ADD COLUMN `resource_silica` double(50,0) unsigned NOT NULL DEFAULT 0 AFTER `resource_deuterium`;

ALTER TABLE `%PREFIX%log_fleets`
  ADD COLUMN `gained_silica` double(50,0) unsigned NOT NULL DEFAULT 0 AFTER `gained_deuterium`;

-- planet_data: independent silica position bonus (0.90–1.15 rolled later in registration code)
ALTER TABLE `%PREFIX%planet_data`
  ADD COLUMN `silicaBonusPercent` float DEFAULT NULL AFTER `deuteriumBonusPercent`;

-- Empty instance tables for P1. One row per ship and one row per turret/defense.
-- Do not use a quantity column. equipment_json is reserved and stays empty this phase.
-- Inventory and planet defense stay one unit per row. Battlerust may temporarily aggregate
-- unmodified units that share a snapshot, then split back; stocks must not be merged.
CREATE TABLE IF NOT EXISTS `%PREFIX%ship_units` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` tinyint(3) unsigned NOT NULL,
  `owner_id` int(11) unsigned NOT NULL,
  `planet_id` int(11) unsigned DEFAULT NULL,
  `fleet_id` bigint(20) unsigned DEFAULT NULL,
  `design_id` int(11) unsigned DEFAULT NULL,
  `design_hash` char(64) NOT NULL DEFAULT '',
  `hull_key` varchar(32) NOT NULL DEFAULT '',
  `stats_snapshot_json` json DEFAULT NULL,
  `cost_json` json DEFAULT NULL,
  `equipment_json` json DEFAULT NULL,
  `created_at` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `owner` (`universe`, `owner_id`),
  KEY `planet` (`planet_id`),
  KEY `fleet` (`fleet_id`),
  KEY `design_hash` (`design_hash`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%defense_units` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` tinyint(3) unsigned NOT NULL,
  `owner_id` int(11) unsigned NOT NULL,
  `planet_id` int(11) unsigned NOT NULL,
  `design_id` int(11) unsigned DEFAULT NULL,
  `design_hash` char(64) NOT NULL DEFAULT '',
  `turret_key` varchar(32) NOT NULL DEFAULT '',
  `stats_snapshot_json` json DEFAULT NULL,
  `cost_json` json DEFAULT NULL,
  `equipment_json` json DEFAULT NULL,
  `created_at` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `planet` (`planet_id`),
  KEY `owner` (`universe`, `owner_id`),
  KEY `design_hash` (`design_hash`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
