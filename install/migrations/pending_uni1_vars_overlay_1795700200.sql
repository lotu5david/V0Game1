-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- Prerequisite: migration_1795700100.sql has been applied (cost904 / production904 / storage904 exist).
-- Prerequisite: full logical backup and a public cutover announcement.
-- Effect: inserts vars / vars_requriements rows for universe=1 only. Never UPDATE universe=0.
-- These 1x formulas must be consumed by a ResourceProduction branch (fusion deut use must not
-- be multiplied by production_speed; warehouse shares and cap_flag live in code). Do not apply
-- this overlay before that branch is ready, or universe 1 would eval new 1x strings through the
-- classic integrator (fusion consumption would be scaled by resource_multiplier).
-- Player-facing 903 remains 氘雾. Database column remains deuterium.
--
-- Abort if universe=1 vars rows already exist:
--   SELECT elementID, name FROM %PREFIX%vars WHERE universe=1;
-- After a successful run, a later rollback of just this overlay is:
--   DELETE FROM %PREFIX%vars WHERE universe=1 AND elementID IN (1,2,3,4,5,12,22,23,24,36,38,39,135,140,141,142,143,144,145,146);
--   DELETE FROM %PREFIX%vars_requriements WHERE universe=1 AND elementID IN (5,38,39,135,140,141,142,143,144,145,146);

INSERT INTO `%PREFIX%vars` (
  `elementID`, `universe`, `name`, `class`, `ship_type`, `onPlanetType`, `onePerPlanet`,
  `factor`, `maxLevel`,
  `cost901`, `cost902`, `cost903`, `cost911`, `cost904`,
  `consumption1`, `consumption2`, `consumption3`,
  `speedTech1`, `speedTech2`, `speedTech3`, `speed1`, `speed2`, `speed3`,
  `capacity`, `attack`, `defend`, `bigshield`, `stun`,
  `production901`, `production902`, `production903`, `production911`, `production904`,
  `storage901`, `storage902`, `storage903`, `storage904`,
  `max_useful_level`
) VALUES
-- 玄铁矿场 (building 1). FormulaEvaluator has no ternary; min(1, $BuildLevel) zeroes level 0.
(1, 1, 'metal_mine', 0, NULL, '1', 0, 1.50, 255,
  60, 15, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  '50 * pow(1.25, $BuildLevel - 1) * min(1, $BuildLevel)', NULL, NULL,
  '-(floor(8 * pow(1.18, $BuildLevel - 1) * min(1, $BuildLevel)))', NULL,
  NULL, NULL, NULL, NULL, 0),
(2, 1, 'crystal_mine', 0, NULL, '1', 0, 1.55, 255,
  48, 24, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, '35 * pow(1.25, $BuildLevel - 1) * min(1, $BuildLevel)', NULL,
  '-(floor(10 * pow(1.18, $BuildLevel - 1) * min(1, $BuildLevel)))', NULL,
  NULL, NULL, NULL, NULL, 0),
-- 氘雾冷凝塔: no temperature term
(3, 1, 'deuterium_sintetizer', 0, NULL, '1', 0, 1.50, 255,
  150, 50, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, '20 * pow(1.25, $BuildLevel - 1) * min(1, $BuildLevel)',
  '-(floor(12 * pow(1.18, $BuildLevel - 1) * min(1, $BuildLevel)))', NULL,
  NULL, NULL, NULL, NULL, 0),
-- 光伏阵列
(4, 1, 'solar_plant', 0, NULL, '1', 0, 1.50, 255,
  50, 20, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL,
  'floor(24 * pow(1.22, $BuildLevel - 1) * min(1, $BuildLevel))', NULL,
  NULL, NULL, NULL, NULL, 0),
-- 硅尘萃取厂 (new element, universe=1 only)
(5, 1, 'silica_mine', 0, NULL, '1', 0, 1.60, 255,
  80, 60, 20, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL,
  '-(floor(16 * pow(1.18, $BuildLevel - 1) * min(1, $BuildLevel)))',
  '8 * pow(1.22, $BuildLevel - 1) * min(1, $BuildLevel)',
  NULL, NULL, NULL, NULL, 0),
-- 聚变堆. production903 is 1x deut use; ResourceProduction must not multiply it by production_speed.
(12, 1, 'fusion_plant', 0, NULL, '1', 0, 1.60, 255,
  120, 40, 25, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, '-(floor(8 * pow(1.20, $BuildLevel - 1) * min(1, $BuildLevel)))',
  'floor(40 * pow(1.24, $BuildLevel - 1) * min(1, $BuildLevel))', NULL,
  NULL, NULL, NULL, NULL, 0),
