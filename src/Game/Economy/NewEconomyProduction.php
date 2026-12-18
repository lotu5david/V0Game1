<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Government\GovernmentIncome;
use App\Game\Core\UniverseRuleset;
use App\Game\Model\Planet;
use App\Game\Model\User;

/**
 * Pure new-economy production, energy, warehouse caps and per-second stock
 * integration. Numbers come from UniverseRuleset / the 2026-12-02 design.
 *
 * Classic processing techs 131-133, officer coefficients, catch-up boosts
 * and relic bonuses are intentionally absent from this path.
 *
 * prod_actual = prod_1x * production_speed * energy_ratio * planet_bonus * miner_bonus * cap_flag
 * Fusion deuterium use and energy figures are 1x (energy_multiplier only) and
 * are never multiplied by production_speed.
 */
final class NewEconomyProduction
{
    /** @var list<int> */
    public const MINERALS = [RESOURCE_METAL, RESOURCE_CRYSTAL, RESOURCE_DEUT, RESOURCE_SILICA];

    /** element id of the mine that produces each mineral */
    private const MINE_OF = [
        RESOURCE_METAL => 1,
        RESOURCE_CRYSTAL => 2,
        RESOURCE_DEUT => 3,
        RESOURCE_SILICA => 5,
    ];

    public function __construct(
        private UniverseRuleset $rules,
        private WarehousePolicy $warehouse = new WarehousePolicy(),
    ) {}

    public static function forUniverse(int $universe): self
    {
        return new self(UniverseRuleset::for($universe));
    }

    /** production_speed as used in the design: config resource_multiplier / 2500. */
    public static function productionSpeedFromConfig(int|float $resourceMultiplier): float
    {
        return $resourceMultiplier / 2500;
    }

    /** planet_bonus factor from a stored percent (0 => 1.00; -10 => 0.90; +15 => 1.15). */
    public static function planetBonusFactor(float $percent): float
    {
        $factor = 1 + $percent / 100;
        if ($factor < UniverseRuleset::PLANET_BONUS_MIN) {
            return UniverseRuleset::PLANET_BONUS_MIN;
        }
        if ($factor > UniverseRuleset::PLANET_BONUS_MAX) {
            return UniverseRuleset::PLANET_BONUS_MAX;
        }

        return $factor;
    }

    public function isSilicaUnlocked(int $labLevel, int $matterSeparationLevel, int $warehouseLevel): bool
    {
        return $labLevel >= 1 && $matterSeparationLevel >= 1 && $warehouseLevel >= 2;
    }

