<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;
use App\Game\PlayMode\ProductionGoalGate;

/**
 * Wires design 3.6 daily command goals, weekly diligence and P0 milestones
 * to controllers. Rewards are taken from DailyCommandGoals / SoftCurrencyAccount
 * only; this class does not invent numbers or allow spending 星徽 to speed
 * construction, research, travel or to buy resources.
 *
 * P1/P2 pool entries may remain in the catalog but are not drawn and cannot
 * be claimed while only the P0 stage is enabled.
 */
final class CommandGoalService
{
    /** Resource or energy buildings that count for daily goal (1). */
    public const RES_ENERGY_BUILDINGS = [
        1, // 金属矿
        2, // 晶体矿
        3, // 重氢精炼厂
        4, // 光伏阵列
        5, // 硅尘萃取厂
        12, // 聚变堆
    ];

    public const META_COLLECTED = 'collect_at';
    public const META_ENERGY_OK_SINCE = 'energy_ok_since';
    public const META_LOGIN_STARTED = 'login_started_at';

    /**
     * @param list<string> $enabledStages
     */
    /** When true, design 7.2 production-class goals do not gain progress (claims still allowed). */
    public bool $vacationProductionFrozen = false;

    private ProductionGoalGate $productionGoalGate;

    public function __construct(
        private DailyCommandGoals $goals,
        private SoftCurrencyAccount $account,
        private CommandGoalStore $store,
        private array $enabledStages = ['p0'],
        ?ProductionGoalGate $productionGoalGate = null,
    ) {
        $this->productionGoalGate = $productionGoalGate ?? new ProductionGoalGate();
    }

    public static function energyRatioFromPlanet(array $planet): float
    {
        $energy = (float) ($planet['energy'] ?? 0);
        $used = abs((float) ($planet['energy_used'] ?? 0));
        if ($energy <= 0) {
            return 0.0;
        }
        if ($used <= 0) {
            return 1.0;
        }

        return min(1.0, $energy / $used);
    }

    /**
     * @return list<array{goal_key: string, reward: int, required: int, progress: int, claimed_at?: mixed}>
     */
    public function ensureDaily(int $userId, int $now): array
    {
        $date = $this->goals->goalDate($now);
        $existing = $this->store->loadGoals($userId, $date);
        if ($existing !== []) {
            return $existing;
        }
        $drawn = $this->goals->draw($date, $userId, $this->enabledStages);
        $this->store->saveGoals($userId, $date, $drawn);

        return $drawn;
    }

    public function onBuildingFinished(int $userId, int $elementId, int $newLevel, string $mode, int $now): void
    {
        if ($mode !== 'build' || $newLevel < 1) {
            return;
        }
        $goals = $this->ensureDaily($userId, $now);
        $changed = false;
        if (in_array($elementId, self::RES_ENERGY_BUILDINGS, true)) {
            $changed = $this->addProgress($goals, 'upgrade_res_energy_3', 1) || $changed;
        }
        if ($elementId === RESOURCE_WAREHOUSE) {
            $changed = $this->addProgress($goals, 'warehouse_up_or_share', 1) || $changed;
        }
        if ($changed) {
            $this->store->saveGoals($userId, $this->goals->goalDate($now), $goals);
        }
    }

    public function onWarehouseShareSaved(int $userId, int $now): void
    {
        $goals = $this->ensureDaily($userId, $now);
        if ($this->addProgress($goals, 'warehouse_up_or_share', 1)) {
            $this->store->saveGoals($userId, $this->goals->goalDate($now), $goals);
        }
    }

    public function onProductionCollected(int $userId, float $energyRatio, int $now): void
    {
        if (!$this->productionGoalGate->allowProgress('collect_energy_ratio_4h', $this->vacationProductionFrozen)) {
            return;
        }
        $date = $this->goals->goalDate($now);
        $this->ensureDaily($userId, $now);
        $this->store->setMeta($userId, $date, self::META_COLLECTED, (string) $now);
        $this->tickEnergyWindow($userId, $energyRatio, $now);
    }

