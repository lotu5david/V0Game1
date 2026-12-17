<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

/**
 * Design 7.2: during vacation, completed daily goals may still be claimed,
 * but production-class goals do not gain progress while frozen.
 */
final class ProductionGoalGate
{
    /** Goal keys that count as 生产类 under design 7.2. */
    public const PRODUCTION_KEYS = [
        'collect_energy_ratio_4h',
    ];

    public function isProductionGoal(string $goalKey): bool
    {
        return in_array($goalKey, self::PRODUCTION_KEYS, true);
    }

    public function allowProgress(string $goalKey, bool $vacationEnabled): bool
    {
        if (!$vacationEnabled) {
            return true;
        }

        return !$this->isProductionGoal($goalKey);
    }
}