    /**
     * @param array<string, mixed> $input see fromPlanet()
     * @return array<string, mixed>
     */
    public function rebuild(array $input): array
    {
        $speed = (float) $input['production_speed'];
        $energyMul = (float) $input['energy_multiplier'];
        $storageMul = (float) $input['storage_multiplier'];
        $onVacation = !empty($input['vacation']);
        $governmentEffects = is_array($input['government_effects'] ?? null) ? $input['government_effects'] : [];
        $resourceProduction = max(0, 1 + (float) ($governmentEffects['resource_production_percent'] ?? 0) / 100);
        $miningEfficiency = 1 + 0.02 * (int) ($governmentEffects['mining_efficiency_levels'] ?? 0);
        $energyOutput = max(0, 1 + (float) ($governmentEffects['energy_output_percent'] ?? 0) / 100);
        $energyConsumption = max(0, 1 + (float) ($governmentEffects['energy_consumption_percent'] ?? 0) / 100);
        $storageCapacity = max(0, 1 + (float) ($governmentEffects['storage_capacity_percent'] ?? 0) / 100);
        // Vacation ends miner for production; bonus only while miner and not vacation.
        $minerBonus = (!$onVacation && !empty($input['miner'])) ? UniverseRuleset::MINER_BONUS : 1.0;
        $relief = $this->warehouse->relief((int) $input['now'], $input['open_day_start'] ?? null, $input['cutover_day_start'] ?? null);

        $shares = [
            RESOURCE_METAL => (int) $input['share_metal'],
            RESOURCE_CRYSTAL => (int) $input['share_crystal'],
            RESOURCE_DEUT => (int) $input['share_deut'],
            RESOURCE_SILICA => (int) $input['share_silica'],
        ];
        $valid = $this->warehouse->validateShares($shares);
        if ($valid === null) {
            $shares = UniverseRuleset::STORE_SHARE_DEFAULT;
        }

        $warehouseLevel = (int) $input['warehouse_level'];
        $totalCap = (int) floor(
            $this->warehouse->totalCapacity($this->rules, $warehouseLevel, $storageMul, $relief['warehouse_factor'])
            * $storageCapacity,
        );
        $caps = [];
        foreach (self::MINERALS as $id) {
            $caps[$id] = $this->warehouse->shareCapacity($this->rules, $totalCap, $shares[$id]);
        }

        $rate = static fn(int $elementId): float => max(0, min(10, (int) ($input['rate'][$elementId] ?? 10))) / 10;

        $solarLevel = (int) $input['solar_level'];
        $fusionLevel = (int) $input['fusion_level'];
        $deutStock = (float) $input['stock'][RESOURCE_DEUT] + (float) $input['frac'][RESOURCE_DEUT];
        $fusionRate = $rate(fusion_plant);
        // Design 7.2: vacation freezes four-mineral output and fusion fuel burn.
        // Energy buildings still report potential for UI; fusion is treated as off (no fuel).
        $fusionOn = !$onVacation && $fusionLevel >= 1 && $deutStock > 0 && $fusionRate > 0;
        $fusionEnergy = $fusionOn ? $this->rules->fusionEnergy1x($fusionLevel) * $fusionRate : 0.0;
        $fusionDeutUse = $fusionOn ? $this->rules->fusionDeutUse1x($fusionLevel) * $fusionRate : 0.0;

        $energyPlus = (UniverseRuleset::PLANET_RADIATION_ENERGY + $this->rules->solarEnergy1x($solarLevel) * $rate(solar_plant) + $fusionEnergy) * $energyMul * $energyOutput;

        $energyMinus = $this->rules->structureEnergy1x(RESOURCE_BUNKER, (int) $input['bunker_level']) * $energyMul * $energyConsumption;
        $governmentCenterLevel = (int) ($input['government_center_level'] ?? 0);
        $energyMinus += GovernmentIncome::energyUse($governmentCenterLevel) * $energyMul * $energyConsumption;
        foreach (self::MINE_OF as $resId => $mineId) {
            $level = (int) $input['mine_level'][$resId];
            if ($resId === RESOURCE_SILICA && !$this->isSilicaUnlocked(
                (int) $input['lab_level'],
                (int) $input['matter_separation'],
                $warehouseLevel,
            )) {
                continue;
            }
            $energyMinus += $this->rules->structureEnergy1x($mineId, $level) * $rate($mineId) * $energyMul * $energyConsumption;
        }

        $energy = (int) round($energyPlus);
        $energyUsed = (int) round($energyMinus);
        $usedAbs = abs($energyUsed);
        // 产能为 0 则四矿停产（设计 3.1）。无消费者时 energy_ratio 仍为 1，但矿场未开时产量本就是 0。
        if ($energy <= 0) {
            $energyRatio = 0.0;
        } elseif ($usedAbs > 0) {
            $energyRatio = min(1.0, $energy / $usedAbs);
        } else {
            $energyRatio = 1.0;
        }

        $perHour = [];
        $prod1x = [];
        $bonus = [
            RESOURCE_METAL => self::planetBonusFactor((float) $input['bonus_percent'][RESOURCE_METAL]),
            RESOURCE_CRYSTAL => self::planetBonusFactor((float) $input['bonus_percent'][RESOURCE_CRYSTAL]),
            RESOURCE_DEUT => self::planetBonusFactor((float) $input['bonus_percent'][RESOURCE_DEUT]),
            RESOURCE_SILICA => self::planetBonusFactor((float) $input['bonus_percent'][RESOURCE_SILICA]),
        ];
        $silicaOk = $this->isSilicaUnlocked((int) $input['lab_level'], (int) $input['matter_separation'], $warehouseLevel);
        foreach (self::MINERALS as $id) {
            $level = (int) $input['mine_level'][$id];
            $unlocked = $id !== RESOURCE_SILICA || $silicaOk;
            $one = ($unlocked && $level >= 1) ? $this->rules->mineOutput1x(self::MINE_OF[$id], $level) * $rate(self::MINE_OF[$id]) : 0.0;
            $prod1x[$id] = $one;
            // cap_flag is applied at tick time from live stock, not baked into _perhour
            if ($onVacation) {
                $perHour[$id] = 0.0;
            } else {
                $perHour[$id] = $one * $speed * $energyRatio * $bonus[$id] * $minerBonus * $resourceProduction * $miningEfficiency;
            }
        }

        $fingerprint = implode('::', [
            'ne1',
            (int) $input['mine_level'][RESOURCE_METAL], (int) ($input['rate'][1] ?? 10),
            (int) $input['mine_level'][RESOURCE_CRYSTAL], (int) ($input['rate'][2] ?? 10),
            (int) $input['mine_level'][RESOURCE_DEUT], (int) ($input['rate'][3] ?? 10),
            (int) $input['mine_level'][RESOURCE_SILICA], (int) ($input['rate'][5] ?? 10),
            $solarLevel, (int) ($input['rate'][4] ?? 10),
            $fusionLevel, (int) ($input['rate'][12] ?? 10),
            $warehouseLevel, (int) $input['bunker_level'],
            $governmentCenterLevel,
            (int) $input['lab_level'], (int) $input['matter_separation'],
            $shares[RESOURCE_METAL], $shares[RESOURCE_CRYSTAL], $shares[RESOURCE_DEUT], $shares[RESOURCE_SILICA],
            $input['bonus_percent'][RESOURCE_METAL], $input['bonus_percent'][RESOURCE_CRYSTAL],
            $input['bonus_percent'][RESOURCE_DEUT], $input['bonus_percent'][RESOURCE_SILICA],
            $speed, $energyMul, $storageMul, $minerBonus, $onVacation ? 'v1' : 'v0',
            $relief['warehouse_factor'], $relief['bunker_factor'],
            $fusionOn ? 'f1' : 'f0',
        ]);
        if ($governmentEffects !== []) {
            $fingerprint .= '::government::' . json_encode($governmentEffects);
        }

        return [
            'energy' => $energy,
            'energy_used' => $energyUsed,
            'energy_ratio' => $energyRatio,
            'fusion_on' => $fusionOn,
            'fusion_deut_use' => $fusionDeutUse,
            'prod_1x' => $prod1x,
            'per_hour' => $perHour,
            'caps' => $caps,
            'total_capacity' => $totalCap,
            'shares' => $shares,
            'relief' => $relief,
            'planet_bonus' => $bonus,
            'miner_bonus' => $minerBonus,
            'vacation' => $onVacation,
            'silica_unlocked' => $silicaOk,
            'fingerprint' => md5($fingerprint),
        ];
    }

