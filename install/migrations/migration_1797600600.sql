-- Universe 1 catalogs and columns required by Government, Commander Academy, and the VoidVerse infrastructure.
ALTER TABLE `%PREFIX%users`
  ADD COLUMN `government_network_tech` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `neural_network_tech` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `matter_compression_tech` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `robot_engineering_tech` tinyint(3) unsigned NOT NULL DEFAULT 0;

ALTER TABLE `%PREFIX%planets`
  ADD COLUMN `science_network` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `government_center` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `command_center` tinyint(3) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `planetary_shipyard` tinyint(3) unsigned NOT NULL DEFAULT 0;

INSERT INTO `%PREFIX%vars` (
  `elementID`, `universe`, `name`, `class`, `ship_type`, `onPlanetType`, `onePerPlanet`,
  `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost904`,
  `production901`, `production911`
) VALUES
(137, 1, 'matter_compression_tech', 100, NULL, '1', 0, 1.58, 255, 0, 30000, 12500, 0, 30000, NULL, NULL),
(139, 1, 'neural_network_tech', 100, NULL, '1', 0, 1.75, 255, 0, 2400000, 1600000, 0, 1200000, NULL, NULL),
(149, 1, 'government_network_tech', 100, NULL, '1', 0, 2.05, 255, 96000, 32000, 12000, 0, 64000, NULL, NULL),
(152, 1, 'robot_engineering_tech', 100, NULL, '1', 0, 2.25, 255, 800, 2400, 200, 0, 1600, NULL, NULL),
(156, 1, 'science_network', 0, NULL, '1', 0, 1.90, 255, 2000, 1000, 0, 0, 500, NULL, NULL),
(157, 1, 'government_center', 0, NULL, '1', 0, 1.50, 255, 500, 500, 500, 0, 500, NULL, '-(floor(246 * min(1, $BuildLevel) + 183.25 * max(0, min($BuildLevel, 5) - 1) + 225.4 * max(0, min($BuildLevel, 10) - 5) + 287.2 * max(0, min($BuildLevel, 15) - 10) + 369.6 * max(0, $BuildLevel - 15)))'),
(158, 1, 'command_center', 0, NULL, '1', 0, 1.90, 255, 6400, 3200, 0, 0, 800, 'min(1, $BuildLevel) * (80 + 160 * $BuildLevel)', NULL),
(159, 1, 'planetary_shipyard', 0, NULL, '1', 0, 2.00, 255, 6000, 1200, 0, 0, 1200, NULL, NULL);

INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`) VALUES
(137, 1, 113, 10),
(137, 1, 108, 6),
(139, 1, 132, 6),
(139, 1, 113, 22),
(139, 1, 108, 20),
(149, 1, 108, 7),
(149, 1, 142, 2),
(149, 1, 144, 2),
(152, 1, 108, 4),
(152, 1, 113, 3),
(157, 1, 108, 4),
(158, 1, 108, 3);