    /**
     * Per-request hook: first-login 5 minute timer and energy-ratio window.
     */
    public function onRequest(int $userId, float $energyRatio, int $now): void
    {
        $date = $this->goals->goalDate($now);
        $goals = $this->ensureDaily($userId, $now);

        $started = $this->store->getMeta($userId, $date, self::META_LOGIN_STARTED);
        if ($started === null || $started === '') {
            $this->store->setMeta($userId, $date, self::META_LOGIN_STARTED, (string) $now);
            $started = $now;
        }
        $minutes = (int) floor(($now - (int) $started) / 60);
        if ($minutes > 0 && $this->setProgressAtLeast($goals, 'first_login_5min', min(5, $minutes))) {
            $this->store->saveGoals($userId, $date, $goals);
        }

        $this->tickEnergyWindow($userId, $energyRatio, $now);
    }

    /**
     * @param array<string, int> $levels lab, matter_separation, warehouse
     * @return array<string, mixed>
     */
    public function snapshot(int $userId, int $now, array $levels = []): array
    {
        $date = $this->goals->goalDate($now);
        $goals = $this->ensureDaily($userId, $now);
        $pool = $this->goals->pool();
        $already = $this->store->dailyGranted($userId, $date);
        $rows = [];
        foreach ($goals as $goal) {
            $key = $goal['goal_key'];
            $stage = $pool[$key]['stage'] ?? '';
            $pay = $this->payoutIfClaimable($goal, $already, $stage);
            $rows[] = [
                'goal_key' => $key,
                'title' => $pool[$key]['title'] ?? $key,
                'reward' => (int) $goal['reward'],
                'required' => (int) $goal['required'],
                'progress' => (int) $goal['progress'],
                'claimed' => !empty($goal['claimed_at']),
                'claimable' => $pay > 0,
                'payout' => $pay,
                'stage' => $stage,
            ];
        }

        $milestones = [];
        foreach ($this->goals->milestones() as $key => $row) {
            $reached = $this->milestoneReached($key, $levels);
            $claimed = $this->store->hasMilestone($userId, $key);
            $stageEnabled = $this->stageEnabled((string) ($row['stage'] ?? ''));
            $milestones[] = [
                'milestone_key' => $key,
                'title' => $row['title'],
                'reward' => (int) $row['reward'],
                'stage' => $row['stage'],
                'stage_enabled' => $stageEnabled,
                'reached' => $reached,
                'claimed' => $claimed,
                'claimable' => $stageEnabled && $reached && !$claimed,
            ];
        }

        $weekMonday = $this->goals->weekMonday($now);
        $weekSunday = (new \DateTimeImmutable($weekMonday, new \DateTimeZone(DailyCommandGoals::TZ)))
            ->modify('+6 days')->format('Y-m-d');
        $claimDates = $this->store->claimDatesInWeek($userId, $weekMonday, $weekSunday);
        $weeklyDue = $this->goals->weeklyDiligenceDue($claimDates, $weekMonday);
        $weeklyClaimed = $this->store->hasWeekly($userId, $weekMonday);

        return [
            'goal_date' => $date,
            'balance' => $this->store->getBalance($userId),
            'daily_granted' => $already,
            'daily_cap' => DailyCommandGoals::DAILY_CAP,
            'goals' => $rows,
            'milestones' => $milestones,
            'weekly' => [
                'week_monday' => $weekMonday,
                'reward' => DailyCommandGoals::WEEKLY_DILIGENCE,
                'days' => count($claimDates),
                'required' => DailyCommandGoals::WEEKLY_DAYS_REQUIRED,
                'due' => $weeklyDue,
                'claimed' => $weeklyClaimed,
                'claimable' => $weeklyDue && !$weeklyClaimed,
            ],
        ];
    }

    /**
     * @return array{ok: bool, paid: int, reason: string, balance: int}
     */
    public function claimDaily(int $userId, string $goalKey, int $now): array
    {
        $date = $this->goals->goalDate($now);
        $goals = $this->ensureDaily($userId, $now);
        $pool = $this->goals->pool();
        $stage = $pool[$goalKey]['stage'] ?? '';
        if (!$this->stageEnabled($stage)) {
            return $this->fail($userId, 'stage_locked');
        }
        $already = $this->store->dailyGranted($userId, $date);
        foreach ($goals as $i => $goal) {
            if ($goal['goal_key'] !== $goalKey) {
                continue;
            }
            $pay = $this->payoutIfClaimable($goal, $already, $stage);
            if ($pay <= 0) {
                return $this->fail($userId, !empty($goal['claimed_at']) ? 'already_claimed' : 'not_complete');
            }
            $credit = $this->credit($userId, $pay, SoftCurrencyAccount::REASON_DAILY_GOAL, $now, 'daily_goal', $goalKey, $date);
            if (!$credit['ok']) {
                return $credit;
            }
            $goals[$i]['claimed_at'] = $now;
            $this->store->saveGoals($userId, $date, $goals);

            return $credit;
        }

        return $this->fail($userId, 'not_drawn');
    }

