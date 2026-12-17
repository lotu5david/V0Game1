<?php

declare(strict_types=1);

namespace App\Game\Colonisation;

use App\Game\Core\UniverseRuleset;

/**
 * Classic colonisation rules for the new-economy path (design 5.3 / 9.3).
 *
 * Pure helpers: no DB. Callers wire PlanetPositions / FleetDispatch / MissionCaseColonisation.
 * Planet count stays on astrophysics (research 124). Colonial expansion (146) is shipyard-only.
 */
final class ColonisationPolicy
{
    /** Official astrophysics planet-slot formula (config defaults: 1 + min(11, level * 0.5)). */
    public static function maxPlanetCount(int $astroLevel, int $maxInitialPlanets, int $maxAdditionalPlanets, float $planetsPerTech): int
    {
        $planetPerTech = $maxAdditionalPlanets;
        if ($maxInitialPlanets === 0) {
            $planetPerTech = 999;
        }

        return (int) ceil(
            $maxInitialPlanets + min(
                $planetPerTech,
                $astroLevel * $planetsPerTech,
            ),
        );
    }

    /**
     * New-economy: any slot in 1..max_planets is allowed for colonisation (no edge astrophysics gate).
     * Classic edge tiers stay in PlanetPositions::allowPlanetPosition for non-new-economy universes.
     */
    public static function allowPlanetPositionWithoutEdgeGate(int $position, int $maxPlanets): bool
    {
        return $position >= 1 && $position <= $maxPlanets;
    }

    public static function abandonUntil(int $now): int
    {
        return $now + UniverseRuleset::ABANDON_COOLDOWN_SECONDS;
    }

    public static function isAbandoned(?int $abandonedUntil, int $now): bool
    {
        return $abandonedUntil !== null && $abandonedUntil > 0 && $abandonedUntil > $now;
    }

}