    /**
     * Integrate $seconds of production. Stocks already at or over cap contribute 0
     * this tick (no overflow onto another mineral, stock is not confiscated).
     * Writes floor() into the integer stock and leaves the fraction in frac_*.
     * If fusion exhausts 重氢 mid-tick, the remainder is integrated with fusion off.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $precomputed rebuild() result
     * @return array<string, mixed>
     */
    public function integrate(array $input, int|float $seconds, ?array $precomputed = null): array
    {
        $seconds = max(0, (float) $seconds);
        $state = $input;
        $rebuilt = $precomputed ?? $this->rebuild($state);
        if ($seconds <= 0) {
            return $this->snapshot($state, $rebuilt, [RESOURCE_METAL => 0, RESOURCE_CRYSTAL => 0, RESOURCE_DEUT => 0, RESOURCE_SILICA => 0], false);
        }

        $fusionCollapsed = false;
        $remaining = $seconds;
        $deltas = [RESOURCE_METAL => 0.0, RESOURCE_CRYSTAL => 0.0, RESOURCE_DEUT => 0.0, RESOURCE_SILICA => 0.0];

        while ($remaining > 1e-9) {
            $chunk = $remaining;
            if ($rebuilt['fusion_on'] && $rebuilt['fusion_deut_use'] > 0) {
                $deutPerHour = $this->netDeutPerHour($state, $rebuilt);
                if ($deutPerHour < 0) {
                    $deutNow = (float) $state['stock'][RESOURCE_DEUT] + (float) $state['frac'][RESOURCE_DEUT];
                    if ($deutNow <= 0) {
                        $state['stock'][RESOURCE_DEUT] = 0;
                        $state['frac'][RESOURCE_DEUT] = 0.0;
                        $rebuilt = $this->rebuild($state);
                        $fusionCollapsed = true;
                        continue;
                    }
                    $timeToEmpty = $deutNow / (-$deutPerHour) * 3600;
                    if ($timeToEmpty < $chunk) {
                        $chunk = $timeToEmpty;
                    }
                }
            }

            $step = $this->applyChunk($state, $rebuilt, $chunk);
            foreach (self::MINERALS as $id) {
                $deltas[$id] += $step['delta'][$id];
                $state['stock'][$id] = $step['stock'][$id];
                $state['frac'][$id] = $step['frac'][$id];
            }
            $remaining -= $chunk;
            if ($rebuilt['fusion_on'] && ((float) $state['stock'][RESOURCE_DEUT] + (float) $state['frac'][RESOURCE_DEUT]) <= 0) {
                $state['stock'][RESOURCE_DEUT] = 0;
                $state['frac'][RESOURCE_DEUT] = 0.0;
                $rebuilt = $this->rebuild($state);
                $fusionCollapsed = true;
            } else {
                break;
            }
        }

        return $this->snapshot($state, $rebuilt, $deltas, $fusionCollapsed);
    }

