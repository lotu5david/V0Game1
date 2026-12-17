-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file. Do not execute before a full logical backup and a public announcement.
-- Cutover of the live universe 1 archive (operational revision 2026-12-02, Asia/Shanghai):
--   * Three existing mineral stocks stay in metal / crystal / deuterium (1:1 as 玄铁 / 晶砂 / 氘雾).
--   * silica starts at 0. 星徽 (users.soft_currency) starts at 0.
--   * Classic fixed ships, defenses and missiles are DELETED (quantity columns set to 0).
--     No 70% refund into minerals. Not turned into blueprint / instance rows.
--   * Third mineral is 氘雾. Column name stays deuterium.
--
-- This supersedes the earlier draft that refunded 70% of unit cost. Do not add resources
-- when clearing unit columns.
--
-- Preconditions (abort unless all pass):
--   1. migration_1795700100.sql has been applied (silica / soft_currency columns exist).
--   2. No rows in %PREFIX%fleets WHERE universe=1 (recall or wait; do not delete in-flight
--      fleets in this script, to avoid leftover mission state).
--   3. No non-empty hangar queues: planets.b_hangar_id is NULL or '' for universe=1.
--   4. A conversion log table is created and a before-count snapshot is stored.
-- This script does not UPDATE vars, does not create universe 2, and does not change universe=0.

-- Example prechecks (run first, expect zeros):
--   SELECT COUNT(*) AS flying FROM `%PREFIX%fleets` WHERE `universe`=1;
--   SELECT COUNT(*) AS hangar_queues FROM `%PREFIX%planets` WHERE `universe`=1 AND `b_hangar_id` IS NOT NULL AND `b_hangar_id`<>'';

