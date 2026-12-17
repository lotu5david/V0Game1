<?php

declare(strict_types=1);

namespace App\Game\Economy;

/**
 * Account-level 星徽 ledger math. The balance lives on `users.soft_currency`
 * (per-universe player row, not `accounts`). Soft currency never enters a
 * planet warehouse or a fleet cargo hold, is not raidable, and is not
 * counted in combat points.
 *
 * This class does not invent prices. Credit/debit only apply a signed delta
 * that a caller already decided from the design (daily goals, milestones,
 * later P1/P3 fees).
 */
final class SoftCurrencyAccount
{
    public const REASON_DAILY_GOAL = 'daily_goal';
    public const REASON_WEEKLY = 'weekly_diligence';
    public const REASON_MILESTONE = 'milestone';
    public const REASON_LISTING_FEE = 'listing_fee';
    public const REASON_TRANSFER_TAX = 'transfer_tax';
    public const REASON_TRANSFER_IN = 'transfer_in';
    public const REASON_SLOT_UNLOCK = 'slot_unlock';
    public const REASON_ADMIN = 'admin';
    public const REASON_REFUND = 'refund';
    public const REASON_TRANSFER_OUT = 'transfer_out';
    public const REASON_PROXY_FEE = 'proxy_fee';

    /**
     * @return array{ok: bool, balance: int, delta: int, reason?: string}
     */
    public function apply(int $balance, int $delta, string $reason): array
    {
        if ($delta < 0 && $balance + $delta < 0) {
            return ['ok' => false, 'balance' => $balance, 'delta' => 0, 'reason' => 'insufficient'];
        }

        return [
            'ok' => true,
            'balance' => $balance + $delta,
            'delta' => $delta,
            'reason' => $reason,
        ];
    }

    /**
     * Daily income from command goals may not exceed 80 星徽 (design 3.6).
     * $alreadyGranted is the sum already claimed today (Asia/Shanghai date).
     */
    public function capDailyGoalReward(int $alreadyGranted, int $reward, int $dailyCap = 80): int
    {
        if ($alreadyGranted >= $dailyCap) {
            return 0;
        }

        return min($reward, $dailyCap - $alreadyGranted);
    }
}
