<?php

declare(strict_types=1);

namespace App\Game\Core;

/**
 * Per-universe ruleset switch for the play redesign.
 *
 * Operational decision (2026-12-02, Asia/Shanghai): new rules are applied to the live universe 1.
 * Universe 2 is not created. This class is a whitelist, not a change to ROOT_UNI / UNIS_WILDCAST.
 *
 * Do not write experiments into the live database. Deploying this code and the universe=1 vars
 * overlay is a later change window, after a full backup and a public announcement.
 *
 * Player-facing name of resource 903 is 重氢 (ops rename 2026-12-07; never write 氖雾). The database column stays `deuterium`.
 * PHP may use the alias "deut" (RESOURCE_DEUT, ResourceCost::deut()).
 */
final class UniverseRuleset
{
    /** Universes that use the new economy (四矿, 星徽, unified warehouse). Currently the live universe only. */
    private const NEW_ECONOMY_UNIVERSES = [1];

    public const PLAYER_NAME_METAL = '金属';
    public const PLAYER_NAME_CRYSTAL = '晶体';
    public const PLAYER_NAME_DEUT = '重氢';
    public const PLAYER_NAME_SILICA = '硅尘';
    public const PLAYER_NAME_ENERGY = '电能';
    public const PLAYER_NAME_SOFT = '星徽';

    /** Default warehouse shares, must sum to 100. Each share has a minimum of 5 and a step of 1. */
    public const STORE_SHARE_DEFAULT = [
        RESOURCE_METAL => 40,
        RESOURCE_CRYSTAL => 30,
        RESOURCE_DEUT => 20,
        RESOURCE_SILICA => 10,
    ];

    public const STORE_SHARE_MIN = 5;
    public const STORE_SHARE_STEP = 1;

    public const PLANET_BONUS_MIN = 0.90;
    public const PLANET_BONUS_MAX = 1.15;
    public const MINER_BONUS = 1.08;
    /** Design 7.1: close-miner cooldown (seconds). */
    public const MINER_CLOSE_COOLDOWN_SECONDS = 86400; // 24h
    /** Design 7.1 / 3.5 loot share of stock outside bunker. */
    public const LOOT_TAKE_NORMAL = 0.5;
    public const LOOT_TAKE_MINER = 0.2;
    /** Design 7.2: shortest vacation. Classic vmode_min_time default is 48h — not used on this path. */
    public const VACATION_MIN_SECONDS = 259200; // 72h
    /** Design 7.2: re-entry cooldown from leave moment. */
    public const VACATION_REENTRY_COOLDOWN_SECONDS = 432000; // 5 * 86400
    /** Design 5.3: abandon-colony coordinate cooldown (seconds). Soft-delete destruyed matches this on new-economy path. */
    public const ABANDON_COOLDOWN_SECONDS = 172800; // 48h
    public const PLANET_RADIATION_ENERGY = 20;

    public const OPENING_METAL = 1000;
    public const OPENING_CRYSTAL = 500;
    public const OPENING_DEUT = 0;
    public const OPENING_SILICA = 0;
    public const OPENING_SOFT_CURRENCY = 0;

    /** Warehouse total capacity base; level starts at 0: floor(40000 * 1.55^level). */
    public const WAREHOUSE_BASE = 40000;
    public const WAREHOUSE_FACTOR = 1.55;

    public const BUNKER_PROTECT_BASE = 8000;
    public const BUNKER_PROTECT_FACTOR = 1.60;

    public const RELIEF_DAYS = 7;
    public const RELIEF_WAREHOUSE_FACTOR = 4;
    public const RELIEF_BUNKER_FACTOR = 2;
    public const RELIEF_TIMEZONE = 'Asia/Shanghai';

    public const POINTS_PER_RESOURCES = 1000;

    /** 1x energy / warehouse / bunker costs: [cost901, cost902, cost903, cost904, index]. Level-1 cost, then floor(base * index^(level-1)). */
    public const STRUCTURE_COSTS = [
        4 => ['cost901' => 50, 'cost902' => 20, 'cost903' => 0, 'cost904' => 0, 'index' => 1.50],
        12 => ['cost901' => 120, 'cost902' => 40, 'cost903' => 25, 'cost904' => 0, 'index' => 1.60],
        22 => ['cost901' => 2000, 'cost902' => 1000, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00],
        36 => ['cost901' => 8000, 'cost902' => 4000, 'cost903' => 0, 'cost904' => 0, 'index' => 1.80],
    ];

