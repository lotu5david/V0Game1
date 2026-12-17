-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- P4 miner + vacation (design 7 / 9.5).
-- Timestamps stored UTC; display Asia/Shanghai.
-- Classic users.urlaubs_modus / urlaubs_until / urlaubs_start remain for IsVacationMode readers.
-- Cutover must mirror vacation_enabled into urlaubs_* (see docs/P4_矿工与休假.md).
-- Player-facing 903 remains 氘雾; column deuterium unchanged.

CREATE TABLE IF NOT EXISTS `%PREFIX%account_play_mode` (
  `user_id` int(11) unsigned NOT NULL,
  `miner_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `miner_changed_at` datetime DEFAULT NULL,
  `vacation_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `vacation_started_at` datetime DEFAULT NULL,
  `vacation_min_end_at` datetime DEFAULT NULL,
  `vacation_ended_at` datetime DEFAULT NULL,
  `vacation_cool_until` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Hot-path denormalized flags for galaxy / battle / production joins (kept in sync by PlayMode writers at cutover).
ALTER TABLE `%PREFIX%users`
  ADD COLUMN `miner_enabled` tinyint(1) NOT NULL DEFAULT 0 AFTER `urlaubs_until`;
