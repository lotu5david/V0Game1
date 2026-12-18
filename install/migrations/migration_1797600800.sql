-- Restore the two Universe 1 infrastructure entries needed by the commander facility.
ALTER TABLE `%PREFIX%planets`
  ADD COLUMN IF NOT EXISTS `government_center` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `command_center` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `planetary_shipyard` tinyint(3) unsigned NOT NULL DEFAULT 0;

INSERT INTO `%PREFIX%vars` (
  `elementID`, `universe`, `name`, `class`, `ship_type`, `onPlanetType`, `onePerPlanet`,
  `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost904`,
  `production901`, `production911`
) VALUES
(157, 1, 'government_center', 0, NULL, '1', 0, 1.50, 255, 500, 500, 500, 0, 500, NULL, '-(floor(246 * min(1, $BuildLevel) + 183.25 * max(0, min($BuildLevel, 5) - 1) + 225.4 * max(0, min($BuildLevel, 10) - 5) + 287.2 * max(0, min($BuildLevel, 15) - 10) + 369.6 * max(0, $BuildLevel - 15)))'),
(158, 1, 'command_center', 0, NULL, '1', 0, 1.90, 255, 6400, 3200, 0, 0, 800, 'min(1, $BuildLevel) * (80 + 160 * $BuildLevel)', NULL)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `class` = VALUES(`class`),
  `ship_type` = VALUES(`ship_type`),
  `onPlanetType` = VALUES(`onPlanetType`),
  `onePerPlanet` = VALUES(`onePerPlanet`),
  `factor` = VALUES(`factor`),
  `maxLevel` = VALUES(`maxLevel`),
  `cost901` = VALUES(`cost901`),
  `cost902` = VALUES(`cost902`),
  `cost903` = VALUES(`cost903`),
  `cost911` = VALUES(`cost911`),
  `cost904` = VALUES(`cost904`),
  `production901` = VALUES(`production901`),
  `production911` = VALUES(`production911`);

INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`)
SELECT 157, 1, 108, 4
WHERE NOT EXISTS (
  SELECT 1 FROM `%PREFIX%vars_requriements`
  WHERE `elementID` = 157 AND `universe` = 1 AND `requireID` = 108
);

INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`)
SELECT 158, 1, 108, 3
WHERE NOT EXISTS (
  SELECT 1 FROM `%PREFIX%vars_requriements`
  WHERE `elementID` = 158 AND `universe` = 1 AND `requireID` = 108
);
