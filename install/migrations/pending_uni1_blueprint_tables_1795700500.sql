-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- Prerequisite: migration_1795700100.sql has been applied (ship_units / defense_units exist).
-- P1 blueprint assembly, hangar queue, extra slots, new level columns, and empty missile_type.
-- Does not alter the already-settled 1795700100 instance tables.
-- Building/research costs for 38/39/135/140-146 live in pending_uni1_vars_overlay_1795700200.sql (design 3.8/4.6).
-- Player-facing 903 remains 氘雾 (U+6C18). Do not rename the deuterium column.
-- Table tokens to register at cutover (still not run here):
--   %%BLUEPRINTS%%, %%BLUEPRINT_ACCOUNT%%, %%BLUEPRINT_BUILD_QUEUE%%, %%MISSILE_TYPE%%,
--   %%SHIP_UNITS%%, %%DEFENSE_UNITS%%.

-- Account extra blueprint slots (permanent, priced in 星徽).
CREATE TABLE IF NOT EXISTS `%PREFIX%blueprint_account` (
  `universe` tinyint(3) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `extra_ship_slots` int(11) unsigned NOT NULL DEFAULT 0,
  `extra_turret_slots` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`universe`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%blueprints` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `universe` tinyint(3) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `kind` varchar(16) NOT NULL,
  `hull_key` varchar(32) NOT NULL,
  `name` varchar(32) NOT NULL,
  `parts_json` json DEFAULT NULL,
  `active` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `ap_used` smallint(5) unsigned NOT NULL DEFAULT 0,
  `ap_max` smallint(5) unsigned NOT NULL DEFAULT 0,
  `stats_json` json DEFAULT NULL,
  `factory_json` json DEFAULT NULL,
  `cost_json` json DEFAULT NULL,
  `time_1x` int(11) unsigned NOT NULL DEFAULT 0,
  `design_hash` char(64) NOT NULL DEFAULT '',
  `created_at` int(11) unsigned NOT NULL DEFAULT 0,
  `updated_at` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `owner` (`universe`, `user_id`, `kind`, `active`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%blueprint_build_queue` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` tinyint(3) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `planet_id` int(11) unsigned NOT NULL,
  `blueprint_id` int(11) unsigned NOT NULL,
  `kind` varchar(16) NOT NULL,
  `hull_key` varchar(32) NOT NULL,
  `design_hash` char(64) NOT NULL DEFAULT '',
  `quantity` int(11) unsigned NOT NULL,
  `time_actual` int(11) unsigned NOT NULL,
  `time_1x` int(11) unsigned NOT NULL DEFAULT 0,
  `cost_json` json DEFAULT NULL,
  `stats_snapshot_json` json DEFAULT NULL,
  `created_at` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `planet` (`planet_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Missile types: empty table only. No seed rows, no issue, no build, no fire in P1.
CREATE TABLE IF NOT EXISTS `%PREFIX%missile_type` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `universe` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `type_key` varchar(32) NOT NULL DEFAULT '',
  `name` varchar(64) NOT NULL DEFAULT '',
  `payload_json` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uni_key` (`universe`, `type_key`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- New research level columns on users. Costs/maxLevel/requirements are in vars overlay 1795700200.
ALTER TABLE `%PREFIX%users`
  ADD COLUMN `assembly_engineering_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `matter_separation_tech`,
  ADD COLUMN `weapon_theory_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `assembly_engineering_tech`,
  ADD COLUMN `hull_structure_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `weapon_theory_tech`,
  ADD COLUMN `armor_craft_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `hull_structure_tech`,
  ADD COLUMN `propulsion_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `armor_craft_tech`,
  ADD COLUMN `energy_barrier_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `propulsion_tech`,
  ADD COLUMN `colonial_expansion_tech` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `energy_barrier_tech`;

-- orbital_shipyard is named distinctly from any classic orbital_station ship column.
-- shield_generator / orbital_shipyard level columns; costs are in vars overlay 1795700200.
ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `orbital_shipyard` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `shield_generator` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `blueprint_hangar` int(11) unsigned NOT NULL DEFAULT 0;
