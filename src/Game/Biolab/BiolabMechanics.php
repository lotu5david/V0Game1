<?php

declare(strict_types=1);

namespace App\Game\Biolab;

use InvalidArgumentException;

/** Pure calculations for the mechanics explicitly stated by the VoidVerse Biolab wiki. */
final class BiolabMechanics
{
    public const QUEUE_LIMIT = 5;
    public const LEVEL_TIME_GROWTH = 1.5;
    public const SCIENCE_NETWORK_FACTOR = 0.95;
    public const MIN_COST_GROWTH = 1.75;
    public const MAX_COST_GROWTH = 1.95;
    public const RUNNING_REFUND = 0.75;

    public static function scienceNetworkFactor(int $summedLevels): float
    {
        return self::SCIENCE_NETWORK_FACTOR ** max(0, $summedLevels);
    }

    public static function duration(int $baseSeconds, int $level, int $summedScienceNetworkLevels): int
    {
        if ($baseSeconds < 0 || $level < 1) {
            throw new InvalidArgumentException('Duration needs a non-negative base time and a positive level.');
        }

        return (int) ceil($baseSeconds * (self::LEVEL_TIME_GROWTH ** ($level - 1)) * self::scienceNetworkFactor($summedScienceNetworkLevels));
    }

    public static function nextLevelCost(int $baseCost, int $level, float $growth): int
    {
        if ($baseCost < 0 || $level < 1 || $growth < self::MIN_COST_GROWTH || $growth > self::MAX_COST_GROWTH) {
            throw new InvalidArgumentException('Cost growth must be between 1.75 and 1.95 and level must be positive.');
        }

        return (int) ceil($baseCost * ($growth ** ($level - 1)));
    }

    /**
     * V0Game-specific rewards for completed, surviving expeditions. Resource and ship currencies are only granted
     * when the event's logged payload confirms that the fleet actually brought something home.
     *
     * @return array{vxp: int, xenogen: int, artifacts: int}
     */
    public static function excursionRewards(string $eventType, string $eventSize, bool $survived, string $eventValue): array
    {
        $rewards = ['vxp' => 0, 'xenogen' => 0, 'artifacts' => 0];
        if (!$survived) {
            return $rewards;
        }

        $size = match ($eventSize) {
            'Small' => 1,
            'Medium' => 2,
            'Large' => 4,
            default => 0,
        };
        $rewards['vxp'] = match ($eventSize) {
            'Small' => 50,
            'Medium' => 100,
            'Large' => 200,
            default => 25,
        };

        $payload = json_decode($eventValue, true);
        $hasFind = is_array($payload) && array_filter(
            $payload,
            static fn(mixed $amount): bool => is_numeric($amount) && (float) $amount > 0,
        ) !== [];

        if ($eventType === 'Res' && $hasFind) {
            $rewards['xenogen'] = 5 * max(1, $size);
        } elseif ($eventType === 'Ships' && $hasFind) {
            $rewards['artifacts'] = max(1, $size);
        }

        return $rewards;
    }

    /**
     * @param array{per_level: float|null, cap: float|null} $research
     */
    public static function bonus(array $research, int $level): ?float
    {
        if ($research['per_level'] === null) {
            return null;
        }

        $bonus = $research['per_level'] * max(0, $level);

        return $research['cap'] === null
            ? $bonus
            : max(-$research['cap'], min($research['cap'], $bonus));
    }

    /**
     * @param array{vxp: int, xenogen: int, artifacts: int} $cost
     * @return array{vxp: int, xenogen: int, artifacts: int}
     */
    public static function refund(array $cost, bool $running): array
    {
        $factor = $running ? self::RUNNING_REFUND : 1.0;

        return [
            'vxp'       => (int) floor($cost['vxp'] * $factor),
            'xenogen'   => (int) floor($cost['xenogen'] * $factor),
            'artifacts' => (int) floor($cost['artifacts'] * $factor),
        ];
    }
}
