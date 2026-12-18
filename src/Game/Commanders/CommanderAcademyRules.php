<?php

declare(strict_types=1);

namespace App\Game\Commanders;

final class CommanderAcademyRules
{
    public const MAX_COMMANDERS = 3;
    public const MAX_LEVEL = 50;
    public const REFRESH_INTERVAL = 86400;
    public const REQUIRED_GOVERNMENT_CENTER = 3;
    public const REQUIRED_COMMAND_CENTER = 3;
    public const REQUIRED_PLANETARY_SHIPYARD = 4;

    /** @return array{aslit: int, crlit: int, sem: int} */
    public static function upgradeCost(int $currentLevel): array
    {
        $scale = 2 ** max(0, $currentLevel);

        return ['aslit' => 2500 * $scale, 'crlit' => 15000 * $scale, 'sem' => 2000 * $scale];
    }

    public static function upgradeDuration(int $currentLevel): int
    {
        return (int) round(10800 * (1.92 ** max(0, $currentLevel)));
    }

    /** @param list<array{level: int}> $academies */
    public static function academyRating(array $academies): float
    {
        $rating = 0.0;
        foreach ($academies as $academy) {
            $level = max(0, (int) ($academy['level'] ?? 0));
            if ($level > 0) {
                $rating += 1 + 2.5 * log(1 + $level);
            }
        }

        return $rating;
    }

    public static function recruitPool(float $rating): float
    {
        return min(80.0, max(0.0, 0.2 + 3 * log(1 + max(0.0, $rating))));
    }

    /**
     * @param array{p_dmg?: int|float, e_dmg?: int|float, hull?: int|float, shield?: int|float} $stats
     */
    public static function recruitCost(array $stats, int $level = 1): int
    {
        $total = 0.0;
        foreach (['p_dmg', 'e_dmg', 'hull', 'shield'] as $key) {
            $total += max(0.0, (float) ($stats[$key] ?? 0));
        }

        return (int) ceil((1000 + 250 * $total) * (1 + 0.05 * max(0, $level)));
    }

    public static function experienceForNextLevel(int $level): int
    {
        return $level >= self::MAX_LEVEL ? 0 : 100 + 20 * max(0, $level - 1);
    }

    public static function levelMultiplier(int $level): float
    {
        return 1 + 0.05 * max(0, min(self::MAX_LEVEL, $level) - 1);
    }

    /**
     * The wiki documents unlock thresholds through T5 but only says T6 is the
     * maximum. Supply the T6 threshold when that value is configured server-side.
     *
     * @param list<float> $tierThresholds
     */
    public static function highestDocumentedSkeletonTier(float $pool, array $tierThresholds = [5.0, 8.0, 11.0, 13.5, 15.5]): int
    {
        $tier = 0;
        foreach ($tierThresholds as $threshold) {
            if ($pool >= $threshold) {
                ++$tier;
            }
        }

        return $tier;
    }
}