-- 资源仓库 (reuse building 22). storage901 is the TOTAL capacity; code splits by store_share_*.
-- Level starts at 0: floor(40000 * 1.55^level).
(22, 1, 'metal_store', 0, NULL, '1,3', 0, 2.00, 255,
  2000, 1000, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  'floor(40000 * pow(1.55, $BuildLevel))', NULL, NULL, NULL, 0),
-- Hide classic crystal / deuterium warehouses
(23, 1, 'crystal_store', 0, NULL, '1,3', 0, 2.00, 0,
  0, 0, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
(24, 1, 'deuterium_store', 0, NULL, '1,3', 0, 2.00, 0,
  0, 0, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 资源地堡
(36, 1, 'resource_bunker', 0, NULL, '1', 0, 1.80, 255,
  8000, 4000, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL,
  '-(floor(5 * pow(1.15, $BuildLevel - 1) * min(1, $BuildLevel)))', NULL,
  NULL, NULL, NULL, NULL, 0),
-- 物质分离 (design 3.8 cutover fill): 400/200/0/0, index 2.00, maxLevel 1. cost911=0.
(135, 1, 'matter_separation_tech', 100, NULL, '1', 0, 2.00, 1,
  400, 200, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 装配工学 140
(140, 1, 'assembly_engineering_tech', 100, NULL, '1', 0, 2.00, 8,
  800, 400, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 武器理论 141
(141, 1, 'weapon_theory_tech', 100, NULL, '1', 0, 2.00, 20,
  800, 200, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 舰体结构 142
(142, 1, 'hull_structure_tech', 100, NULL, '1', 0, 2.00, 12,
  600, 200, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 装甲工艺 143
(143, 1, 'armor_craft_tech', 100, NULL, '1', 0, 2.00, 20,
  1000, 0, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 推进工学 144 (level 1 takes no 氘雾)
(144, 1, 'propulsion_tech', 100, NULL, '1', 0, 2.00, 20,
  400, 200, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 能量屏障 145
(145, 1, 'energy_barrier_tech', 100, NULL, '1', 0, 2.00, 20,
  200, 600, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 殖民扩张 146: hard cap 1; unlock for 拓殖舰 only, does not raise planet count
(146, 1, 'colonial_expansion_tech', 100, NULL, '1', 0, 2.00, 1,
  2000, 2000, 500, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 轨道船坞 38 (design 4.6): 4000/2000/500/400, index 2.00, max 8, no energy use
(38, 1, 'orbital_shipyard', 0, NULL, '1', 0, 2.00, 8,
  4000, 2000, 500, 0, 400,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, 0),
-- 护盾发生器 39: 2000/2000/0/0, index 1.80, max 8, energy floor(30*1.20^(level-1))
(39, 1, 'shield_generator', 0, NULL, '1', 0, 1.80, 8,
  2000, 2000, 0, 0, 0,
  NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0,
  NULL, NULL, NULL,
  '-(floor(30 * pow(1.20, $BuildLevel - 1) * min(1, $BuildLevel)))', NULL,
  NULL, NULL, NULL, NULL, 0);

-- 硅尘萃取厂 unlock: 科研枢纽 (31) 1 + 物质分离 (135) 1 + 资源仓库 (22) 2
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`) VALUES
(5, 1, 31, 1),
(5, 1, 135, 1),
(5, 1, 22, 2);

-- 物质分离 itself needs 科研枢纽 1 (research requires the lab).
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`) VALUES
(135, 1, 31, 1);

-- New research techs 140-146: 科研枢纽 1
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`) VALUES
(140, 1, 31, 1),
(141, 1, 31, 1),
(142, 1, 31, 1),
(143, 1, 31, 1),
(144, 1, 31, 1),
(145, 1, 31, 1),
(146, 1, 31, 1);

-- 轨道船坞 38: 地面船坞 4 + 物质分离 1 + 资源仓库 2
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`) VALUES
(38, 1, 21, 4),
(38, 1, 135, 1),
(38, 1, 22, 2);

-- 护盾发生器 39: 地面船坞 2 + 科研枢纽 1
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `universe`, `requireID`, `requireLevel`) VALUES
(39, 1, 21, 2),
(39, 1, 31, 1);
