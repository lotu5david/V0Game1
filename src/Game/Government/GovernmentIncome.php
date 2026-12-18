<?php

declare(strict_types=1);

namespace App\Game\Government;

final class GovernmentIncome
{
    /** @var array<int, int> Published Government Center output benchmarks, in G.E.L.D. per hour. */
    private const OUTPUT_PER_HOUR = [1 => 12, 5 => 60, 10 => 187, 15 => 485, 20 => 1174];

    /** The wiki publishes benchmark levels only, so unlisted levels are interpolated between them. */
    public static function baseProductionPerHour(int $level): float
    {
        if ($level <= 0) {
            return 0.0;
        }

        $previousLevel = 0;
        $previousOutput = 0;
        foreach (self::OUTPUT_PER_HOUR as $benchmarkLevel => $output) {
            if ($level <= $benchmarkLevel) {
                return $previousOutput
                    + ($output - $previousOutput) * (($level - $previousLevel) / max(1, $benchmarkLevel - $previousLevel));
            }
            $previousLevel = $benchmarkLevel;
            $previousOutput = $output;
        }

        $lastLevel = array_key_last(self::OUTPUT_PER_HOUR);
        $lastOutput = self::OUTPUT_PER_HOUR[$lastLevel];
        $previousLevel = 15;
        $previousOutput = self::OUTPUT_PER_HOUR[$previousLevel];

        return $lastOutput + ($lastOutput - $previousOutput) * (($level - $lastLevel) / max(1, $lastLevel - $previousLevel));
    }

    public static function energyUse(int $level): int
    {
        $level = max(0, $level);

        return (int) floor(
            246 * min(1, $level)
            + 183.25 * max(0, min($level, 5) - 1)
            + 225.4 * max(0, min($level, 10) - 5)
            + 287.2 * max(0, min($level, 15) - 10)
            + 369.6 * max(0, $level - 15),
        );
    }

    /**
     * @param array<string, int|float|string|array<string, int>> $effects
     */
    public static function productionPerHour(
        int $level,
        float $energyRatio,
        array $effects,
        float $productionMultiplier = 1,
    ): float
    {
        $energyRatio = max(0, min(1, $energyRatio));
        $governmentBonus = max(0, 1 + (float) ($effects['geld_production_percent'] ?? 0) / 100);

        return self::baseProductionPerHour($level) * $energyRatio * $governmentBonus * max(0, $productionMultiplier);
    }

    /**
     * @param array<string, int|float|string|array<string, int>> $effects
     * @return array{balance: int, fraction: float, earned: int}
     */
    public static function accrue(
        int $balance,
        float $fraction,
        int $level,
        float $energyRatio,
        array $effects,
        int|float $seconds,
        float $productionMultiplier = 1,
    ): array {
        $total = max(0, $fraction)
            + self::productionPerHour($level, $energyRatio, $effects, $productionMultiplier) * max(0, (float) $seconds) / 3600;
        $earned = (int) floor($total + 1e-9);

        return [
            'balance'  => $balance + $earned,
            'fraction' => max(0, $total - $earned),
            'earned'   => $earned,
        ];
    }
}
