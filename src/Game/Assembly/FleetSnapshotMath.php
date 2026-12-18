<?php

declare(strict_types=1);

namespace App\Game\Assembly;

use App\Game\Government\GovernmentService;

/**
 * New-economy fleet cargo, speed and 重氢 (U+6C18) consumption from ship_units factory snapshots.
 * Does not read fleets.ships or the classic ship table. Does not change official travel-time / fleet_speed rules.
 * Base consumption uses the already-published mass formula as the official per-ship consumption input
 * (mass = structure/10 + cargo/50, base = max(1, floor(mass/100))); it is not the P2 per-cell fuel law.
 * Snapshot speed is used as-is (factory already includes P1 propulsion research). Classic drive / fuel-efficiency techs are not stacked.
 */
final class FleetSnapshotMath
{
    public const HULL_RECYCLER = 'recycler';

    /**
     * @param array<string, mixed> $unit
     * @return array{structure: int, shield: int, attack: int, speed: int, cargo: int}
     */
    public static function snapshot(array $unit): array
    {
        $snap = $unit['stats_snapshot_json'] ?? $unit['factory'] ?? [];
        if (is_string($snap)) {
            $decoded = json_decode($snap, true);
            $snap = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($snap)) {
            $snap = [];
        }

        return [
            'structure' => (int) ($snap['structure'] ?? 0),
            'shield' => (int) ($snap['shield'] ?? 0),
            'attack' => (int) ($snap['attack'] ?? 0),
            'speed' => (int) ($snap['speed'] ?? 0),
            'cargo' => (int) ($snap['cargo'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $unit
     */
    public static function cargoOf(array $unit): int
    {
        return self::snapshot($unit)['cargo'];
    }

    /**
     * @param array<string, mixed> $unit
     */
    public static function speedOf(array $unit): int
    {
        return self::snapshot($unit)['speed'];
    }

    /**
     * @param list<array<string, mixed>> $units
     * @param array<string, int|float|string|array<string, int>> $governmentEffects
     */
    public static function capacity(array $units, array $governmentEffects = []): int
    {
        $sum = 0;
        foreach ($units as $unit) {
            $sum += self::cargoOf($unit);
        }

        return (int) floor(GovernmentService::applyPercent($sum, $governmentEffects, 'ship_cargo_capacity_percent'));
    }

    /**
     * Slowest participating ship. Empty fleet is 0.
     *
     * @param list<array<string, mixed>> $units
     * @param array<string, int|float|string|array<string, int>> $governmentEffects
     */
    public static function fleetSpeed(array $units, array $governmentEffects = []): int
    {
        if ($units === []) {
            return 0;
        }
        $min = null;
        foreach ($units as $unit) {
            $speed = self::speedOf($unit);
            if (($unit['hull_key'] ?? '') !== 'drone' || empty($governmentEffects['excludes_drones'])) {
                $speedPercent = (float) ($governmentEffects['ship_speed_percent'] ?? 0);
                if (in_array((string) ($unit['hull_key'] ?? ''), ['hauler', 'recycler', 'colonizer', 'scout'], true)) {
                    $speedPercent += (float) ($governmentEffects['transport_speed_percent'] ?? 0);
                }
                $speed = (int) floor($speed * max(0, 1 + $speedPercent / 100));
            }
            $min = $min === null ? $speed : min($min, $speed);
        }

        return (int) $min;
    }

    /**
     * Design mass: structure/10 + cargo/50.
     *
     * @param array<string, mixed> $unit
     */
    public static function mass(array $unit): float
    {
        $snap = self::snapshot($unit);

        return $snap['structure'] / 10 + $snap['cargo'] / 50;
    }

    /**
     * Official per-ship consumption input, not a P2 per-cell total: max(1, floor(mass/100)).
     *
     * @param array<string, mixed> $unit
     */
    public static function shipConsumption(array $unit): int
    {
        return max(1, (int) floor(self::mass($unit) / 100));
    }

    /**
     * Already-loaded four minerals (金属, 晶体, 重氢, 硅尘). 星徽 is not fleet cargo.
     *
     * @param array<string, mixed> $resources fleet row or short keys
     */
    public static function loadedCargo(array $resources): int
    {
        $metal = (float) ($resources['resource_metal'] ?? $resources['metal'] ?? 0);
        $crystal = (float) ($resources['resource_crystal'] ?? $resources['crystal'] ?? 0);
        $deut = (float) ($resources['resource_deuterium'] ?? $resources['deuterium'] ?? $resources['deut'] ?? 0);
        $silica = (float) ($resources['resource_silica'] ?? $resources['silica'] ?? 0);

        return (int) floor($metal + $crystal + $deut + $silica);
    }

    /**
     * @param list<array<string, mixed>> $units
     * @param array<string, mixed> $resources
     */
    public static function freeCapacity(array $units, array $resources): int
    {
        return max(0, self::capacity($units) - self::loadedCargo($resources));
    }

    /**
     * Official consumption formula with snapshot speed and mass-based ship consumption.
     * Honor / relic factors are optional (default 1). Classic drive and fuel-efficiency techs are not applied.
     *
     * @param list<array<string, mixed>> $units
     * @param array<string, int|float|string|array<string, int>> $governmentEffects
     */
    public static function fleetConsumption(
        array $units,
        int $missionDuration,
        int $missionDistance,
        int|float $gameSpeed,
        float $honorBoost = 1.0,
        float $relicFuel = 1.0,
        array $governmentEffects = [],
    ): float {
        $consumption = 0.0;
        foreach ($units as $unit) {
            $shipSpeed = self::speedOf($unit);
            if ($shipSpeed <= 0) {
                continue;
            }
            $spd = 35000 / max($missionDuration * $gameSpeed - 10, 1) * sqrt($missionDistance * 10 / $shipSpeed);
            $basic = self::shipConsumption($unit);
            $consumption += $basic * $missionDistance / 35000 * (($spd / 10) + 1) * (($spd / 10) + 1);
        }

        $consumption = round($consumption * $honorBoost * $relicFuel) + 1;
        $consumption = GovernmentService::applyPercent($consumption, $governmentEffects, 'fleet_fuel_consumption_percent');
        $consumption = GovernmentService::applyPercent($consumption, $governmentEffects, 'fuel_consumption_percent');

        return (float) $consumption;
    }

    /**
     * Official duration formula. Caller supplies game speed (fleet_speed/2500 × events) and the chosen speed percent.
     * Does not change those multipliers. Optional FlyTime factor is applied by the official missionDurationFor caller.
     */
    public static function missionDuration(int $speedPercent, int $maxFleetSpeed, int $distance, int|float $gameSpeed, int $minFleetTime = 1): int
    {
        if ($speedPercent <= 0 || $maxFleetSpeed <= 0) {
            return max(1, $minFleetTime);
        }
        $duration = (3500 / ($speedPercent * 0.1));
        $duration *= pow($distance * 10 / $maxFleetSpeed, 0.5);
        $duration += 10;
        $duration /= $gameSpeed;

        return (int) floor(max($duration, $minFleetTime));
    }

    /**
     * Official recycling room: full cargo of 回收舰, plus min(0, other cargo − already loaded four minerals).
     * Non-recycler leftover never adds room; overflow cargo eats recycler space.
     *
     * @param list<array<string, mixed>> $units
     * @param array<string, mixed> $resources
     */
    public static function recyclingStorage(array $units, array $resources): int
    {
        $recycler = 0;
        $other = 0;
        foreach ($units as $unit) {
            $cargo = self::cargoOf($unit);
            if (($unit['hull_key'] ?? '') === self::HULL_RECYCLER) {
                $recycler += $cargo;
            } else {
                $other += $cargo;
            }
        }

        return (int) ($recycler + min(0, $other - self::loadedCargo($resources)));
    }

    /**
     * Proportional ceil pickup of field 金属 / 晶体 / 硅尘, then capped so the take does not exceed storage.
     * 重氢 never sits on the battlefield debris field (design 4.7).
     *
     * @return array{metal: int, crystal: int, silica: int, remaining_metal: int, remaining_crystal: int, remaining_silica: int}
     */
    public static function collectFromField(int $storage, float $metal, float $crystal, float $silica = 0.0): array
    {
        $total = $metal + $crystal + $silica;
        if ($storage <= 0 || $total <= 0) {
            return [
                'metal' => 0,
                'crystal' => 0,
                'silica' => 0,
                'remaining_metal' => (int) max(0, floor($metal)),
                'remaining_crystal' => (int) max(0, floor($crystal)),
                'remaining_silica' => (int) max(0, floor($silica)),
            ];
        }
        $factor = min(1, $storage / $total);
        $takeM = (int) ceil($metal * $factor);
        $takeC = (int) ceil($crystal * $factor);
        $takeS = (int) ceil($silica * $factor);
        $takeM = min($takeM, (int) ceil($metal));
        $takeC = min($takeC, (int) ceil($crystal));
        $takeS = min($takeS, (int) ceil($silica));
        $overflow = ($takeM + $takeC + $takeS) - $storage;
        if ($overflow > 0) {
            // Trim silica first, then crystal, then metal (same spirit as metal/crystal trim order).
            foreach (['S', 'C', 'M'] as $which) {
                if ($overflow <= 0) {
                    break;
                }
                if ($which === 'S') {
                    $cut = min($takeS, $overflow);
                    $takeS -= $cut;
                    $overflow -= $cut;
                } elseif ($which === 'C') {
                    $cut = min($takeC, $overflow);
                    $takeC -= $cut;
                    $overflow -= $cut;
                } else {
                    $takeM = max(0, $takeM - $overflow);
                    $overflow = 0;
                }
            }
        }

        return [
            'metal' => $takeM,
            'crystal' => $takeC,
            'silica' => $takeS,
            'remaining_metal' => (int) max(0, (int) ceil($metal) - $takeM),
            'remaining_crystal' => (int) max(0, (int) ceil($crystal) - $takeC),
            'remaining_silica' => (int) max(0, (int) ceil($silica) - $takeS),
        ];
    }

    /**
     * Recyclers still needed for leftover debris, using the smallest 回收舰 cargo in this fleet.
     * 0 when the fleet has no recycler cargo — does not fall back to classic ship 209.
     *
     * @param list<array<string, mixed>> $units
     */
    public static function remainingRecyclersNeeded(array $units, int $remainingTotal): int
    {
        if ($remainingTotal <= 0) {
            return 0;
        }
        $per = 0;
        foreach ($units as $unit) {
            if (($unit['hull_key'] ?? '') !== self::HULL_RECYCLER) {
                continue;
            }
            $cargo = self::cargoOf($unit);
            if ($cargo <= 0) {
                continue;
            }
            $per = $per === 0 ? $cargo : min($per, $cargo);
        }
        if ($per <= 0) {
            return 0;
        }

        return (int) ceil($remainingTotal / $per);
    }

    /**
     * Count of 回收舰 instances.
     *
     * @param list<array<string, mixed>> $units
     */
    public static function recyclerCount(array $units): int
    {
        $n = 0;
        foreach ($units as $unit) {
            if (($unit['hull_key'] ?? '') === self::HULL_RECYCLER) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Take the first N parked units of each hull (id ASC). Null when a hull is short.
     *
     * @param list<array<string, mixed>> $parked
     * @param array<string, int> $hullCounts
     * @return list<array<string, mixed>>|null
     */
    public static function takeParkedByHull(array $parked, array $hullCounts): ?array
    {
        $buckets = [];
        foreach ($parked as $unit) {
            $key = (string) ($unit['hull_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $buckets[$key][] = $unit;
        }
        $taken = [];
        foreach ($hullCounts as $hull => $count) {
            $need = (int) $count;
            if ($need <= 0) {
                continue;
            }
            $pool = $buckets[$hull] ?? [];
            if (count($pool) < $need) {
                return null;
            }
            $taken = array_merge($taken, array_slice($pool, 0, $need));
        }

        return $taken;
    }

    /**
     * Group parked units by hull for the departure form.
     *
     * @param list<array<string, mixed>> $units
     * @return array<string, array{id: string, count: int, speed: int, capacity: int, units: list<array<string, mixed>>}>
     */
    public static function groupByHull(array $units): array
    {
        $groups = [];
        foreach ($units as $unit) {
            $key = (string) ($unit['hull_key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'id' => $key,
                    'count' => 0,
                    'speed' => self::speedOf($unit),
                    'capacity' => self::cargoOf($unit),
                    'units' => [],
                ];
            }
            $groups[$key]['count']++;
            $groups[$key]['speed'] = min($groups[$key]['speed'], self::speedOf($unit));
            $groups[$key]['capacity'] = min($groups[$key]['capacity'], self::cargoOf($unit));
            $groups[$key]['units'][] = $unit;
        }

        return $groups;
    }

    /**
     * Per-design rows for the departure-page JS (consumption and speed from snapshots).
     *
     * @param list<array<string, mixed>> $units
     * @return array<string, array{consumption: int, speed: int, amount: string}>
     */
    /**
     * Requested load after the departure rules: not negative, not above planet stock,
     * not above remaining snapshot cargo (already-filled 四矿 including 硅尘 must be subtracted by the caller).
     */
    public static function clampResourceLoad(int|float $requested, int|float $stock, int|float $remainingCargo): int
    {
        $requested = (int) round((float) $requested);
        if ($requested < 0) {
            $requested = 0;
        }
        $stock = (int) floor(max(0, (float) $stock));
        $room = (int) floor(max(0, (float) $remainingCargo));

        return (int) max(0, min($requested, $stock, $room));
    }

    /**
     * @param list<array<string, mixed>> $units
     * @return array<string, array{consumption: int, speed: int, amount: string}>
     */
    public static function shipInfo(array $units): array
    {
        $info = [];
        foreach ($units as $unit) {
            $hash = (string) ($unit['design_hash'] ?? $unit['hull_key'] ?? 'unit');
            if (!isset($info[$hash])) {
                $info[$hash] = [
                    'consumption' => self::shipConsumption($unit),
                    'speed' => self::speedOf($unit),
                    'amount' => 0,
                ];
            }
            $info[$hash]['amount']++;
        }
        foreach ($info as $hash => $row) {
            $info[$hash]['amount'] = (string) $row['amount'];
        }

        return $info;
    }
}
