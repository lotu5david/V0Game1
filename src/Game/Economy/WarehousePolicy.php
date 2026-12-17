<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * Unified warehouse shares, capacity (1x, not times production_speed),
 * open-server / cutover relief window, and full-warehouse countdown.
 *
 * Calendar rules are Asia/Shanghai. Relief is server-wide from the universe
 * open calendar day 00:00, not from each account's registration day.
 * When cutover_start is set, that day replaces the open-day window (design 3.4);
 * the two windows never stack.
 */
final class WarehousePolicy
{
    public const TZ = UniverseRuleset::RELIEF_TIMEZONE;

    /**
     * @param array<int, int> $shares resource id => percent
     * @return array<int, int>|null normalized shares, or null when invalid
     */
    public function validateShares(array $shares): ?array
    {
        $ids = [RESOURCE_METAL, RESOURCE_CRYSTAL, RESOURCE_DEUT, RESOURCE_SILICA];
        $out = [];
        $sum = 0;
        foreach ($ids as $id) {
            if (!isset($shares[$id]) || !is_numeric($shares[$id])) {
                return null;
            }
            $pct = (int) $shares[$id];
            if ($pct != $shares[$id]) {
                return null;
            }
            if ($pct < UniverseRuleset::STORE_SHARE_MIN) {
                return null;
            }
            if ($pct % UniverseRuleset::STORE_SHARE_STEP !== 0) {
                return null;
            }
            $out[$id] = $pct;
            $sum += $pct;
        }

        return $sum === 100 ? $out : null;
    }

    /**
     * Parse config `start` / `cutover_start` (d.m.Y or Y-m-d) as a calendar day
     * in Asia/Shanghai. Relief starts at 00:00 that day.
     */
    public function universeOpenDayStart(?string $startDate): ?int
    {
        if ($startDate === null) {
            return null;
        }
        $raw = trim($startDate);
        if ($raw === '') {
            return null;
        }
        $tz = new \DateTimeZone(self::TZ);
        foreach (['d.m.Y', 'Y-m-d', 'd/m/Y'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $raw, $tz);
            if ($dt instanceof \DateTimeImmutable) {
                $errors = \DateTimeImmutable::getLastErrors();
                if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                    continue;
                }

                return $dt->setTime(0, 0, 0)->getTimestamp();
            }
        }

        return null;
    }

    /**
     * Prefer cutover day when set; otherwise fall back to universe open day.
     * Windows never stack (design 3.4 cutover fill).
     */
    public function reliefWindowStart(?int $openDayStart, ?int $cutoverDayStart = null): ?int
    {
        return $cutoverDayStart ?? $openDayStart;
    }

    /**
     * Relief window: chosen day 00:00 through the 7th calendar day's 23:59:59 inclusive.
     *
     * @return array{
     *   active: bool,
     *   warehouse_factor: int,
     *   bunker_factor: int,
     *   starts_at: int|null,
     *   ends_at: int|null,
     *   remaining_seconds: int|null
     * }
     */
    public function relief(int $now, ?int $openDayStart, ?int $cutoverDayStart = null): array
    {
        $windowStart = $this->reliefWindowStart($openDayStart, $cutoverDayStart);
        $idle = [
            'active' => false,
            'warehouse_factor' => 1,
            'bunker_factor' => 1,
            'starts_at' => $windowStart,
            'ends_at' => null,
            'remaining_seconds' => null,
        ];
        if ($windowStart === null) {
            return $idle;
        }
        $endsAt = $windowStart + UniverseRuleset::RELIEF_DAYS * 86400 - 1;
        $active = $now >= $windowStart && $now <= $endsAt;
        if (!$active) {
            $idle['ends_at'] = $endsAt;

            return $idle;
        }

        return [
            'active' => true,
            'warehouse_factor' => UniverseRuleset::RELIEF_WAREHOUSE_FACTOR,
            'bunker_factor' => UniverseRuleset::RELIEF_BUNKER_FACTOR,
            'starts_at' => $windowStart,
            'ends_at' => $endsAt,
            'remaining_seconds' => max(0, $endsAt - $now),
        ];
    }

    /**
     * Read open/cutover dates from a universe config object and compute relief.
     */
    public function reliefFromConfig(int $now, object $config): array
    {
        $open = $this->universeOpenDayStart(isset($config->start) ? (string) $config->start : null);
        $cutover = null;
        if (isset($config->cutover_start)) {
            $cutover = $this->universeOpenDayStart((string) $config->cutover_start);
        }

        return $this->relief($now, $open, $cutover);
    }

    /** Total warehouse capacity after storage_multiplier and optional relief. */
    public function totalCapacity(UniverseRuleset $rules, int $warehouseLevel, float $storageMultiplier, int $reliefFactor): int
    {
        $base = $rules->warehouseCapacity($warehouseLevel);
        $scaled = (int) floor($base * $storageMultiplier);

        return $scaled * $reliefFactor;
    }

    public function shareCapacity(UniverseRuleset $rules, int $total, int $percent): int
    {
        return $rules->shareCapacity($total, $percent);
    }

    /**
     * Seconds until this mineral hits its share cap at the given hourly rate.
     * 0 = already at or over cap (停产). null = not filling (rate <= 0).
     */
    public function secondsUntilFull(float $stock, int $cap, float $perHour): ?int
    {
        $free = $cap - $stock;
        if ($free <= 0) {
            return 0;
        }
        if ($perHour <= 0) {
            return null;
        }

        return (int) ceil($free / $perHour * 3600);
    }
}
