<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

/**
 * Fleet / missile gates for miner and vacation (design 7.1 / 7.2).
 * Mission ints match App\Game\Enum\Mission values; this file does not require the enum class.
 */
final class PlayModeFleetGate
{
    public const MISSION_ATTACK = 1;
    public const MISSION_ACS = 2;
    public const MISSION_TRANSPORT = 3;
    public const MISSION_STATION = 4;
    public const MISSION_HOLD = 5;
    public const MISSION_SPY = 6;
    public const MISSION_COLONISATION = 7;
    public const MISSION_RECYCLING = 8;
    public const MISSION_DESTRUCTION = 9;
    public const MISSION_MISSILE = 10;
    public const MISSION_EXPEDITION = 15;
    public const MISSION_PIRATE_ATTACK = 20;

    /** Hostile / attack-class missions a miner may not run against a player. */
    public const MINER_BLOCKED_VS_PLAYER = [
        self::MISSION_ATTACK,
        self::MISSION_ACS,
        self::MISSION_DESTRUCTION,
        self::MISSION_MISSILE,
        self::MISSION_PIRATE_ATTACK,
    ];

    /**
     * @return array{ok: bool, reason?: string}
     */
    public function assertDispatch(
        AccountPlayMode $actor,
        int $mission,
        bool $targetIsPlayer,
        bool $targetIsOwnPlanet,
        bool $targetOnVacation,
    ): array {
        if ($actor->vacationEnabled) {
            return ['ok' => false, 'reason' => 'vacation_no_fleet'];
        }
        if ($targetOnVacation && $this->isHostileMission($mission)) {
            return ['ok' => false, 'reason' => 'target_vacation'];
        }
        if ($actor->minerEnabled && $targetIsPlayer && !$targetIsOwnPlanet && in_array($mission, self::MINER_BLOCKED_VS_PLAYER, true)) {
            return ['ok' => false, 'reason' => 'miner_no_attack'];
        }
        // Period rule: miner may not attack NPC either (占位 NPC / pirate attack not in scope).
        if ($actor->minerEnabled && !$targetIsPlayer && in_array($mission, [self::MISSION_ATTACK, self::MISSION_ACS, self::MISSION_PIRATE_ATTACK, self::MISSION_MISSILE, self::MISSION_DESTRUCTION], true)) {
            return ['ok' => false, 'reason' => 'miner_no_npc_attack'];
        }
        if ($actor->minerEnabled && $mission === self::MISSION_STATION && !$targetIsOwnPlanet) {
            return ['ok' => false, 'reason' => 'miner_station_own_only'];
        }

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, reason?: string}
     */
    public function assertRecall(AccountPlayMode $actor): array
    {
        if ($actor->vacationEnabled) {
            return ['ok' => false, 'reason' => 'vacation_no_recall'];
        }

        return ['ok' => true];
    }

    /**
     * Incoming hostile against this account (arrival / dispatch to them).
     *
     * @return array{ok: bool, reason?: string}
     */
    public function assertIncomingHostile(AccountPlayMode $target): array
    {
        if ($target->vacationEnabled) {
            return ['ok' => false, 'reason' => 'target_vacation'];
        }

        return ['ok' => true];
    }

    /**
     * Missile against a player (missile combat not live yet; gate is written now).
     *
     * @return array{ok: bool, reason?: string}
     */
    public function assertMissileVsPlayer(AccountPlayMode $actor, AccountPlayMode $target): array
    {
        if ($actor->vacationEnabled) {
            return ['ok' => false, 'reason' => 'vacation_no_fleet'];
        }
        if ($target->vacationEnabled) {
            return ['ok' => false, 'reason' => 'target_vacation'];
        }
        if ($actor->minerEnabled) {
            return ['ok' => false, 'reason' => 'miner_no_missile'];
        }

        return ['ok' => true];
    }

    public function isHostileMission(int $mission): bool
    {
        return in_array($mission, [
            self::MISSION_ATTACK,
            self::MISSION_ACS,
            self::MISSION_SPY,
            self::MISSION_DESTRUCTION,
            self::MISSION_MISSILE,
            self::MISSION_PIRATE_ATTACK,
        ], true);
    }
}
