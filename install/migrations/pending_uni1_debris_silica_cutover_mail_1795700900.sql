-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- Cutover-gap fill (design 3.4 / 4.7 / 6.1, 2026-12-07 Asia/Shanghai):
--   der_silica on debris fields; cutover_start for warehouse relief; email verify token.
-- Prerequisite: migration_1795700100.sql and pending market email_verified_at column.
-- Player-facing 903 remains 氘雾 (U+6C18). Never 氖雾.

-- Battlefield silica debris (blueprints: metal/crystal/silica × fleet_debris_percentage).
ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `der_silica` double(50,0) unsigned NOT NULL DEFAULT 0 AFTER `der_crystal`;

-- Pirate bases share the same debris columns when the module table exists.
-- Ignore if the table is absent on a given install (run manually only when present):
-- ALTER TABLE `%PREFIX%pirate_bases` ADD COLUMN `der_silica` double(50,0) unsigned NOT NULL DEFAULT 0 AFTER `der_crystal`;

-- Cutover relief window: when set (d.m.Y), WarehousePolicy uses this day 00:00 Asia/Shanghai
-- instead of universe open day; not stacked with the open-day window (design 3.4).
ALTER TABLE `%PREFIX%config_universe`
  ADD COLUMN `cutover_start` text NULL;

-- Email verification mail (design 6.1): 24h token; {验证链接} replaced by the mailer.
ALTER TABLE `%PREFIX%users`
  ADD COLUMN `email_verify_token` varchar(64) DEFAULT NULL AFTER `email_verified_at`,
  ADD COLUMN `email_verify_expires_at` datetime DEFAULT NULL AFTER `email_verify_token`;
