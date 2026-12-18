<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * P1 hull and part catalog copied verbatim from design 4.2, 4.4 and 4.5.
 * Numbers and player-facing names are not rewritten here. Unlock requirements
 * live in this configuration so later planner values can change without
 * touching the validator.
 *
 * Internal keys are this game's own identifiers. Player names stay Chinese.
 */
final class AssemblyCatalog
{
    public const SLOT_HULL = 'hull';
    public const SLOT_WEAPON = 'weapon';
    public const SLOT_ARMOR = 'armor';
    public const SLOT_ENGINE = 'engine';

    /** @var list<string> */
    public const SLOTS = [self::SLOT_HULL, self::SLOT_WEAPON, self::SLOT_ARMOR, self::SLOT_ENGINE];

    public const KIND_SHIP = 'ship';
    public const KIND_TURRET = 'turret';

    public const SLOT_TECH = [
        self::SLOT_HULL => 'hull_structure',
        self::SLOT_WEAPON => 'weapon_theory',
        self::SLOT_ARMOR => 'armor_craft',
        self::SLOT_ENGINE => 'propulsion',
    ];

    public const FACTORY_TECH = [
        'structure' => 'armor_craft',
        'shield' => 'energy_barrier',
        'attack' => 'weapon_theory',
        'speed' => 'propulsion',
    ];

    public const FACTORY_PER_LEVEL = 0.02;
    public const FACTORY_LEVEL_CAP = 20;

    /** Every 2 research levels add 1 slot, starting at 1 slot from level 1, capped at hull slots_max. */
    public const SLOT_CAP_LEVELS = 2;
    public const SLOT_CAP_BASE = 1;

    public const FREE_ACTIVE_PER_KIND = 4;
    public const EXTRA_SLOT_BASE = 50;

    public const DISMANTLE_RATIO = 0.60;

    public const BUILDING_GROUND_SHIPYARD = 'ground_shipyard';
    public const BUILDING_ORBITAL_SHIPYARD = 'orbital_shipyard';
    public const BUILDING_SHIELD_GENERATOR = 'shield_generator';

    /** Classic shipyard building 21 is the ground shipyard; no cost rewrite. */
    public const BUILDING_IDS = [
        self::BUILDING_GROUND_SHIPYARD => 21,
        self::BUILDING_ORBITAL_SHIPYARD => 38,
        self::BUILDING_SHIELD_GENERATOR => 39,
    ];

    /** Building 21 = planet column `hangar` = 船坞 (menu) / 地面船坞. Not orbital_shipyard (38). */
    public const BUILDING_COLUMNS = [
        self::BUILDING_GROUND_SHIPYARD => 'hangar',
        self::BUILDING_ORBITAL_SHIPYARD => 'orbital_shipyard',
        self::BUILDING_SHIELD_GENERATOR => 'shield_generator',
    ];

    public const BUILDING_NAMES = [
        self::BUILDING_GROUND_SHIPYARD => '船坞',
        self::BUILDING_ORBITAL_SHIPYARD => '轨道船坞',
        self::BUILDING_SHIELD_GENERATOR => '护盾发生器',
    ];

    /**
     * New research ids start at 140 so they do not collide with classic techs
     * or matter_separation (135). Costs/maxLevel live in vars overlay (design 3.8).
     */
    public const TECH_IDS = [
        'assembly_engineering' => 140,
        'weapon_theory' => 141,
        'hull_structure' => 142,
        'armor_craft' => 143,
        'propulsion' => 144,
        'energy_barrier' => 145,
        'colonial_expansion' => 146,
        'matter_separation' => 135,
        'matter_compression' => 137,
    ];

    public const TECH_COLUMNS = [
        'assembly_engineering' => 'assembly_engineering_tech',
        'weapon_theory' => 'weapon_theory_tech',
        'hull_structure' => 'hull_structure_tech',
        'armor_craft' => 'armor_craft_tech',
        'propulsion' => 'propulsion_tech',
        'energy_barrier' => 'energy_barrier_tech',
        'colonial_expansion' => 'colonial_expansion_tech',
        'matter_separation' => 'matter_separation_tech',
        'matter_compression' => 'matter_compression_tech',
    ];

    public const TECH_NAMES = [
        'assembly_engineering' => '装配工学',
        'weapon_theory' => '武器理论',
        'hull_structure' => '舰体结构',
        'armor_craft' => '装甲工艺',
        'propulsion' => '推进工学',
        'energy_barrier' => '能量屏障',
        'colonial_expansion' => '殖民扩张',
        'matter_separation' => '物质分离',
        'matter_compression' => '物质压缩',
    ];