    /** Eco-hash payload: equal string means stored perhour/max/energy are still valid. */
    /** @param array<string, mixed> $input */
    public function fingerprint(array $input): string
    {
        return $this->rebuild($input)['fingerprint'];
    }

    /**
     * Build the calculator input from the typed planet/user snapshots and universe config values.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function fromPlanet(User $user, Planet $planet, array $config): array
    {
        // productionRate() is 0 both when the slider is off and when the column is missing.
        // Official *_porcent columns default to 10; a stored 0 means the player shut the building down.
        $rateOf = static function (Planet $p, int $id): int {
            return $p->productionRate($id);
        };

        return [
            'mine_level' => [
                RESOURCE_METAL => $planet->level(metal_mine),
                RESOURCE_CRYSTAL => $planet->level(crystal_mine),
                RESOURCE_DEUT => $planet->level(deuterium_sintetizer),
                RESOURCE_SILICA => $planet->level(silica_mine),
            ],
            'rate' => [
                metal_mine => $rateOf($planet, metal_mine),
                crystal_mine => $rateOf($planet, crystal_mine),
                deuterium_sintetizer => $rateOf($planet, deuterium_sintetizer),
                silica_mine => $rateOf($planet, silica_mine),
                solar_plant => $rateOf($planet, solar_plant),
                fusion_plant => $rateOf($planet, fusion_plant),
            ],
            'solar_level' => $planet->level(solar_plant),
            'fusion_level' => $planet->level(fusion_plant),
            'warehouse_level' => $planet->level(RESOURCE_WAREHOUSE),
            'bunker_level' => $planet->level(RESOURCE_BUNKER),
            'government_center_level' => $planet->level(GOVERNMENT_CENTER),
            'lab_level' => $planet->level(RESEARCH_LABORATORY),
            'matter_separation' => $user->level(MATTER_SEPARATION_TECH),
            'stock' => [
                RESOURCE_METAL => $planet->metal,
                RESOURCE_CRYSTAL => $planet->crystal,
                RESOURCE_DEUT => $planet->deuterium,
                RESOURCE_SILICA => $planet->silica,
            ],
            'frac' => [
                RESOURCE_METAL => $planet->metalFrac,
                RESOURCE_CRYSTAL => $planet->crystalFrac,
                RESOURCE_DEUT => $planet->deuteriumFrac,
                RESOURCE_SILICA => $planet->silicaFrac,
            ],
            'share_metal' => $planet->storeShareMetal,
            'share_crystal' => $planet->storeShareCrystal,
            'share_deut' => $planet->storeShareDeuterium,
            'share_silica' => $planet->storeShareSilica,
            'bonus_percent' => [
                RESOURCE_METAL => $planet->metalBonusPercent,
                RESOURCE_CRYSTAL => $planet->crystalBonusPercent,
                RESOURCE_DEUT => $planet->deuteriumBonusPercent,
                RESOURCE_SILICA => $planet->silicaBonusPercent,
            ],
            'miner' => !empty($config['miner']),
            'vacation' => !empty($config['vacation']),
            'production_speed' => (float) $config['production_speed'],
            'energy_multiplier' => (float) ($config['energy_multiplier'] ?? 1),
            'storage_multiplier' => (float) ($config['storage_multiplier'] ?? 1),
            'open_day_start' => $config['open_day_start'] ?? null,
            'cutover_day_start' => $config['cutover_day_start'] ?? null,
            'now' => (int) ($config['now'] ?? time()),
            'government_effects' => is_array($config['government_effects'] ?? null) ? $config['government_effects'] : [],
        ];
    }

    /**
     * Planet row fields produced by rebuild(), ready to merge into $PLANET.
     *
     * @param array<string, mixed> $rebuilt
     * @return array<string, float|int>
     */
    public function planetFieldsFromRebuild(array $rebuilt): array
    {
        return [
            'metal_max' => $rebuilt['caps'][RESOURCE_METAL],
            'crystal_max' => $rebuilt['caps'][RESOURCE_CRYSTAL],
            'deuterium_max' => $rebuilt['caps'][RESOURCE_DEUT],
            'silica_max' => $rebuilt['caps'][RESOURCE_SILICA],
            'energy' => $rebuilt['energy'],
            'energy_used' => -$rebuilt['energy_used'],
            'metal_perhour' => $rebuilt['per_hour'][RESOURCE_METAL],
            'crystal_perhour' => $rebuilt['per_hour'][RESOURCE_CRYSTAL],
            'deuterium_perhour' => $rebuilt['per_hour'][RESOURCE_DEUT] - $rebuilt['fusion_deut_use'],
            'silica_perhour' => $rebuilt['per_hour'][RESOURCE_SILICA],
        ];
    }

