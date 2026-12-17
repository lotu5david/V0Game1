<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

use App\Game\Core\UniverseRuleset;

/**
 * Thin wiring helpers for FleetDispatch / BattleHandler / ResourceUpdate / goals.
 * Domain rules live in the services above; this class only reads the ruleset switch.
 */
final class PlayModeHooks
{
    public static function enabled(int $universe): bool
    {
        return UniverseRuleset::for($universe)->hasPlayModeV2();
    }

    /**
     * @return array{ok: bool, reason?: string}
     */
    public static function assertDispatch(
        PlayModeService $svc,
        int $universe,
        int $actorUserId,
        int $mission,
        bool $targetIsPlayer,
        bool $targetIsOwnPlanet,
        int $targetUserId = 0,
    ): array {
        if (!self::enabled($universe)) {
            return ['ok' => true];
        }
        $actor = $svc->get($actorUserId);
        $targetVacation = false;
        if ($targetUserId > 0 && $targetIsPlayer) {
            $targetVacation = $svc->get($targetUserId)->vacationEnabled;
        }

        return $svc->fleetGate()->assertDispatch($actor, $mission, $targetIsPlayer, $targetIsOwnPlanet, $targetVacation);
    }

    /**
     * @return array{ok: bool, reason?: string}
     */
    public static function assertRecall(PlayModeService $svc, int $universe, int $userId): array
    {
        if (!self::enabled($universe)) {
            return ['ok' => true];
        }

        return $svc->fleetGate()->assertRecall($svc->get($userId));
    }

    public static function lootTakeFactor(PlayModeService $svc, int $universe, int $defenderUserId, bool $fallbackMinerFlag = false): float
    {
        if (!self::enabled($universe)) {
            return LootTakeFactor::forDefender($fallbackMinerFlag);
        }

        return $svc->lootTakeFactor($defenderUserId);
    }

    public static function allowProductionGoalProgress(PlayModeService $svc, int $universe, int $userId, string $goalKey): bool
    {
        if (!self::enabled($universe)) {
            return true;
        }

        return $svc->productionGoalGate()->allowProgress($goalKey, $svc->get($userId)->vacationEnabled);
    }
}
