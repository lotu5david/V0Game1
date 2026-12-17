<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * Thin adapter so queue processors and controllers can fire design 3.6 events
 * without repeating store construction at every call site.
 */
final class CommandGoalHooks
{
    public static function service(?object $db, int $universe): ?CommandGoalService
    {
        if ($db === null || !UniverseRuleset::for($universe)->hasNewEconomy()) {
            return null;
        }

        return new CommandGoalService(
            new DailyCommandGoals(),
            new SoftCurrencyAccount(),
            new DatabaseCommandGoalStore($db),
            ['p0', 'p1'],
        );
    }

    /**
     * @param object|null $catalog ElementCatalog when available (column names)
     * @param array<string, mixed> $user
     * @param array<string, mixed> $planet
     * @return array{lab: int, matter_separation: int, warehouse: int}
     */
    public static function levelsFromUserPlanet(array $user, array $planet, ?object $catalog = null): array
    {
        return [
            'lab' => self::readLevel($planet, $catalog, RESEARCH_LABORATORY, ['laboratory']),
            'matter_separation' => self::readLevel($user, $catalog, MATTER_SEPARATION_TECH, ['matter_separation_tech', 's135', 'matter_separation']),
            'warehouse' => self::readLevel($planet, $catalog, RESOURCE_WAREHOUSE, ['metal_store']),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $fallbackColumns
     */
    private static function readLevel(array $row, ?object $catalog, int $elementId, array $fallbackColumns): int
    {
        $best = 0;
        if ($catalog !== null && method_exists($catalog, 'column')) {
            try {
                $col = $catalog->column($elementId);
                if ($col !== '' && isset($row[$col])) {
                    $best = max($best, (int) $row[$col]);
                }
            } catch (\Throwable) {
                // catalog may not yet know a newly added element
            }
        }
        if (isset($row[$elementId])) {
            $best = max($best, (int) $row[$elementId]);
        }
        foreach ($fallbackColumns as $col) {
            if (isset($row[$col])) {
                $best = max($best, (int) $row[$col]);
            }
        }

        return $best;
    }
}
