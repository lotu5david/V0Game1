<?php

declare(strict_types=1);

namespace App\Game\Economy;

/**
 * Daily command goals, weekly diligence and account milestones from design 3.6.
 * Numbers are copied verbatim; this class does not invent rewards.
 *
 * Pool entries tagged p1/p2 are listed but not drawn until those stages are
 * switched on. Event hooks that increment progress live outside this catalog;
 * this file can refresh a day's three goals and compute a legal claim.
 *
 * Timestamps are stored as UTC; goal_date is the Asia/Shanghai calendar day.
 */
final class DailyCommandGoals
{
    public const TZ = 'Asia/Shanghai';
    public const DAILY_COUNT = 3;
    public const DAILY_CAP = 80;
    public const WEEKLY_DILIGENCE = 150;
    public const WEEKLY_DAYS_REQUIRED = 5;

    /**
     * @return array<string, array{reward: int, required: int, stage: string, title: string}>
     */
    public function pool(): array
    {
        return [
            'upgrade_res_energy_3' => [
                'reward' => 30,
                'required' => 3,
                'stage' => 'p0',
                'title' => '升级任意资源或电能建筑 3 次',
            ],
            'collect_energy_ratio_4h' => [
                'reward' => 20,
                'required' => 4,
                'stage' => 'p0',
                'title' => '领取一次生产并保持电能比 ≥ 1 持续 4 小时',
            ],
            'warehouse_up_or_share' => [
                'reward' => 15,
                'required' => 1,
                'stage' => 'p0',
                'title' => '将资源仓库升 1 级，或调整并保存一次份额',
            ],
            'blueprint_build_5' => [
                'reward' => 25,
                'required' => 5,
                'stage' => 'p1',
                'title' => '按蓝图建成 5 艘舰或 5 座炮台',
            ],
            'transport_and_return' => [
                'reward' => 25,
                'required' => 1,
                'stage' => 'p2',
                'title' => '完成 1 次运输并返航',
            ],
            'first_login_5min' => [
                'reward' => 10,
                'required' => 5,
                'stage' => 'p0',
                'title' => '当日首次登录（需在线满 5 分钟）',
            ],
        ];
    }

    /**
     * @return array<string, array{reward: int, stage: string, title: string}>
     */
    public function milestones(): array
    {
        return [
            'lab_1' => ['reward' => 20, 'stage' => 'p0', 'title' => '科研枢纽 1 级'],
            'matter_separation_1' => ['reward' => 30, 'stage' => 'p0', 'title' => '物质分离 1 级'],
            'first_blueprint' => ['reward' => 40, 'stage' => 'p1', 'title' => '首次保存蓝图'],
            'warehouse_5' => ['reward' => 50, 'stage' => 'p0', 'title' => '仓库 5 级'],
            'first_colony' => ['reward' => 60, 'stage' => 'p2', 'title' => '首次殖民'],
        ];
    }

    public function goalDate(int $now): string
    {
        return (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(self::TZ))->format('Y-m-d');
    }

    /**
     * Draw 3 distinct goals from the stage-eligible pool. Deterministic when
     * $seed is provided (user id + goal_date) so a refresh is stable.
     *
     * @param list<string> $enabledStages
     * @return list<array{goal_key: string, reward: int, required: int, progress: int}>
     */
    public function draw(string $goalDate, int $userId, array $enabledStages = ['p0']): array
    {
        $eligible = [];
        foreach ($this->pool() as $key => $row) {
            if (in_array($row['stage'], $enabledStages, true)) {
                $eligible[] = $key;
            }
        }
        sort($eligible);
        $seed = sprintf('%s#%d', $goalDate, $userId);
        $picked = $this->pick($eligible, self::DAILY_COUNT, $seed);
        $pool = $this->pool();
        $out = [];
        foreach ($picked as $key) {
            $out[] = [
                'goal_key' => $key,
                'reward' => $pool[$key]['reward'],
                'required' => $pool[$key]['required'],
                'progress' => 0,
            ];
        }

        return $out;
    }

    /**
     * @param array{reward: int, required: int, progress: int, claimed_at?: mixed} $goal
     */
    public function claimable(array $goal, int $alreadyGrantedToday): int
    {
        if (!empty($goal['claimed_at'])) {
            return 0;
        }
        if ((int) $goal['progress'] < (int) $goal['required']) {
            return 0;
        }
        $account = new SoftCurrencyAccount();

        return $account->capDailyGoalReward($alreadyGrantedToday, (int) $goal['reward'], self::DAILY_CAP);
    }

    /**
     * Weekly diligence: 150 星徽 once per natural week if the player claimed
     * at least one daily goal on 5 distinct Asia/Shanghai days in that week.
     *
     * @param list<string> $claimDates Y-m-d
     */
    public function weeklyDiligenceDue(array $claimDates, string $weekMonday): bool
    {
        $tz = new \DateTimeZone(self::TZ);
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $weekMonday, $tz);
        if (!$start instanceof \DateTimeImmutable) {
            return false;
        }
        $end = $start->modify('+6 days')->format('Y-m-d');
        $days = [];
        foreach ($claimDates as $date) {
            if ($date >= $weekMonday && $date <= $end) {
                $days[$date] = true;
            }
        }

        return count($days) >= self::WEEKLY_DAYS_REQUIRED;
    }

    public function weekMonday(int $now): string
    {
        $dt = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(self::TZ));
        $n = (int) $dt->format('N'); // 1=Mon

        return $dt->modify('-' . ($n - 1) . ' days')->format('Y-m-d');
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    private function pick(array $keys, int $count, string $seed): array
    {
        if ($keys === []) {
            return [];
        }
        $n = count($keys);
        $count = min($count, $n);
        // Fisher–Yates with a deterministic xorshift from the seed.
        $state = unpack('N', substr(hash('sha256', $seed, true), 0, 4))[1];
        $copy = $keys;
        for ($i = $n - 1; $i > 0; $i--) {
            $state ^= ($state << 13) & 0xFFFFFFFF;
            $state ^= ($state >> 17);
            $state ^= ($state << 5) & 0xFFFFFFFF;
            $j = ($state & 0x7FFFFFFF) % ($i + 1);
            $tmp = $copy[$i];
            $copy[$i] = $copy[$j];
            $copy[$j] = $tmp;
        }

        return array_slice($copy, 0, $count);
    }
}
