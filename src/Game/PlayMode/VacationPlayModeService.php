<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

use App\Game\Core\UniverseRuleset;

/**
 * New-economy vacation aligned to design 7.2 / 9.5.
 * Does not call classic VacationMode.php. Classic urlaubs_* mirroring is a
 * cutover duty documented in docs/P4_矿工与休假.md.
 *
 * Queues (build / research / hangar / defense) continue; production and fusion
 * fuel are frozen by NewEconomyProduction when vacation_enabled is true.
 */
final class VacationPlayModeService
{
    public function __construct(
        private PlayModeStore $store,
        private MinerModeService $miner,
    ) {}

    /**
     * @return array{ok: bool, mode: AccountPlayMode, reason?: string, cool_until?: int, min_end_at?: int}
     */
    public function enter(
        int $userId,
        int $now,
        bool $allFleetsDocked,
        bool $noIncomingAttacks,
    ): array {
        $mode = $this->store->load($userId);
        if ($mode->vacationEnabled) {
            return ['ok' => true, 'mode' => $mode, 'min_end_at' => $mode->vacationMinEndAt];
        }
        if (!$allFleetsDocked) {
            return ['ok' => false, 'mode' => $mode, 'reason' => 'fleets_not_docked'];
        }
        if (!$noIncomingAttacks) {
            return ['ok' => false, 'mode' => $mode, 'reason' => 'incoming_attack'];
        }
        if ($mode->vacationCoolUntil !== null && $now < $mode->vacationCoolUntil) {
            return [
                'ok' => false,
                'mode' => $mode,
                'reason' => 'vacation_reentry_cooldown',
                'cool_until' => $mode->vacationCoolUntil,
            ];
        }

        // Design 7.1: vacation may start while miner is on; ends miner, no 24h close cooldown.
        if ($mode->minerEnabled) {
            $mode = $this->miner->forceEndWithoutCooldown($mode, $now);
        }

        $minEnd = $now + UniverseRuleset::VACATION_MIN_SECONDS;
        $mode = $mode->with(
            minerEnabled: false,
            minerChangedAt: $mode->minerChangedAt ?? $now,
            vacationEnabled: true,
            vacationStartedAt: $now,
            vacationMinEndAt: $minEnd,
            clearVacationEndedAt: true,
        );
        $this->store->save($mode);

        return ['ok' => true, 'mode' => $mode, 'min_end_at' => $minEnd];
    }

    /**
     * @return array{ok: bool, mode: AccountPlayMode, reason?: string, min_end_at?: int}
     */
    public function leave(int $userId, int $now): array
    {
        $mode = $this->store->load($userId);
        if (!$mode->vacationEnabled) {
            return ['ok' => true, 'mode' => $mode];
        }
        $minEnd = $mode->vacationMinEndAt ?? ($mode->vacationStartedAt ?? 0) + UniverseRuleset::VACATION_MIN_SECONDS;
        if ($now < $minEnd) {
            return [
                'ok' => false,
                'mode' => $mode,
                'reason' => 'vacation_min_not_reached',
                'min_end_at' => $minEnd,
            ];
        }
        $coolUntil = $now + UniverseRuleset::VACATION_REENTRY_COOLDOWN_SECONDS;
        $mode = $mode->with(
            vacationEnabled: false,
            clearVacationStartedAt: true,
            clearVacationMinEndAt: true,
            vacationEndedAt: $now,
            vacationCoolUntil: $coolUntil,
            // Miner stays off; must re-enable manually.
            minerEnabled: false,
        );
        $this->store->save($mode);

        return ['ok' => true, 'mode' => $mode];
    }

    /**
     * Mirror fields for classic IsVacationMode / urlaubs_* readers at cutover.
     *
     * @return array{urlaubs_modus: int, urlaubs_start: int, urlaubs_until: int}
     */
    public function classicMirror(AccountPlayMode $mode): array
    {
        if (!$mode->vacationEnabled) {
            return ['urlaubs_modus' => 0, 'urlaubs_start' => 0, 'urlaubs_until' => 0];
        }

        return [
            'urlaubs_modus' => 1,
            'urlaubs_start' => (int) ($mode->vacationStartedAt ?? 0),
            // Classic uses until as "may leave after"; we set min end.
            'urlaubs_until' => (int) ($mode->vacationMinEndAt ?? 0),
        ];
    }
}
