<?php

declare(strict_types=1);

namespace App\Game\Economy;

/**
 * Persistence for daily command goals, milestones, weekly diligence and the
 * 星徽 ledger. Implementations must not invent rewards; they only store what
 * CommandGoalService decided from design 3.6.
 */
interface CommandGoalStore
{
    public function getBalance(int $userId): int;

    public function setBalance(int $userId, int $balance): void;

    /**
     * @return list<array{goal_key: string, reward: int, required: int, progress: int, claimed_at: mixed}>
     */
    public function loadGoals(int $userId, string $goalDate): array;

    /**
     * @param list<array{goal_key: string, reward: int, required: int, progress: int, claimed_at?: mixed}> $goals
     */
    public function saveGoals(int $userId, string $goalDate, array $goals): void;

    public function getMeta(int $userId, string $goalDate, string $key, mixed $default = null): mixed;

    public function setMeta(int $userId, string $goalDate, string $key, mixed $value): void;

    public function hasMilestone(int $userId, string $milestoneKey): bool;

    public function saveMilestone(int $userId, string $milestoneKey, int $reward, int $claimedAt): void;

    public function hasWeekly(int $userId, string $weekMonday): bool;

    public function saveWeekly(int $userId, string $weekMonday, int $reward, int $claimedAt): void;

    /**
     * Distinct Asia/Shanghai goal_date values on which the user claimed at least
     * one daily goal.
     *
     * @return list<string>
     */
    public function claimDatesInWeek(int $userId, string $weekMonday, string $weekSunday): array;

    /**
     * @param array{delta: int, balance_after: int, reason: string, ref_type?: string, ref_id?: int, created_at: int} $row
     */
    public function appendLedger(int $userId, array $row): void;

    public function dailyGranted(int $userId, string $goalDate): int;
}
