-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- Classic colonisation rules hung on classic galaxy (design 5.3 / 9.3).
-- Timestamps: abandoned_until is a Unix epoch second (same style as planets.destruyed).
-- Player-facing 903 remains 氘雾; column deuterium unchanged.
-- Cutover: run before enabling hasClassicColonisationV2 readers that SELECT these columns.

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `abandoned_until` int(11) NOT NULL DEFAULT 0 AFTER `destruyed`,
  ADD COLUMN `is_home` tinyint(1) NOT NULL DEFAULT 0 AFTER `planet_type`;

-- Backfill home flag from users.id_planet (main planet). Colonies stay 0.
UPDATE `%PREFIX%planets` p
  INNER JOIN `%PREFIX%users` u ON u.`id_planet` = p.`id`
SET p.`is_home` = 1
WHERE p.`planet_type` = 1;