    /**
     * @param array<string, int> $levels
     * @return array{ok: bool, paid: int, reason: string, balance: int}
     */
    public function claimMilestone(int $userId, string $milestoneKey, int $now, array $levels): array
    {
        $row = $this->goals->milestones()[$milestoneKey] ?? null;
        if ($row === null) {
            return $this->fail($userId, 'unknown');
        }
        if (!$this->stageEnabled($row['stage'] ?? '')) {
            return $this->fail($userId, 'stage_locked');
        }
        if ($this->store->hasMilestone($userId, $milestoneKey)) {
            return $this->fail($userId, 'already_claimed');
        }
        if (!$this->milestoneReached($milestoneKey, $levels)) {
            return $this->fail($userId, 'not_reached');
        }
        $credit = $this->credit($userId, (int) $row['reward'], SoftCurrencyAccount::REASON_MILESTONE, $now, 'milestone', $milestoneKey, $this->goals->goalDate($now));
        if (!$credit['ok']) {
            return $credit;
        }
        $this->store->saveMilestone($userId, $milestoneKey, (int) $row['reward'], $now);

        return $credit;
    }

    /**
     * @return array{ok: bool, paid: int, reason: string, balance: int}
     */
    public function claimWeekly(int $userId, int $now): array
    {
        $weekMonday = $this->goals->weekMonday($now);
        if ($this->store->hasWeekly($userId, $weekMonday)) {
            return $this->fail($userId, 'already_claimed');
        }
        $weekSunday = (new \DateTimeImmutable($weekMonday, new \DateTimeZone(DailyCommandGoals::TZ)))
            ->modify('+6 days')->format('Y-m-d');
        $dates = $this->store->claimDatesInWeek($userId, $weekMonday, $weekSunday);
        if (!$this->goals->weeklyDiligenceDue($dates, $weekMonday)) {
            return $this->fail($userId, 'not_due');
        }
        $credit = $this->credit(
            $userId,
            DailyCommandGoals::WEEKLY_DILIGENCE,
            SoftCurrencyAccount::REASON_WEEKLY,
            $now,
            'weekly',
            $weekMonday,
            $this->goals->goalDate($now),
        );
        if (!$credit['ok']) {
            return $credit;
        }
        $this->store->saveWeekly($userId, $weekMonday, DailyCommandGoals::WEEKLY_DILIGENCE, $now);

        return $credit;
    }

    public function onBlueprintUnitsCompleted(int $userId, int $count, int $now): void
    {
        if ($count <= 0 || !$this->stageEnabled('p1')) {
            return;
        }
        $goals = $this->ensureDaily($userId, $now);
        if ($this->addProgress($goals, 'blueprint_build_5', $count)) {
            $this->store->saveGoals($userId, $this->goals->goalDate($now), $goals);
        }
    }

    /**
     * @param array<string, int> $levels
     */
    public function milestoneReached(string $key, array $levels): bool
    {
        return match ($key) {
            'lab_1' => ((int) ($levels['lab'] ?? 0)) >= 1,
            'matter_separation_1' => ((int) ($levels['matter_separation'] ?? 0)) >= 1,
            'warehouse_5' => ((int) ($levels['warehouse'] ?? 0)) >= 5,
            'first_blueprint' => ((int) ($levels['has_blueprint'] ?? $levels['first_blueprint'] ?? 0)) >= 1,
            default => false,
        };
    }

    public function stageEnabled(string $stage): bool
    {
        return $stage !== '' && in_array($stage, $this->enabledStages, true);
    }

