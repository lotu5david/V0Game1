<?php

declare(strict_types=1);

// Work copy: new-economy branch. Do not deploy to 117 before cutover. Do not write back to /tmp/v0game-src.

namespace App\Controller\Game;

use App\Game\Core\UniverseRuleset;
use App\Game\Assembly\NewEconomyHangar;
use App\Game\Economy\CommandGoalHooks;
use App\Game\Economy\CommandGoalService;
use App\Routing\GameRoute;
use Symfony\Component\HttpFoundation\Response;

/**
 * Claim UI for 星徽 daily command goals, P0 milestones and weekly diligence
 * (design 3.6). Classic universes are redirected away. Soft-currency tables
 * remain pending SQL and are not executed here.
 */
class CommandGoalsController extends AbstractGameController
{
    #[GameRoute('game', 'game/command-goals', 'commandGoals')]
    public function show(): Response
    {
        $universe = (int) $this->state->USER['universe'];
        if (!UniverseRuleset::for($universe)->hasNewEconomy()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = $this->service();
        $now = (int) $this->state->runtime->timestamp;
        $snapshot = $service->snapshot((int) $this->state->USER['id'], $now, $this->levels());
        $this->state->USER['soft_currency'] = $snapshot['balance'];


        return $this->render('game/page.commandGoals.default.html.twig', [
            'snapshot' => $snapshot,
            'copy' => [
                'title' => '指挥',
                'soft' => UniverseRuleset::for($universe)->softCurrencyPlayerName(),
                'caption' => '查看每日目标、每周勤勉与账号里程碑。星徽为账号余额，跨星球共享。',
                'capHint' => '每天 00:00（Asia/Shanghai）刷新 3 条不重复的目标。当日完成即可领取。每日来自目标的上限是 80 星徽。每周勤勉与里程碑不计入该日上限。',
                'weeklyHint' => '自然周内有 5 天至少领过 1 条每日目标，可领取 150 星徽，每周一次。',
                'noSpeed' => '不能加速建造、研究或航行，也不能买资源',
                'accountHint' => '星徽是账号余额，跨星球共享，不存进资源仓库，不能被舰队直接掠夺，不计战斗积分。',
            ],
            'flash' => $this->state->requestQuery['msg'] ?? '',
        ]);
    }

    #[GameRoute('game', 'game/command-goals/claim', 'commandGoals', 'claim', ['POST'])]
    public function claim(): Response
    {
        $universe = (int) $this->state->USER['universe'];
        if (!UniverseRuleset::for($universe)->hasNewEconomy()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = $this->service();
        $now = (int) $this->state->runtime->timestamp;
        $userId = (int) $this->state->USER['id'];
        $kind = (string) ($this->state->requestPost['kind'] ?? '');
        $result = ['ok' => false, 'reason' => 'unknown', 'paid' => 0, 'balance' => 0];
        if ($kind === 'daily') {
            $result = $service->claimDaily($userId, (string) ($this->state->requestPost['goal_key'] ?? ''), $now);
        } elseif ($kind === 'milestone') {
            $result = $service->claimMilestone($userId, (string) ($this->state->requestPost['milestone_key'] ?? ''), $now, $this->levels());
        } elseif ($kind === 'weekly') {
            $result = $service->claimWeekly($userId, $now);
        }
        if ($result['ok']) {
            $this->state->USER['soft_currency'] = $result['balance'];
        }
        $msg = $result['ok'] ? ('claimed:' . $result['paid']) : ('error:' . $result['reason']);

        return $this->redirectToRoute('game_command_goals_show', ['msg' => $msg]);
    }


    private function service(): CommandGoalService
    {
        $service = CommandGoalHooks::service($this->db, (int) $this->state->USER['universe']);
        if ($service === null) {
            throw new \RuntimeException('command goals require the new-economy path');
        }

        return $service;
    }

    /**
     * @return array{lab: int, matter_separation: int, warehouse: int}
     */
    private function levels(): array
    {
        $catalog = null;
        if (method_exists($this, 'elements')) {
            try {
                $catalog = $this->elements();
            } catch (\Throwable) {
                $catalog = null;
            }
        }

        $levels = CommandGoalHooks::levelsFromUserPlanet($this->state->USER, $this->state->PLANET, $catalog);
        $assembly = NewEconomyHangar::assembly($this->db, (int) $this->state->USER['universe']);
        $levels['has_blueprint'] = ($assembly !== null && $assembly->hasAny((int) $this->state->USER['universe'], (int) $this->state->USER['id'])) ? 1 : 0;

        return $levels;
    }
}
