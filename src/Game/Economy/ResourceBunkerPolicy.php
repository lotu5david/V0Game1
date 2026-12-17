<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * Resource bunker protection: floor(8000 * 1.60^level), times relief (x2 in
 * the first 7 calendar days). Split across the four minerals in proportion
 * to the stocks present at the moment of the raid. Leftover units from
 * rounding go to the minerals with the largest remainders so the total
 * protected equals min(bunker, total stock).
 */
final class ResourceBunkerPolicy
{
    /**
     * @param array<int, int|float> $stocks resource id => stock
     * @return array<int, int> protected amount by resource id
     */
    public function protectByStockRatio(int $bunkerLevel, array $stocks, int $reliefFactor = 1): array
    {
        $rules = UniverseRuleset::for(0);
        $totalProtect = $rules->bunkerProtect($bunkerLevel) * max(1, $reliefFactor);
        $energy = $rules->structureEnergy1x(RESOURCE_BUNKER, $bunkerLevel);

        $ids = array_keys($stocks);
        $out = [];
        $numeric = [];
        $sum = 0.0;
        foreach ($stocks as $id => $stock) {
            $qty = max(0.0, (float) $stock);
            $numeric[$id] = $qty;
            $sum += $qty;
            $out[$id] = 0;
        }
        unset($energy); // energy use is not part of the split; callers read structureEnergy1x

        if ($sum <= 0 || $totalProtect <= 0) {
            return $out;
        }

        $budget = (int) min($totalProtect, (int) floor($sum));
        $assigned = 0;
        $remainders = [];
        foreach ($numeric as $id => $qty) {
            $raw = $budget * ($qty / $sum);
            $whole = (int) floor($raw);
            $capped = (int) min($whole, (int) floor($qty));
            $out[$id] = $capped;
            $assigned += $capped;
            $remainders[$id] = $raw - $whole;
        }

        $left = $budget - $assigned;
        if ($left > 0) {
            $order = $ids;
            usort($order, static function ($a, $b) use ($remainders, $out, $numeric): int {
                $cmp = $remainders[$b] <=> $remainders[$a];
                if ($cmp !== 0) {
                    return $cmp;
                }

                return ($numeric[$b] - $out[$b]) <=> ($numeric[$a] - $out[$a]);
            });
            foreach ($order as $id) {
                if ($left <= 0) {
                    break;
                }
                $room = (int) floor($numeric[$id]) - $out[$id];
                if ($room <= 0) {
                    continue;
                }
                $give = min($left, $room);
                $out[$id] += $give;
                $left -= $give;
            }
        }

        return $out;
    }

    /**
     * Maximum loot of one mineral: 50% of the stock sitting outside the bunker.
     * Soft currency and energy are never looted here.
     */
    public function maxLoot(float $stock, int $protected, float $takeFactor = 0.5): int
    {
        $available = max(0.0, $stock - $protected);

        return (int) floor($available * $takeFactor);
    }

    /**
     * Fill cargo from unprotected stocks, each capped by maxLoot, walking the
     * minerals in 901/902/903/904 order and giving leftovers to earlier ids.
     *
     * @param array<int, int|float> $stocks
     * @param array<int, int> $protected
     * @return array<int, int>
     */
    public function fillCapacity(int|float $capacity, array $stocks, array $protected, float $takeFactor = 0.5): array
    {
        $ids = [RESOURCE_METAL, RESOURCE_CRYSTAL, RESOURCE_DEUT, RESOURCE_SILICA];
        $max = [];
        $loot = [];
        $demand = 0;
        foreach ($ids as $id) {
            $max[$id] = $this->maxLoot((float) ($stocks[$id] ?? 0), (int) ($protected[$id] ?? 0), $takeFactor);
            $loot[$id] = 0;
            $demand += $max[$id];
        }
        $capacity = (int) floor(max(0, $capacity));
        if ($capacity <= 0 || $demand <= 0) {
            return $loot;
        }
        $take = min($capacity, $demand);

        $assigned = 0;
        $remainders = [];
        foreach ($ids as $id) {
            $raw = $take * ($max[$id] / $demand);
            $whole = (int) floor($raw);
            $loot[$id] = min($whole, $max[$id]);
            $assigned += $loot[$id];
            $remainders[$id] = $raw - $whole;
        }
        $left = $take - $assigned;
        $order = $ids;
        usort($order, static function ($a, $b) use ($remainders): int {
            return $remainders[$b] <=> $remainders[$a] ?: $a <=> $b;
        });
        foreach ($order as $id) {
            if ($left <= 0) {
                break;
            }
            $room = $max[$id] - $loot[$id];
            if ($room <= 0) {
                continue;
            }
            $give = min($left, $room);
            $loot[$id] += $give;
            $left -= $give;
        }

        return $loot;
    }
}