    /**
     * @param list<array<string, mixed>> $goals
     */
    private function addProgress(array &$goals, string $key, int $delta): bool
    {
        foreach ($goals as $i => $goal) {
            if ($goal['goal_key'] !== $key) {
                continue;
            }
            if (!empty($goal['claimed_at'])) {
                return false;
            }
            $next = min((int) $goal['required'], (int) $goal['progress'] + $delta);
            if ($next === (int) $goal['progress']) {
                return false;
            }
            $goals[$i]['progress'] = $next;

            return true;
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $goals
     */
    private function setProgressAtLeast(array &$goals, string $key, int $progress): bool
    {
        foreach ($goals as $i => $goal) {
            if ($goal['goal_key'] !== $key) {
                continue;
            }
            if (!empty($goal['claimed_at'])) {
                return false;
            }
            $next = min((int) $goal['required'], $progress);
            if ($next <= (int) $goal['progress']) {
                return false;
            }
            $goals[$i]['progress'] = $next;

            return true;
        }

        return false;
    }

    private function tickEnergyWindow(int $userId, float $energyRatio, int $now): void
    {
        if (!$this->productionGoalGate->allowProgress('collect_energy_ratio_4h', $this->vacationProductionFrozen)) {
            return;
        }
        $date = $this->goals->goalDate($now);
        $collected = $this->store->getMeta($userId, $date, self::META_COLLECTED);
        if ($collected === null || $collected === '') {
            return;
        }
        $goals = $this->store->loadGoals($userId, $date);
        if ($energyRatio < 1.0) {
            $this->store->setMeta($userId, $date, self::META_ENERGY_OK_SINCE, '');
            if ($this->setProgressAtLeast($goals, 'collect_energy_ratio_4h', 0)) {
                // setProgressAtLeast will not lower progress; reset explicitly.
            }
            foreach ($goals as $i => $goal) {
                if ($goal['goal_key'] === 'collect_energy_ratio_4h' && empty($goal['claimed_at']) && (int) $goal['progress'] !== 0) {
                    $goals[$i]['progress'] = 0;
                    $this->store->saveGoals($userId, $date, $goals);
                }
            }

            return;
        }
        $since = $this->store->getMeta($userId, $date, self::META_ENERGY_OK_SINCE);
        if ($since === null || $since === '') {
            $this->store->setMeta($userId, $date, self::META_ENERGY_OK_SINCE, (string) $now);
            $since = $now;
        }
        $hours = (int) floor(($now - (int) $since) / 3600);
        if ($this->setProgressAtLeast($goals, 'collect_energy_ratio_4h', min(4, $hours))) {
            $this->store->saveGoals($userId, $date, $goals);
        }
    }

    /**
     * @param array{reward: int, required: int, progress: int, claimed_at?: mixed} $goal
     */
    private function payoutIfClaimable(array $goal, int $alreadyGranted, string $stage): int
    {
        if (!$this->stageEnabled($stage)) {
            return 0;
        }

        return $this->goals->claimable($goal, $alreadyGranted);
    }

    /**
     * @return array{ok: bool, paid: int, reason: string, balance: int}
     */
    private function credit(int $userId, int $delta, string $reason, int $now, string $refType, string $refId, string $goalDate): array
    {
        $balance = $this->store->getBalance($userId);
        $applied = $this->account->apply($balance, $delta, $reason);
        if (!$applied['ok']) {
            return ['ok' => false, 'paid' => 0, 'reason' => $applied['reason'] ?? 'insufficient', 'balance' => $balance];
        }
        $this->store->setBalance($userId, $applied['balance']);
        $this->store->appendLedger($userId, [
            'delta' => $applied['delta'],
            'balance_after' => $applied['balance'],
            'reason' => $reason,
            'ref_type' => $refType,
            'ref_id' => $refId,
            'created_at' => $now,
            'goal_date' => $goalDate,
        ]);

        return ['ok' => true, 'paid' => $applied['delta'], 'reason' => $reason, 'balance' => $applied['balance']];
    }

    /**
     * @return array{ok: bool, paid: int, reason: string, balance: int}
     */
    private function fail(int $userId, string $reason): array
    {
        return ['ok' => false, 'paid' => 0, 'reason' => $reason, 'balance' => $this->store->getBalance($userId)];
    }
}
