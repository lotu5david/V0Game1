<?php

declare(strict_types=1);

namespace App\Game\Economy;

/**
 * Persistence against the pending 3.6 tables. The SQL is only in
 * install/migrations/pending_uni1_soft_currency_tables_1795700400.sql
 * and must never be executed on the live 117 database from this work copy.
 *
 * Table tokens (register in the game table map at cutover, still not run here):
 * %%SOFT_CURRENCY_LEDGER%%, %%COMMAND_GOAL_STATE%%, %%COMMAND_GOAL_META%%,
 * %%MILESTONE_CLAIM%%, %%WEEKLY_DILIGENCE_CLAIM%%.
 *
 * If a table is missing, methods fail soft so an accidental PHP deploy
 * without the pending SQL does not take the game down.
 */
final class DatabaseCommandGoalStore implements CommandGoalStore
{
    public function __construct(private object $db)
    {
    }

    public function getBalance(int $userId): int
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT soft_currency FROM %%USERS%% WHERE id = :id;',
                [':id' => $userId],
            );
        } catch (\Throwable) {
            return 0;
        }

        return (int) ($row['soft_currency'] ?? 0);
    }

    public function setBalance(int $userId, int $balance): void
    {
        try {
            $this->db->update(
                'UPDATE %%USERS%% SET soft_currency = :balance WHERE id = :id;',
                [':balance' => $balance, ':id' => $userId],
            );
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function loadGoals(int $userId, string $goalDate): array
    {
        try {
            $rows = $this->db->select(
                'SELECT goal_key, reward, required, progress, claimed_at
                 FROM %%COMMAND_GOAL_STATE%%
                 WHERE user_id = :user AND goal_date = :date
                 ORDER BY id;',
                [':user' => $userId, ':date' => $goalDate],
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[] = [
                'goal_key' => (string) $row['goal_key'],
                'reward' => (int) $row['reward'],
                'required' => (int) $row['required'],
                'progress' => (int) $row['progress'],
                'claimed_at' => $row['claimed_at'] ?? null,
            ];
        }

        return $out;
    }

    public function saveGoals(int $userId, string $goalDate, array $goals): void
    {
        foreach ($goals as $goal) {
            try {
                $this->db->insert(
                    'INSERT INTO %%COMMAND_GOAL_STATE%%
                        (user_id, goal_date, goal_key, progress, required, reward, claimed_at)
                     VALUES (:user, :date, :key, :progress, :required, :reward, :claimed)
                     ON DUPLICATE KEY UPDATE
                        progress = VALUES(progress),
                        required = VALUES(required),
                        reward = VALUES(reward),
                        claimed_at = VALUES(claimed_at);',
                    [
                        ':user' => $userId,
                        ':date' => $goalDate,
                        ':key' => $goal['goal_key'],
                        ':progress' => (int) $goal['progress'],
                        ':required' => (int) $goal['required'],
                        ':reward' => (int) $goal['reward'],
                        ':claimed' => $goal['claimed_at'] ?? null,
                    ],
                );
            } catch (\Throwable) {
                return;
            }
        }
    }

    public function getMeta(int $userId, string $goalDate, string $key, mixed $default = null): mixed
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT v FROM %%COMMAND_GOAL_META%%
                 WHERE user_id = :user AND goal_date = :date AND k = :k;',
                [':user' => $userId, ':date' => $goalDate, ':k' => $key],
            );
        } catch (\Throwable) {
            return $default;
        }
        if (empty($row) || !array_key_exists('v', $row)) {
            return $default;
        }

        return $row['v'];
    }

    public function setMeta(int $userId, string $goalDate, string $key, mixed $value): void
    {
        try {
            $this->db->insert(
                'INSERT INTO %%COMMAND_GOAL_META%% (user_id, goal_date, k, v)
                 VALUES (:user, :date, :k, :v)
                 ON DUPLICATE KEY UPDATE v = VALUES(v);',
                [
                    ':user' => $userId,
                    ':date' => $goalDate,
                    ':k' => $key,
                    ':v' => $value === null ? null : (string) $value,
                ],
            );
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function hasMilestone(int $userId, string $milestoneKey): bool
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT milestone_key FROM %%MILESTONE_CLAIM%%
                 WHERE user_id = :user AND milestone_key = :key;',
                [':user' => $userId, ':key' => $milestoneKey],
            );
        } catch (\Throwable) {
            return false;
        }

        return !empty($row);
    }

    public function saveMilestone(int $userId, string $milestoneKey, int $reward, int $claimedAt): void
    {
        try {
            $this->db->insert(
                'INSERT IGNORE INTO %%MILESTONE_CLAIM%% (user_id, milestone_key, reward, claimed_at)
                 VALUES (:user, :key, :reward, :at);',
                [
                    ':user' => $userId,
                    ':key' => $milestoneKey,
                    ':reward' => $reward,
                    ':at' => gmdate('Y-m-d H:i:s', $claimedAt),
                ],
            );
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function hasWeekly(int $userId, string $weekMonday): bool
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT week_monday FROM %%WEEKLY_DILIGENCE_CLAIM%%
                 WHERE user_id = :user AND week_monday = :week;',
                [':user' => $userId, ':week' => $weekMonday],
            );
        } catch (\Throwable) {
            return false;
        }

        return !empty($row);
    }

    public function saveWeekly(int $userId, string $weekMonday, int $reward, int $claimedAt): void
    {
        try {
            $this->db->insert(
                'INSERT IGNORE INTO %%WEEKLY_DILIGENCE_CLAIM%% (user_id, week_monday, reward, claimed_at)
                 VALUES (:user, :week, :reward, :at);',
                [
                    ':user' => $userId,
                    ':week' => $weekMonday,
                    ':reward' => $reward,
                    ':at' => gmdate('Y-m-d H:i:s', $claimedAt),
                ],
            );
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function claimDatesInWeek(int $userId, string $weekMonday, string $weekSunday): array
    {
        try {
            $rows = $this->db->select(
                'SELECT DISTINCT goal_date FROM %%COMMAND_GOAL_STATE%%
                 WHERE user_id = :user AND goal_date >= :start AND goal_date <= :end
                   AND claimed_at IS NOT NULL;',
                [':user' => $userId, ':start' => $weekMonday, ':end' => $weekSunday],
            );
        } catch (\Throwable) {
            return [];
        }
        $dates = [];
        foreach ($rows ?: [] as $row) {
            $dates[] = (string) $row['goal_date'];
        }

        return $dates;
    }

    public function appendLedger(int $userId, array $row): void
    {
        try {
            $this->db->insert(
                'INSERT INTO %%SOFT_CURRENCY_LEDGER%%
                    (user_id, delta, balance_after, reason, ref_type, ref_id, created_at)
                 VALUES (:user, :delta, :balance, :reason, :ref_type, :ref_id, :at);',
                [
                    ':user' => $userId,
                    ':delta' => (int) $row['delta'],
                    ':balance' => (int) $row['balance_after'],
                    ':reason' => (string) $row['reason'],
                    ':ref_type' => $row['ref_type'] ?? null,
                    ':ref_id' => $row['ref_id'] ?? null,
                    ':at' => gmdate('Y-m-d H:i:s', (int) $row['created_at']),
                ],
            );
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function dailyGranted(int $userId, string $goalDate): int
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT COALESCE(SUM(delta), 0) AS granted
                 FROM %%SOFT_CURRENCY_LEDGER%%
                 WHERE user_id = :user AND reason = :reason
                   AND created_at >= :start AND created_at < :end;',
                [
                    ':user' => $userId,
                    ':reason' => SoftCurrencyAccount::REASON_DAILY_GOAL,
                    ':start' => self::shanghaiDayUtcStart($goalDate),
                    ':end' => self::shanghaiDayUtcStart($goalDate, 1),                ],
            );
        } catch (\Throwable) {
            return 0;
        }

        return (int) ($row['granted'] ?? 0);
    }
}