    /** 1x mine parameters: element id => [base, factor, energyBase, energyFactor, cost901, cost902, cost903, cost904, costIndex]. */
    public const MINES = [
        1 => ['base' => 50, 'factor' => 1.25, 'energy' => 8, 'energy_factor' => 1.18, 'cost901' => 60, 'cost902' => 15, 'cost903' => 0, 'cost904' => 0, 'index' => 1.50],
        2 => ['base' => 35, 'factor' => 1.25, 'energy' => 10, 'energy_factor' => 1.18, 'cost901' => 48, 'cost902' => 24, 'cost903' => 0, 'cost904' => 0, 'index' => 1.55],
        3 => ['base' => 20, 'factor' => 1.25, 'energy' => 12, 'energy_factor' => 1.18, 'cost901' => 150, 'cost902' => 50, 'cost903' => 0, 'cost904' => 0, 'index' => 1.50],
        5 => ['base' => 8, 'factor' => 1.22, 'energy' => 16, 'energy_factor' => 1.18, 'cost901' => 80, 'cost902' => 60, 'cost903' => 20, 'cost904' => 0, 'index' => 1.60],
    ];

    public function __construct(private int $universe) {}

    public static function for(int $universe): self
    {
        return new self($universe);
    }

    public function universe(): int
    {
        return $this->universe;
    }

    /** Whether this universe uses the redesigned economy (four minerals, emblem, unified warehouse). */
    public function hasNewEconomy(): bool
    {
        return in_array($this->universe, self::NEW_ECONOMY_UNIVERSES, true);
    }

    /** Blueprint shipyard and per-unit ship/turret instances. Off until P1 code is wired; the empty tables may already exist. */
    public function hasBlueprintShipyard(): bool
    {
        return false;
    }

    public function hasGalaxy3d(): bool
    {
        return false;
    }

    public function hasMarketV2(): bool
    {
        // P3 market center rides the new-economy whitelist (universe 1 in this work copy).
        return $this->hasNewEconomy();
    }

    /** P4 miner + vacation ruleset (design 7 / 9.5). Same whitelist as new economy. */
    public function hasPlayModeV2(): bool
    {
        return $this->hasNewEconomy();
    }

    /** Classic colonisation: no edge-slot gate, 48h abandon. Same whitelist. (In-transit colo fleet cap cancelled 2026-12-07.) */
    public function hasClassicColonisationV2(): bool
    {
        return $this->hasNewEconomy();
    }

    /**
     * Tradable stock resources. Classic: 901/902/903. New economy adds 904.
     * The database column for 903 remains `deuterium`.
     *
     * @return list<int>
     */
    public function tradableResourceIds(): array
    {
        $ids = [RESOURCE_METAL, RESOURCE_CRYSTAL, RESOURCE_DEUT];
        if ($this->hasNewEconomy()) {
            $ids[] = RESOURCE_SILICA;
        }

        return $ids;
    }

    /**
     * Resource ids published on the element catalog `ressources` list (tradable + energy).
     *
     * @return list<int>
     */
    public function catalogResourceIds(): array
    {
        return array_merge($this->tradableResourceIds(), [RESOURCE_ENERGY]);
    }

    /**
     * Database column for a resource id. 903 is always `deuterium`, never a renamed column.
     */
    public function resourceColumn(int $resourceId): string
    {
        return match ($resourceId) {
            RESOURCE_METAL => 'metal',
            RESOURCE_CRYSTAL => 'crystal',
            RESOURCE_DEUT => 'deuterium',
            RESOURCE_ENERGY => 'energy',
            RESOURCE_SILICA => 'silica',
            default => '',
        };
    }

    /** PHP-side alias: 903 is "deut". */
    public function phpAlias(int $resourceId): string
    {
        return match ($resourceId) {
            RESOURCE_METAL => 'metal',
            RESOURCE_CRYSTAL => 'crystal',
            RESOURCE_DEUT => 'deut',
            RESOURCE_ENERGY => 'energy',
            RESOURCE_SILICA => 'silica',
            default => '',
        };
    }

    /** Locked player-facing Chinese name. 903 is 重氢. */
    public function playerName(int $resourceId): string
    {
        return match ($resourceId) {
            RESOURCE_METAL => self::PLAYER_NAME_METAL,
            RESOURCE_CRYSTAL => self::PLAYER_NAME_CRYSTAL,
            RESOURCE_DEUT => self::PLAYER_NAME_DEUT,
            RESOURCE_ENERGY => self::PLAYER_NAME_ENERGY,
            RESOURCE_SILICA => self::PLAYER_NAME_SILICA,
            default => '',
        };
    }