CREATE TABLE IF NOT EXISTS `%PREFIX%legacy_dismantle_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ran_at` int(11) unsigned NOT NULL,
  `universe` tinyint(3) unsigned NOT NULL,
  `planet_id` int(11) unsigned NOT NULL,
  `element_column` varchar(64) NOT NULL,
  `quantity` bigint(20) unsigned NOT NULL,
  `refund_metal` double(50,0) unsigned NOT NULL DEFAULT 0,
  `refund_crystal` double(50,0) unsigned NOT NULL DEFAULT 0,
  `refund_deuterium` double(50,0) unsigned NOT NULL DEFAULT 0,
  `refund_silica` double(50,0) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `planet` (`planet_id`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Snapshot what will be deleted (refund columns stay 0), then clear quantity columns.
-- Ships
INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'small_ship_cargo', `small_ship_cargo`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `small_ship_cargo`>0;
UPDATE `%PREFIX%planets` SET `small_ship_cargo`=0 WHERE `universe`=1 AND `small_ship_cargo`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'big_ship_cargo', `big_ship_cargo`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `big_ship_cargo`>0;
UPDATE `%PREFIX%planets` SET `big_ship_cargo`=0 WHERE `universe`=1 AND `big_ship_cargo`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'light_hunter', `light_hunter`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `light_hunter`>0;
UPDATE `%PREFIX%planets` SET `light_hunter`=0 WHERE `universe`=1 AND `light_hunter`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'heavy_hunter', `heavy_hunter`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `heavy_hunter`>0;
UPDATE `%PREFIX%planets` SET `heavy_hunter`=0 WHERE `universe`=1 AND `heavy_hunter`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'crusher', `crusher`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `crusher`>0;
UPDATE `%PREFIX%planets` SET `crusher`=0 WHERE `universe`=1 AND `crusher`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'battle_ship', `battle_ship`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `battle_ship`>0;
UPDATE `%PREFIX%planets` SET `battle_ship`=0 WHERE `universe`=1 AND `battle_ship`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'colonizer', `colonizer`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `colonizer`>0;
UPDATE `%PREFIX%planets` SET `colonizer`=0 WHERE `universe`=1 AND `colonizer`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'recycler', `recycler`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `recycler`>0;
UPDATE `%PREFIX%planets` SET `recycler`=0 WHERE `universe`=1 AND `recycler`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'spy_sonde', `spy_sonde`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `spy_sonde`>0;
UPDATE `%PREFIX%planets` SET `spy_sonde`=0 WHERE `universe`=1 AND `spy_sonde`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'bomber_ship', `bomber_ship`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `bomber_ship`>0;
UPDATE `%PREFIX%planets` SET `bomber_ship`=0 WHERE `universe`=1 AND `bomber_ship`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'solar_satelit', `solar_satelit`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `solar_satelit`>0;
UPDATE `%PREFIX%planets` SET `solar_satelit`=0 WHERE `universe`=1 AND `solar_satelit`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'destructor', `destructor`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `destructor`>0;
UPDATE `%PREFIX%planets` SET `destructor`=0 WHERE `universe`=1 AND `destructor`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'dearth_star', `dearth_star`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `dearth_star`>0;
UPDATE `%PREFIX%planets` SET `dearth_star`=0 WHERE `universe`=1 AND `dearth_star`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'battleship', `battleship`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `battleship`>0;
UPDATE `%PREFIX%planets` SET `battleship`=0 WHERE `universe`=1 AND `battleship`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'lune_noir', `lune_noir`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `lune_noir`>0;
UPDATE `%PREFIX%planets` SET `lune_noir`=0 WHERE `universe`=1 AND `lune_noir`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'ev_transporter', `ev_transporter`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `ev_transporter`>0;
UPDATE `%PREFIX%planets` SET `ev_transporter`=0 WHERE `universe`=1 AND `ev_transporter`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'star_crasher', `star_crasher`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `star_crasher`>0;
UPDATE `%PREFIX%planets` SET `star_crasher`=0 WHERE `universe`=1 AND `star_crasher`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'giga_recykler', `giga_recykler`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `giga_recykler`>0;
UPDATE `%PREFIX%planets` SET `giga_recykler`=0 WHERE `universe`=1 AND `giga_recykler`>0;

-- orbital_station is stored as a ship-like planet column in this schema
INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'orbital_station', `orbital_station`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `orbital_station`>0;
UPDATE `%PREFIX%planets` SET `orbital_station`=0 WHERE `universe`=1 AND `orbital_station`>0;

-- Classic defenses and missiles: also deleted, no refund.

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'misil_launcher', `misil_launcher`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `misil_launcher`>0;
UPDATE `%PREFIX%planets` SET `misil_launcher`=0 WHERE `universe`=1 AND `misil_launcher`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'small_laser', `small_laser`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `small_laser`>0;
UPDATE `%PREFIX%planets` SET `small_laser`=0 WHERE `universe`=1 AND `small_laser`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'big_laser', `big_laser`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `big_laser`>0;
UPDATE `%PREFIX%planets` SET `big_laser`=0 WHERE `universe`=1 AND `big_laser`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'gauss_canyon', `gauss_canyon`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `gauss_canyon`>0;
UPDATE `%PREFIX%planets` SET `gauss_canyon`=0 WHERE `universe`=1 AND `gauss_canyon`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'ionic_canyon', `ionic_canyon`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `ionic_canyon`>0;
UPDATE `%PREFIX%planets` SET `ionic_canyon`=0 WHERE `universe`=1 AND `ionic_canyon`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'buster_canyon', `buster_canyon`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `buster_canyon`>0;
UPDATE `%PREFIX%planets` SET `buster_canyon`=0 WHERE `universe`=1 AND `buster_canyon`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'small_protection_shield', `small_protection_shield`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `small_protection_shield`>0;
UPDATE `%PREFIX%planets` SET `small_protection_shield`=0 WHERE `universe`=1 AND `small_protection_shield`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'big_protection_shield', `big_protection_shield`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `big_protection_shield`>0;
UPDATE `%PREFIX%planets` SET `big_protection_shield`=0 WHERE `universe`=1 AND `big_protection_shield`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'planet_protector', `planet_protector`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `planet_protector`>0;
UPDATE `%PREFIX%planets` SET `planet_protector`=0 WHERE `universe`=1 AND `planet_protector`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'graviton_canyon', `graviton_canyon`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `graviton_canyon`>0;
UPDATE `%PREFIX%planets` SET `graviton_canyon`=0 WHERE `universe`=1 AND `graviton_canyon`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'interceptor_misil', `interceptor_misil`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `interceptor_misil`>0;
UPDATE `%PREFIX%planets` SET `interceptor_misil`=0 WHERE `universe`=1 AND `interceptor_misil`>0;

INSERT INTO `%PREFIX%legacy_dismantle_log` (`ran_at`,`universe`,`planet_id`,`element_column`,`quantity`,`refund_metal`,`refund_crystal`,`refund_deuterium`,`refund_silica`)
SELECT UNIX_TIMESTAMP(), `universe`, `id`, 'interplanetary_misil', `interplanetary_misil`, 0, 0, 0, 0
FROM `%PREFIX%planets` WHERE `universe`=1 AND `interplanetary_misil`>0;
UPDATE `%PREFIX%planets` SET `interplanetary_misil`=0 WHERE `universe`=1 AND `interplanetary_misil`>0;

-- Stocks: metal/crystal/deuterium already hold 玄铁/晶砂/氘雾 1:1. Ensure silica and 星徽 are 0 if still NULL (defaults cover new rows).
UPDATE `%PREFIX%planets` SET `silica`=0 WHERE `universe`=1 AND `silica` IS NULL;
UPDATE `%PREFIX%users` SET `soft_currency`=0 WHERE `universe`=1 AND `soft_currency` IS NULL;
