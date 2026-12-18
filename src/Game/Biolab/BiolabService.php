<?php

declare(strict_types=1);

namespace App\Game\Biolab;

use App\Game\Core\Database;
use InvalidArgumentException;

/**
 * Account wallet and serialized research queue for Biolab.
 *
 * The controller supplies the explicit V0Game cost schedule from BiolabCatalog; the official page does not publish
 * per-research prices or base durations.
 */
final class BiolabService
{
    public function __construct(private Database $db) {}

    /**
     * @return array{vxp: int, xenogen: int, artifacts: int}
     */
    public function wallet(int $userId): array
    {
        $this->ensureWallet($userId);
        $row = $this->db->selectSingle(
            'SELECT `vxp`, `xenogen`, `artifacts` FROM ' . $this->table('eng_biolab_wallet') . ' WHERE `user_id` = :userId;',
            [':userId' => $userId],
        );

        return [
            'vxp'       => (int) $row['vxp'],
            'xenogen'   => (int) $row['xenogen'],
            'artifacts' => (int) $row['artifacts'],
        ];
    }

    /**
     * Credits non-negative V0Game Biolab currency rewards.
     *
     * @param array{vxp?: int, xenogen?: int, artifacts?: int} $amounts
     */
    public function credit(int $userId, array $amounts): void
    {
        if ($userId <= 0 || $amounts === []) {
            throw new InvalidArgumentException('A positive account id and at least one currency amount are required.');
        }
        foreach ($amounts as $currency => $amount) {
            if (!in_array($currency, ['vxp', 'xenogen', 'artifacts'], true) || $amount < 0) {
                throw new InvalidArgumentException('Biolab credits must be non-negative known currencies.');
            }
        }

        $this->db->transactional(function () use ($userId, $amounts): void {
            $this->ensureWallet($userId);
            $this->db->select(
                'SELECT `user_id` FROM ' . $this->table('eng_biolab_wallet') . ' WHERE `user_id` = :userId FOR UPDATE;',
                [':userId' => $userId],
            );
            $assignments = [];
            $params = [':userId' => $userId];
            foreach ($amounts as $currency => $amount) {
                $assignments[] = '`' . $currency . '` = `' . $currency . '` + :' . $currency;
                $params[':' . $currency] = $amount;
            }
            $this->db->update(
                'UPDATE ' . $this->table('eng_biolab_wallet') . ' SET ' . implode(', ', $assignments) . ' WHERE `user_id` = :userId;',
                $params,
            );
        });
    }

    /**
     * Credits an expedition's Biolab currencies only after the fleet has survived, using the resolved event payload.
     *
     * @return array{vxp: int, xenogen: int, artifacts: int} credited amounts
     */
    public function creditExcursionOutcome(
        int $userId,
        string $eventType,
        string $eventSize,
        bool $survived,
        string $eventValue,
    ): array {
        $rewards = BiolabMechanics::excursionRewards($eventType, $eventSize, $survived, $eventValue);
        if (array_sum($rewards) > 0) {
            $this->credit($userId, $rewards);
        }

        return $rewards;
    }

