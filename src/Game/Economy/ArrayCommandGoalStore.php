<?php

declare(strict_types=1);

namespace App\Game\Economy;

/**
 * In-memory store for unit tests. Does not touch any database.
 */
final class ArrayCommandGoalStore implements CommandGoalStore
{
    /** @var array<int, int> */
    public array $balances = [];

    /** @var array<int, array<string, list<array<string, mixed>>>> */
    public array $goals = [];

    /** @var array<int, array<string, array<string, mixed>>> */
    public array $meta = [];

    /** @var array<int, array<string, array{reward: int, claimed_at: int}>> */
    public array $milestones = [];

    /** @var array<int, array<string, array{reward: int, claimed_at: int}>> */
    public array $weekly = [];

    /** @var list<array<string, mixed>> */
    public array $ledger = [];

    public function getBalance(int $userId): int
    {
        return $this->balances[$userId] ?? 0;
    }

    public function setBalance(int $userId, int $balance): void
    {
        $this->balances[$userId] = $balance;
    }

    public function loadGoals(int $userId, string $goalDate): array
    {
        return $this->goals[$userId][$goalDate] ?? [];
    }

    public function saveGoals(int $userId, string $goalDate, array $goals): void
    {
        $this->goals[$userId][$goalDate] = array_values($goals);
    }

    public function getMeta(int $userId, string $goalDate, string $key, mixed $default = null): mixed
    {
        return $this->meta[$userId][$goalDate][$key] ?? $default;
    }

    public function setMeta(int $userId, string $goalDate, string $key, mixed $value): void
    {
        $this->meta[$userId][$goalDate][$key] = $value;
    }

    public function hasMilestone(int $userId, string $milestoneKey): bool
    {
        return isset($this->milestones[$userId][$milestoneKey]);
    }

    public function saveMilestone(int $userId, string $milestoneKey, int $reward, int $claimedAt): void
    {
        $this->milestones[$userId][$milestoneKey] = ['reward' => $reward, 'claimed_at' => $claimedAt];
    }

    public function hasWeekly(int $userId, string $weekMonday): bool
    {
        return isset($this->weekly[$userId][$weekMonday]);
    }

    public function saveWeekly(int $userId, string $weekMonday, int $reward, int $claimedAt): void
    {
        $this->weekly[$userId][$weekMonday] = ['reward' => $reward, 'claimed_at' => $claimedAt];
    }

    public function claimDatesInWeek(int $userId, string $weekMonday, string $weekSunday): array
    {
        $dates = [];
        foreach ($this->goals[$userId] ?? [] as $date => $rows) {
            if ($date < $weekMonday || $date > $weekSunday) {
                continue;
            }
            foreach ($rows as $row) {
                if (!empty($row['claimed_at'])) {
                    $dates[$date] = $date;
                    break;
                }
            }
        }

        return array_values($dates);
    }

    public function appendLedger(int $userId, array $row): void
    {
        $row['user_id'] = $userId;
        $this->ledger[] = $row;
    }

    public function dailyGranted(int $userId, string $goalDate): int
    {
        $sum = 0;
        foreach ($this->ledger as $row) {
            if ((int) $row['user_id'] !== $userId) {
                continue;
            }
            if (($row['reason'] ?? '') !== SoftCurrencyAccount::REASON_DAILY_GOAL) {
                continue;
            }
            if ((string) ($row['goal_date'] ?? '') !== $goalDate) {
                continue;
            }
            $sum += (int) $row['delta'];
        }

        return $sum;
    }
}
