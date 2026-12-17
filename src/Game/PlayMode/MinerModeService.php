<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

use App\Game\Core\UniverseRuleset;

/**
 * Miner mode toggles (design 7.1). Enable is immediate; disable has 24h cooldown
 * from the last change that turned miner on (or last miner_changed_at while on).
 */
final class MinerModeService
{
    public function __construct(private PlayModeStore $store) {}

    public function get(int $userId): AccountPlayMode
    {
        return $this->store->load($userId);
    }

    /**
     * @return array{ok: bool, mode: AccountPlayMode, reason?: string}
     */
    public function enable(int $userId, int $now): array
    {
        $mode = $this->store->load($userId);
        if ($mode->vacationEnabled) {
            return ['ok' => false, 'mode' => $mode, 'reason' => 'vacation_active'];
        }
        if ($mode->minerEnabled) {
            return ['ok' => true, 'mode' => $mode];
        }
        $mode = $mode->with(minerEnabled: true, minerChangedAt: $now);
        $this->store->save($mode);

        return ['ok' => true, 'mode' => $mode];
    }

    /**
     * @return array{ok: bool, mode: AccountPlayMode, reason?: string, cool_until?: int}
     */
    public function disable(int $userId, int $now): array
    {
        $mode = $this->store->load($userId);
        if (!$mode->minerEnabled) {
            return ['ok' => true, 'mode' => $mode];
        }
        if ($mode->vacationEnabled) {
            // Vacation path ends miner without cooldown; callers should use vacationEnter.
            return ['ok' => false, 'mode' => $mode, 'reason' => 'use_vacation_override'];
        }
        $changed = $mode->minerChangedAt ?? 0;
        $coolUntil = $changed + UniverseRuleset::MINER_CLOSE_COOLDOWN_SECONDS;
        if ($now < $coolUntil) {
            return [
                'ok' => false,
                'mode' => $mode,
                'reason' => 'miner_close_cooldown',
                'cool_until' => $coolUntil,
            ];
        }
        $mode = $mode->with(minerEnabled: false, minerChangedAt: $now);
        $this->store->save($mode);

        return ['ok' => true, 'mode' => $mode];
    }

    /**
     * End miner immediately without 24h cooldown (vacation override, design 7.1).
     */
    public function forceEndWithoutCooldown(AccountPlayMode $mode, int $now): AccountPlayMode
    {
        if (!$mode->minerEnabled) {
            return $mode;
        }
        $next = $mode->with(minerEnabled: false, minerChangedAt: $now);
        $this->store->save($next);

        return $next;
    }

    public function minerBonus(AccountPlayMode $mode): float
    {
        if ($mode->vacationEnabled || !$mode->minerEnabled) {
            return 1.0;
        }

        return UniverseRuleset::MINER_BONUS;
    }
}