    /**
     * Enqueues one or more successive levels of a research. Entries of the same research are allowed to stack.
     *
     * @param array{vxp: int, xenogen: int, artifacts: int}|null $baseCost exact cost for its first level
     * @return string result code: ok, cost_unknown, invalid, queue_full, capped, insufficient_funds
     */
    public function enqueue(
        int    $userId,
        string $code,
        ?array $baseCost,
        ?float $costGrowth,
        ?int   $baseSeconds,
        int    $summedScienceNetworkLevels,
        int    $count,
        int    $now,
    ): string {
        $research = BiolabCatalog::find($code);
        if ($userId <= 0 || $research === null || $count < 1 || $baseCost === null || $costGrowth === null || $baseSeconds === null) {
            return $research === null || $userId <= 0 || $count < 1 ? 'invalid' : 'cost_unknown';
        }
        if ($baseSeconds < 0 || $costGrowth < BiolabMechanics::MIN_COST_GROWTH || $costGrowth > BiolabMechanics::MAX_COST_GROWTH) {
            return 'invalid';
        }
        foreach (['vxp', 'xenogen', 'artifacts'] as $currency) {
            if (!isset($baseCost[$currency]) || $baseCost[$currency] < 0) {
                return 'invalid';
            }
        }

        $this->advance($userId, $now);

        return $this->db->transactional(function () use ($userId, $code, $research, $baseCost, $costGrowth, $baseSeconds, $summedScienceNetworkLevels, $count, $now): string {
            $this->ensureWallet($userId);
            $wallet = $this->lockedWallet($userId);
            $queue = $this->queueRows($userId, true);
            if (count($queue) >= BiolabMechanics::QUEUE_LIMIT) {
                return 'queue_full';
            }

            $levels = $this->levels($userId, true);
            $queuedLevels = 0;
            foreach ($queue as $entry) {
                if ($entry['research_code'] === $code) {
                    $queuedLevels++;
                }
            }
            $level = ($levels[$code] ?? 0) + $queuedLevels;
            $availableSlots = BiolabMechanics::QUEUE_LIMIT - count($queue);
            $toQueue = min($count, $availableSlots);
            $end = $queue === [] ? $now : (int) $queue[count($queue) - 1]['completes_at'];
            $charges = ['vxp' => 0, 'xenogen' => 0, 'artifacts' => 0];
            $orders = [];

            for ($offset = 0; $offset < $toQueue; $offset++) {
                $targetLevel = $level + $offset + 1;
                if ($research['cap'] !== null && $research['per_level'] !== null && abs($research['per_level']) * $targetLevel > $research['cap']) {
                    return 'capped';
                }
                $cost = [];
                foreach ($charges as $currency => $_) {
                    $cost[$currency] = BiolabMechanics::nextLevelCost($baseCost[$currency], $targetLevel, $costGrowth);
                    $charges[$currency] += $cost[$currency];
                }
                $duration = BiolabMechanics::duration($baseSeconds, $targetLevel, $summedScienceNetworkLevels);
                $start = $end;
                $end += $duration;
                $orders[] = [
                    'target_level' => $targetLevel,
                    'start'        => $start,
                    'end'          => $end,
                    'duration'     => $duration,
                    'cost'         => $cost,
                ];
            }

            foreach ($charges as $currency => $charge) {
                if ($wallet[$currency] < $charge) {
                    return 'insufficient_funds';
                }
            }

            foreach ($orders as $order) {
                $this->db->insert(
                    'INSERT INTO ' . $this->table('eng_biolab_queue') . ' (`user_id`, `research_code`, `target_level`, `queued_at`, `started_at`, `completes_at`, `duration_seconds`, `cost_vxp`, `cost_xenogen`, `cost_artifacts`) VALUES (:userId, :code, :targetLevel, :queuedAt, :startedAt, :completesAt, :duration, :vxp, :xenogen, :artifacts);',
                    [
                        ':userId'    => $userId, ':code' => $code, ':targetLevel' => $order['target_level'], ':queuedAt' => $now,
                        ':startedAt' => $order['start'], ':completesAt' => $order['end'], ':duration' => $order['duration'],
                        ':vxp'       => $order['cost']['vxp'], ':xenogen' => $order['cost']['xenogen'], ':artifacts' => $order['cost']['artifacts'],
                    ],
                );
            }

            $this->db->update(
                'UPDATE ' . $this->table('eng_biolab_wallet') . ' SET `vxp` = `vxp` - :vxp, `xenogen` = `xenogen` - :xenogen, `artifacts` = `artifacts` - :artifacts WHERE `user_id` = :userId;',
                [
                    ':vxp'       => $charges['vxp'],
                    ':xenogen'   => $charges['xenogen'],
                    ':artifacts' => $charges['artifacts'],
                    ':userId'    => $userId,
                ],
            );

            return 'ok';
        });
    }

    /** Removes a waiting order and refunds its full cost. The first order is running and cannot be removed this way. */
    public function removeWaiting(int $userId, int $queueId, int $now): string
    {
        $this->advance($userId, $now);

        return $this->remove($userId, $queueId, false, $now);
    }

    /** Cancels the running order, refunding 75%, then restarts the waiting queue at the supplied time. */
    public function cancelRunning(int $userId, int $now): string
    {
        $this->advance($userId, $now);
        $queue = $this->queueRows($userId);
        if ($queue === []) {
            return 'empty';
        }

        return $this->remove($userId, (int) $queue[0]['id'], true, $now);
    }

    /**
     * @return array{
     *   wallet: array{vxp: int, xenogen: int, artifacts: int},
     *   levels: array<string, int>,
     *   queue: list<array<string, mixed>>,
     *   completed_points: int
     * }
     */
    public function snapshot(int $userId, int $now): array
    {
        $this->advance($userId, $now);
        $levels = $this->levels($userId);

        return [
            'wallet'           => $this->wallet($userId),
            'levels'           => $levels,
            'queue'            => $this->queueRows($userId),
            'completed_points' => array_sum($levels),
        ];
    }

