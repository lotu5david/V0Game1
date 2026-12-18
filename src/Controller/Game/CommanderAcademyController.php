<?php

declare(strict_types=1);

namespace App\Controller\Game;

use App\Game\Commanders\CommanderAcademyHooks;
use App\Game\Core\UniverseRuleset;
use App\Routing\GameRoute;
use Symfony\Component\HttpFoundation\Response;

final class CommanderAcademyController extends AbstractGameController
{
    #[GameRoute('game', 'game/commanders', 'commanders')]
    public function show(): Response
    {
        if (!$this->isNewEconomyUniverse()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = CommanderAcademyHooks::service($this->db);
        $now = (int) $this->state->runtime->timestamp;
        $userId = (int) $this->state->USER['id'];
        $universeId = (int) $this->state->USER['universe'];
        $economy = CommanderAcademyHooks::economyGateway($this->db, $universeId);
        $infrastructure = CommanderAcademyHooks::infrastructureGateway($this->db);
        $prerequisitesAvailable = $infrastructure->prerequisiteLevels(
            $userId,
            (int) $this->state->PLANET['id'],
        ) !== null;

        return $this->render('game/page.commanders.default.html.twig', [
            'snapshot' => $service->snapshot(
                (int) $this->state->USER['id'],
                (int) $this->state->USER['universe'],
                $now,
            ),
            'flash' => (string) ($this->state->requestQuery['msg'] ?? ''),
            'snapshot_now' => $now,
            'current_timestamp' => $now,
            'economyAvailable' => $economy !== null && $economy->supportsGeld($userId),
            'infrastructureAvailable' => $prerequisitesAvailable,
            'academyUpgradeAvailable' => $economy !== null && $prerequisitesAvailable,
        ]);
    }

    #[GameRoute('game', 'game/commanders/academy/upgrade', 'commanders', 'upgradeAcademy', ['POST'])]
    public function upgradeAcademy(): Response
    {
        if (!$this->isNewEconomyUniverse()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $universeId = (int) $this->state->USER['universe'];
        $economy = CommanderAcademyHooks::economyGateway($this->db, $universeId);
        $infrastructure = CommanderAcademyHooks::infrastructureGateway($this->db);
        if ($economy === null) {
            return $this->redirectToRoute('game_commanders_show', ['msg' => 'infrastructure_integration_required']);
        }

        $userId = (int) $this->state->USER['id'];
        $planetId = (int) $this->state->PLANET['id'];
        $service = CommanderAcademyHooks::service($this->db);
        $result = CommanderAcademyHooks::withUserLock($this->db, $userId, function () use (
            $infrastructure,
            $service,
            $userId,
            $universeId,
            $planetId,
            $economy,
        ): array {
            $prerequisites = $infrastructure->prerequisiteLevels($userId, $planetId);
            if ($prerequisites === null) {
                return ['ok' => false, 'reason' => 'infrastructure_integration_required'];
            }

            return $service->upgradeAcademy(
                $userId,
                $universeId,
                $planetId,
                $prerequisites,
                $economy,
                (int) $this->state->runtime->timestamp,
            );
        });

        return $this->redirectToRoute('game_commanders_show', ['msg' => $result['reason']]);
    }

    #[GameRoute('game', 'game/commanders/refresh', 'commanders', 'refresh', ['POST'])]
    public function refresh(): Response
    {
        if (!$this->isNewEconomyUniverse()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = CommanderAcademyHooks::service($this->db);
        $result = CommanderAcademyHooks::withUserLock($this->db, (int) $this->state->USER['id'], fn () => $service->refreshCandidates(
            (int) $this->state->USER['id'],
            (int) $this->state->USER['universe'],
            (int) $this->state->runtime->timestamp,
        ));

        return $this->redirectToRoute('game_commanders_show', ['msg' => $result['reason']]);
    }

    #[GameRoute('game', 'game/commanders/recruit', 'commanders', 'recruit', ['POST'])]
    public function recruit(): Response
    {
        if (!$this->isNewEconomyUniverse()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = CommanderAcademyHooks::service($this->db);
        $userId = (int) $this->state->USER['id'];
        $universeId = (int) $this->state->USER['universe'];
        $candidateId = (string) ($this->state->requestPost['candidate_id'] ?? '');
        $result = CommanderAcademyHooks::withUserLock($this->db, $userId, function () use (
            $service,
            $userId,
            $universeId,
            $candidateId,
        ): array {
            $economy = CommanderAcademyHooks::economyGateway($this->db, $universeId);
            if ($economy === null) {
                return ['ok' => false, 'reason' => 'new_economy_required'];
            }
            if (!$economy->supportsGeld($userId)) {
                return ['ok' => false, 'reason' => 'soft_currency_migration_required'];
            }

            return $service->recruit($userId, $universeId, $candidateId, $economy);
        });

        return $this->redirectToRoute('game_commanders_show', ['msg' => $result['reason']]);
    }

    #[GameRoute('game', 'game/commanders/dismiss', 'commanders', 'dismiss', ['POST'])]
    public function dismiss(): Response
    {
        if (!$this->isNewEconomyUniverse()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = CommanderAcademyHooks::service($this->db);
        $result = CommanderAcademyHooks::withUserLock($this->db, (int) $this->state->USER['id'], fn () => $service->dismiss(
            (int) $this->state->USER['id'],
            (int) $this->state->USER['universe'],
            (string) ($this->state->requestPost['commander_id'] ?? ''),
        ));

        return $this->redirectToRoute('game_commanders_show', ['msg' => $result['reason']]);
    }

    private function isNewEconomyUniverse(): bool
    {
        return UniverseRuleset::for((int) $this->state->USER['universe'])->hasNewEconomy();
    }
}