    /**
     * Hours until each mineral fills, using uncapped per-hour (fusion use already subtracted for 重氢).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $rebuilt
     * @return array<int, int|null>
     */
    public function secondsUntilFull(array $input, array $rebuilt): array
    {
        $out = [];
        foreach (self::MINERALS as $id) {
            $stock = (float) $input['stock'][$id] + (float) $input['frac'][$id];
            $rate = (float) $rebuilt['per_hour'][$id];
            if ($id === RESOURCE_DEUT) {
                $rate -= (float) $rebuilt['fusion_deut_use'];
            }
            $out[$id] = $this->warehouse->secondsUntilFull($stock, (int) $rebuilt['caps'][$id], $rate);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rebuilt
     */
    private function netDeutPerHour(array $state, array $rebuilt): float
    {
        $capFlag = $this->capFlag($state, RESOURCE_DEUT, (int) $rebuilt['caps'][RESOURCE_DEUT]);
        $prod = (float) $rebuilt['per_hour'][RESOURCE_DEUT] * $capFlag;

        return $prod - (float) $rebuilt['fusion_deut_use'];
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rebuilt
     * @return array{delta: array<int, float>, stock: array<int, int>, frac: array<int, float>}
     */
    private function applyChunk(array $state, array $rebuilt, float $seconds): array
    {
        $delta = [];
        $stockOut = [];
        $fracOut = [];
        foreach (self::MINERALS as $id) {
            $current = (float) $state['stock'][$id] + (float) $state['frac'][$id];
            $cap = (int) $rebuilt['caps'][$id];
            $perHour = (float) $rebuilt['per_hour'][$id];
            if ($id === RESOURCE_DEUT) {
                $perHour -= (float) $rebuilt['fusion_deut_use'];
            }
            if ($current >= $cap) {
                // 已达或超过份额上限：本 tick 产量 0，不没收超出部分
                $produced = $perHour < 0 ? $perHour * $seconds / 3600 : 0.0;
            } else {
                $produced = $perHour * $seconds / 3600;
            }
            $next = $current + $produced;
            if ($produced > 0 && $next > $cap) {
                $produced = $cap - $current;
                $next = (float) $cap;
            }
            if ($next < 0) {
                $produced = -$current;
                $next = 0.0;
            }
            $intStock = (int) floor($next);
            $frac = $next - $intStock;
            $delta[$id] = $intStock - (int) floor((float) $state['stock'][$id]);
            // Keep the integer + frac consistent with next; callers write both.
            $stockOut[$id] = $intStock;
            $fracOut[$id] = $frac;
        }

        return ['delta' => $delta, 'stock' => $stockOut, 'frac' => $fracOut];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function capFlag(array $state, int $id, int $cap): int
    {
        $current = (float) $state['stock'][$id] + (float) $state['frac'][$id];

        return $current >= $cap ? 0 : 1;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rebuilt
     * @param array<int, float|int> $deltas
     * @return array<string, mixed>
     */
    private function snapshot(array $state, array $rebuilt, array $deltas, bool $fusionCollapsed): array
    {
        return [
            'stock' => $state['stock'],
            'frac' => $state['frac'],
            'delta' => $deltas,
            'rebuild' => $rebuilt,
            'fusion_collapsed' => $fusionCollapsed,
            'fields' => $this->planetFieldsFromRebuild($rebuilt),
        ];
    }
}