    public const EMPTY_YARD_MESSAGE = '请先在装配中创建蓝图，再下达建造订单。';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function hulls(): array
    {
        return [
            'scout' => $this->makeHull('scout', '探航艇', self::KIND_SHIP, 8, [1, 1, 1, 1], 200, 20, 10, 16000, 50, [200, 80, 20, 0], 400, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 1],
                'techs' => ['assembly_engineering' => 1],
            ]),
            'hauler' => $this->makeHull('hauler', '运载舰', self::KIND_SHIP, 10, [1, 0, 1, 1], 500, 10, 0, 8000, 5000, [600, 200, 80, 0], 800, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 2],
                'techs' => ['assembly_engineering' => 1],
            ]),
            'recycler' => $this->makeHull('recycler', '回收舰', self::KIND_SHIP, 10, [1, 0, 1, 1], 450, 20, 5, 9000, 2000, [500, 250, 80, 0], 700, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 2],
                'techs' => ['assembly_engineering' => 1],
            ]),
            'escort' => $this->makeHull('escort', '护卫舰', self::KIND_SHIP, 12, [1, 2, 2, 1], 400, 50, 40, 12000, 200, [800, 300, 100, 0], 1200, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 2],
                'techs' => ['weapon_theory' => 1],
            ]),
            'raider' => $this->makeHull('raider', '破袭舰', self::KIND_SHIP, 16, [1, 3, 2, 2], 700, 80, 90, 11000, 300, [1600, 700, 250, 20], 2400, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 4],
                'techs' => ['weapon_theory' => 3, 'propulsion' => 2],
            ]),
            'cruiser' => $this->makeHull('cruiser', '巡航舰', self::KIND_SHIP, 20, [2, 3, 3, 2], 1400, 200, 160, 9000, 600, [3500, 1600, 600, 80], 5000, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 5, self::BUILDING_ORBITAL_SHIPYARD => 1],
                'techs' => ['hull_structure' => 2, 'weapon_theory' => 4],
            ]),
            'colonizer' => $this->makeHull('colonizer', '拓殖舰', self::KIND_SHIP, 12, [1, 0, 2, 1], 800, 40, 0, 4000, 1000, [4000, 4000, 1000, 0], 8000, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 3],
                'techs' => ['colonial_expansion' => 1],
            ]),
            'battleship' => $this->makeHull('battleship', '主力舰', self::KIND_SHIP, 24, [2, 4, 4, 2], 3200, 400, 320, 6000, 800, [8000, 4000, 1500, 200], 12000, [
                'buildings' => [self::BUILDING_ORBITAL_SHIPYARD => 1],
                'techs' => ['hull_structure' => 4, 'assembly_engineering' => 3, 'armor_craft' => 3],
            ]),
            'fortress' => $this->makeHull('fortress', '堡垒舰', self::KIND_SHIP, 28, [3, 4, 5, 2], 6000, 800, 400, 3500, 1200, [16000, 8000, 3000, 500], 24000, [
                'buildings' => [self::BUILDING_ORBITAL_SHIPYARD => 3],
                'techs' => ['hull_structure' => 6, 'armor_craft' => 5],
            ]),
            'pd_turret' => $this->makeHull('pd_turret', '近防炮', self::KIND_TURRET, 8, [1, 2, 1, 0], 350, 30, 35, 0, 0, [400, 150, 0, 0], 600, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 1],
                'techs' => ['weapon_theory' => 1, 'assembly_engineering' => 1],
            ]),
            'rapid_array' => $this->makeHull('rapid_array', '速射阵', self::KIND_TURRET, 10, [1, 3, 1, 0], 300, 20, 55, 0, 0, [500, 250, 50, 0], 720, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 1],
                'techs' => ['weapon_theory' => 1, 'assembly_engineering' => 1],
            ]),
            'ion_tower' => $this->makeHull('ion_tower', '离子塔', self::KIND_TURRET, 12, [1, 2, 2, 0], 700, 120, 80, 0, 0, [900, 700, 100, 20], 1200, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 3],
                'techs' => ['weapon_theory' => 3],
            ]),
            'rail_bastion' => $this->makeHull('rail_bastion', '磁轨堡', self::KIND_TURRET, 16, [2, 3, 2, 0], 1400, 150, 180, 0, 0, [2000, 1200, 200, 80], 2400, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 3],
                'techs' => ['weapon_theory' => 3],
            ]),
            'shield_wall' => $this->makeHull('shield_wall', '盾墙', self::KIND_TURRET, 12, [2, 0, 3, 0], 2000, 600, 0, 0, 0, [800, 1200, 100, 40], 1800, [
                'buildings' => [self::BUILDING_GROUND_SHIPYARD => 2, self::BUILDING_SHIELD_GENERATOR => 1],
                'techs' => ['armor_craft' => 2],
            ]),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function parts(): array
    {
        return [
            'light_frame' => $this->makePart('light_frame', '轻骨材', self::SLOT_HULL, 2, 180, 0, 0, 0, 20, [80, 20, 0, 0], 60, ['techs' => ['assembly_engineering' => 1]]),
            'heavy_frame' => $this->makePart('heavy_frame', '重骨材', self::SLOT_HULL, 4, 450, 0, 0, -400, 0, [220, 40, 10, 0], 140, ['techs' => ['hull_structure' => 2]]),
            'dense_frame' => $this->makePart('dense_frame', '密织骨材', self::SLOT_HULL, 5, 700, 20, 0, -600, 0, [360, 80, 20, 15], 200, ['techs' => ['hull_structure' => 4], 'silica_unlocked' => true]),
            'light_cannon' => $this->makePart('light_cannon', '轻火炮', self::SLOT_WEAPON, 2, 0, 0, 28, 0, 0, [40, 60, 5, 0], 80, ['techs' => ['weapon_theory' => 1]]),
            'heavy_cannon' => $this->makePart('heavy_cannon', '重火炮', self::SLOT_WEAPON, 3, 0, 0, 55, -200, 0, [90, 120, 15, 0], 140, ['techs' => ['weapon_theory' => 3]]),
            'silica_cannon' => $this->makePart('silica_cannon', '矽晶炮', self::SLOT_WEAPON, 4, 0, 0, 85, 0, 0, [80, 160, 20, 25], 180, ['techs' => ['weapon_theory' => 5, 'matter_separation' => 1]]),
            'light_armor' => $this->makePart('light_armor', '薄甲', self::SLOT_ARMOR, 2, 80, 10, 0, 0, 0, [70, 20, 0, 0], 50, ['techs' => ['armor_craft' => 1]]),
            'composite_armor' => $this->makePart('composite_armor', '复合甲', self::SLOT_ARMOR, 3, 200, 20, 0, -200, 0, [180, 50, 10, 0], 100, ['techs' => ['armor_craft' => 3]]),
            'silica_armor' => $this->makePart('silica_armor', '矽密甲', self::SLOT_ARMOR, 4, 320, 40, 0, -300, 0, [200, 80, 15, 20], 150, ['techs' => ['armor_craft' => 5]]),
            'standard_engine' => $this->makePart('standard_engine', '常规引擎', self::SLOT_ENGINE, 2, 0, 0, 0, 0, 0, [40, 30, 30, 0], 60, ['techs' => ['propulsion' => 1]]),
            'swift_engine' => $this->makePart('swift_engine', '迅行引擎', self::SLOT_ENGINE, 3, 0, 0, 0, 3000, -20, [60, 50, 80, 0], 100, ['techs' => ['propulsion' => 3]]),
            'deep_engine' => $this->makePart('deep_engine', '深空引擎', self::SLOT_ENGINE, 4, 20, 0, 0, 5500, 0, [80, 80, 120, 10], 160, ['techs' => ['propulsion' => 5]]),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function hull(string $key): ?array
    {
        return $this->hulls()[$key] ?? null;
    }

    /**
     * Alias used when the method name would collide; keep hull() as lookup by renaming internal builder.
     *
     * @param array{0:int,1:int,2:int,3:int} $slots
     * @param array{0:int,1:int,2:int,3:int} $cost
     * @param array<string, mixed> $unlock
     * @return array<string, mixed>
     */
    private function makeHull(string $key, string $name, string $kind, int $ap, array $slots, int $structure, int $shield, int $attack, int $speed, int $cargo, array $cost, int $time1x, array $unlock): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'kind' => $kind,
            'ap' => $ap,
            'slots' => [
                self::SLOT_HULL => $slots[0],
                self::SLOT_WEAPON => $slots[1],
                self::SLOT_ARMOR => $slots[2],
                self::SLOT_ENGINE => $slots[3],
            ],
            'structure' => $structure,
            'shield' => $shield,
            'attack' => $attack,
            'speed' => $speed,
            'cargo' => $cargo,
            'cost' => $this->cost($cost),
            'time_1x' => $time1x,
            'unlock' => $unlock,
        ];
    }

    /**
     * @param array{0:int,1:int,2:int,3:int} $cost
     * @param array<string, mixed> $unlock
     * @return array<string, mixed>
     */
    private function makePart(string $key, string $name, string $slot, int $ap, int $structure, int $shield, int $attack, int $speed, int $cargo, array $cost, int $time1x, array $unlock): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'slot' => $slot,
            'ap' => $ap,
            'structure' => $structure,
            'shield' => $shield,
            'attack' => $attack,
            'speed' => $speed,
            'cargo' => $cargo,
            'cost' => $this->cost($cost),
            'time_1x' => $time1x,
            'unlock' => $unlock,
        ];
    }

    /**
     * @param array{0:int,1:int,2:int,3:int} $cost
     * @return array{metal:int,crystal:int,deut:int,silica:int}
     */
    private function cost(array $cost): array
    {
        return [
            'metal' => $cost[0],
            'crystal' => $cost[1],
            'deut' => $cost[2],
            'silica' => $cost[3],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function part(string $key): ?array
    {
        return $this->parts()[$key] ?? null;
    }

    /**
     * @param array<string, int> $techs
     */
    public function slotCap(string $slot, int $slotsMax, array $techs): int
    {
        if ($slotsMax <= 0) {
            return 0;
        }
        $techKey = self::SLOT_TECH[$slot] ?? '';
        $level = $techKey === '' ? 0 : (int) ($techs[$techKey] ?? 0);
        if ($level < 1) {
            return 0;
        }

        return min($slotsMax, intdiv($level, self::SLOT_CAP_LEVELS) + self::SLOT_CAP_BASE);
    }

    /**
     * @param array<string, int|float> $stats
     * @param array<string, int> $techs
     * @return array<string, int>
     */
    public function applyFactoryBonus(array $stats, array $techs, string $kind): array
    {
        $out = [
            'structure' => (int) ($stats['structure'] ?? 0),
            'shield' => (int) ($stats['shield'] ?? 0),
            'attack' => (int) ($stats['attack'] ?? 0),
            'speed' => (int) ($stats['speed'] ?? 0),
            'cargo' => (int) ($stats['cargo'] ?? 0),
        ];
        foreach (self::FACTORY_TECH as $stat => $techKey) {
            if ($stat === 'speed' && $kind === self::KIND_TURRET) {
                $out['speed'] = 0;
                continue;
            }
            $level = min(self::FACTORY_LEVEL_CAP, max(0, (int) ($techs[$techKey] ?? 0)));
            $mult = 1 + self::FACTORY_PER_LEVEL * $level;
            $out[$stat] = (int) round(((int) ($stats[$stat] ?? 0)) * $mult);
        }
        if ($kind === self::KIND_TURRET) {
            $out['speed'] = 0;
        }

        return $out;
    }

    public function buildTimeActual(int $time1x, int|float $shipyardSpeed): int
    {
        $speed = (float) $shipyardSpeed;
        if ($speed <= 0) {
            $speed = 1.0;
        }
        if ($time1x <= 0) {
            return 0;
        }

        // Design: 建造时间_实际 = 建造时间_1x / shipyard_speed (current server 10).
        // 1580 / 10 = 158, matching the 护卫舰 worked example (2 分 38 秒).
        return max(1, (int) round($time1x / $speed));
    }

    public function extraSlotPrice(int $nextExtraIndex): int
    {
        // n-th extra slot costs 50 * 2^(n-1); $nextExtraIndex is n starting at 1.
        if ($nextExtraIndex < 1) {
            return 0;
        }

        return self::EXTRA_SLOT_BASE * (2 ** ($nextExtraIndex - 1));
    }

    /**
     * @param array{metal:int,crystal:int,deut:int,silica:int} $cost
     * @return array{metal:int,crystal:int,deut:int,silica:int}
     */
    public function dismantleRefund(array $cost): array
    {
        $out = [];
        foreach (['metal', 'crystal', 'deut', 'silica'] as $k) {
            $out[$k] = (int) floor(((int) ($cost[$k] ?? 0)) * self::DISMANTLE_RATIO);
        }

        return $out;
    }

    public function defaultBlueprintName(string $kind, int $serial): string
    {
        $prefix = $kind === self::KIND_TURRET ? '炮' : '舰';

        return sprintf('%s-%05d', $prefix, $serial);
    }
}