    public function softCurrencyPlayerName(): string
    {
        return self::PLAYER_NAME_SOFT;
    }

    /**
     * 1x hourly mine output: base * factor^(level-1). Level 0 is 0.
     * Actual output still has to be multiplied by production_speed, energy_ratio, planet_bonus, miner_bonus, cap_flag
     * in ResourceProduction (new-economy branch: App\Game\Economy\NewEconomyProduction).
     */
    public function mineOutput1x(int $elementId, int $level): float
    {
        if ($level < 1 || !isset(self::MINES[$elementId])) {
            return 0.0;
        }
        $mine = self::MINES[$elementId];

        return $mine['base'] * $mine['factor'] ** ($level - 1);
    }

    /** 1x energy use of a mine or the bunker; 0 at level 0. */
    public function structureEnergy1x(int $elementId, int $level): int
    {
        if ($level < 1) {
            return 0;
        }
        if ($elementId === RESOURCE_BUNKER) {
            return (int) floor(5 * 1.15 ** ($level - 1));
        }
        if (!isset(self::MINES[$elementId])) {
            return 0;
        }
        $mine = self::MINES[$elementId];

        return (int) floor($mine['energy'] * $mine['energy_factor'] ** ($level - 1));
    }

    public function solarEnergy1x(int $level): int
    {
        return $level < 1 ? 0 : (int) floor(24 * 1.22 ** ($level - 1));
    }

    public function fusionEnergy1x(int $level): int
    {
        return $level < 1 ? 0 : (int) floor(40 * 1.24 ** ($level - 1));
    }

    /** Fusion deuterium use per hour at 1x. Must NOT be multiplied by production_speed. */
    public function fusionDeutUse1x(int $level): int
    {
        return $level < 1 ? 0 : (int) floor(8 * 1.20 ** ($level - 1));
    }

    /** Total warehouse capacity at a level (level may be 0). Does not multiply by production_speed. */
    public function warehouseCapacity(int $level): int
    {
        return (int) floor(self::WAREHOUSE_BASE * self::WAREHOUSE_FACTOR ** $level);
    }

    public function shareCapacity(int $total, int $percent): int
    {
        return (int) floor($total * $percent / 100);
    }

    public function bunkerProtect(int $level): int
    {
        return (int) floor(self::BUNKER_PROTECT_BASE * self::BUNKER_PROTECT_FACTOR ** $level);
    }

    /**
     * Building ids that the new-economy UI should hide (classic per-resource warehouses).
     *
     * @return list<int>
     */
    public function hiddenBuildingIds(): array
    {
        return $this->hasNewEconomy() ? [CRYSTAL_STORE, DEUTERIUM_STORE] : [];
    }

    /**
     * Both ships and turrets are one instance row per unit. They are never stacked by a quantity column.
     * Battlerust may temporarily aggregate unmodified units that share a snapshot; inventory and planet defense must not.
     */
    public function unitsArePerInstance(): bool
    {
        return true;
    }

    /**
     * One-time cost to reach $level (level starts at 1). Indexes and bases are design 3.2 / 3.3 / 3.4 / 3.5.
     *
     * @return array{cost901: int, cost902: int, cost903: int, cost904: int}
     */
    public function costToReachLevel(int $elementId, int $level): array
    {
        $row = self::MINES[$elementId] ?? self::STRUCTURE_COSTS[$elementId] ?? null;
        if ($row === null || $level < 1) {
            return ['cost901' => 0, 'cost902' => 0, 'cost903' => 0, 'cost904' => 0];
        }
        $index = $row['index'];
        $factor = $index ** ($level - 1);
        $out = [];
        foreach (['cost901', 'cost902', 'cost903', 'cost904'] as $key) {
            $out[$key] = (int) floor(($row[$key] ?? 0) * $factor);
        }

        return $out;
    }

    public function productionSpeedFromConfig(int|float $resourceMultiplier): float
    {
        return $resourceMultiplier / 2500;
    }

    public function isSilicaUnlocked(int $labLevel, int $matterSeparationLevel, int $warehouseLevel): bool
    {
        return $labLevel >= 1 && $matterSeparationLevel >= 1 && $warehouseLevel >= 2;
    }
}