    private function remove(int $userId, int $queueId, bool $running, int $now): string
    {
        return $this->db->transactional(function () use ($userId, $queueId, $running, $now): string {
            $this->ensureWallet($userId);
            $this->lockedWallet($userId);
            $queue = $this->queueRows($userId, true);
            if ($queue === []) {
                return 'empty';
            }
            $index = null;
            foreach ($queue as $i => $entry) {
                if ((int) $entry['id'] === $queueId) {
                    $index = $i;
                    break;
                }
            }
            if ($index === null || ($running ? $index !== 0 : $index === 0)) {
                return 'invalid';
            }

            $entry = $queue[$index];
            $refund = BiolabMechanics::refund([
                'vxp'       => (int) $entry['cost_vxp'],
                'xenogen'   => (int) $entry['cost_xenogen'],
                'artifacts' => (int) $entry['cost_artifacts'],
            ], $running);
            $this->db->delete(
                'DELETE FROM ' . $this->table('eng_biolab_queue') . ' WHERE `id` = :id AND `user_id` = :userId;',
                [':id' => $queueId, ':userId' => $userId],
            );
            $this->db->update(
                'UPDATE ' . $this->table('eng_biolab_wallet') . ' SET `vxp` = `vxp` + :vxp, `xenogen` = `xenogen` + :xenogen, `artifacts` = `artifacts` + :artifacts WHERE `user_id` = :userId;',
                [
                    ':vxp'       => $refund['vxp'],
                    ':xenogen'   => $refund['xenogen'],
                    ':artifacts' => $refund['artifacts'],
                    ':userId'    => $userId,
                ],
            );
            $this->rebase($userId, $now);

            return 'ok';
        });
    }

    private function advance(int $userId, int $now): void
    {
        if ($userId <= 0) {
            return;
        }
        $this->db->transactional(function () use ($userId, $now): void {
            $this->ensureWallet($userId);
            $queue = $this->queueRows($userId, true);
            while ($queue !== [] && (int) $queue[0]['completes_at'] <= $now) {
                $entry = array_shift($queue);
                $this->db->insert(
                    'INSERT INTO ' . $this->table('eng_biolab_levels') . ' (`user_id`, `research_code`, `level`) VALUES (:userId, :code, :level) ON DUPLICATE KEY UPDATE `level` = GREATEST(`level`, VALUES(`level`));',
                    [
                        ':userId' => $userId,
                        ':code'   => $entry['research_code'],
                        ':level'  => $entry['target_level'],
                    ],
                );
                $this->db->delete(
                    'DELETE FROM ' . $this->table('eng_biolab_queue') . ' WHERE `id` = :id AND `user_id` = :userId;',
                    [':id' => $entry['id'], ':userId' => $userId],
                );
            }
        });
    }

    private function rebase(int $userId, int $now): void
    {
        $queue = $this->queueRows($userId, true);
        $start = $now;
        foreach ($queue as $entry) {
            $duration = (int) $entry['duration_seconds'];
            $end = $start + $duration;
            $this->db->update(
                'UPDATE ' . $this->table('eng_biolab_queue') . ' SET `started_at` = :start, `completes_at` = :end WHERE `id` = :id;',
                [':start' => $start, ':end' => $end, ':id' => $entry['id']],
            );
            $start = $end;
        }
    }

    /** @return array{vxp: int, xenogen: int, artifacts: int} */
    private function lockedWallet(int $userId): array
    {
        $row = $this->db->selectSingle(
            'SELECT `vxp`, `xenogen`, `artifacts` FROM ' . $this->table('eng_biolab_wallet') . ' WHERE `user_id` = :userId FOR UPDATE;',
            [':userId' => $userId],
        );

        return [
            'vxp'       => (int) $row['vxp'],
            'xenogen'   => (int) $row['xenogen'],
            'artifacts' => (int) $row['artifacts'],
        ];
    }

    private function ensureWallet(int $userId): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Biolab account id must be positive.');
        }
        $this->db->insert(
            'INSERT IGNORE INTO ' . $this->table('eng_biolab_wallet') . ' (`user_id`) VALUES (:userId);',
            [':userId' => $userId],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function queueRows(int $userId, bool $lock = false): array
    {
        $rows = $this->db->select(
            'SELECT `id`, `research_code`, `target_level`, `queued_at`, `started_at`, `completes_at`, `duration_seconds`, `cost_vxp`, `cost_xenogen`, `cost_artifacts` FROM '
            . $this->table('eng_biolab_queue') . ' WHERE `user_id` = :userId ORDER BY `id`' . ($lock ? ' FOR UPDATE' : '') . ';',
            [':userId' => $userId],
        );
        foreach ($rows as &$row) {
            foreach (['id', 'target_level', 'queued_at', 'started_at', 'completes_at', 'duration_seconds', 'cost_vxp', 'cost_xenogen', 'cost_artifacts'] as $field) {
                $row[$field] = (int) $row[$field];
            }
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, int> */
    private function levels(int $userId, bool $lock = false): array
    {
        $rows = $this->db->select(
            'SELECT `research_code`, `level` FROM ' . $this->table('eng_biolab_levels') . ' WHERE `user_id` = :userId' . ($lock ? ' FOR UPDATE' : '') . ';',
            [':userId' => $userId],
        );
        $levels = [];
        foreach ($rows as $row) {
            $levels[(string) $row['research_code']] = (int) $row['level'];
        }

        return $levels;
    }

    private function table(string $name): string
    {
        $prefix = $this->db->getTablePrefix();
        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw new InvalidArgumentException('Invalid configured database table prefix.');
        }

        return '`' . $prefix . $name . '`';
    }
}
