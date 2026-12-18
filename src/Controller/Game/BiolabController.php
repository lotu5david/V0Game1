<?php

declare(strict_types=1);

namespace App\Controller\Game;

use App\Game\Biolab\BiolabCatalog;
use App\Game\Biolab\BiolabMechanics;
use App\Game\Biolab\BiolabService;
use App\Routing\GameRoute;
use Symfony\Component\HttpFoundation\Response;

/** Standalone VoidVerse Biolab page. Navigation remains an explicit integration point. */
class BiolabController extends AbstractGameController
{
    #[GameRoute('game', 'game/biolab', 'biolab', 'show', ['GET'])]
    public function show(): Response
    {
        $now = $this->state->runtime->timestamp;
        $service = new BiolabService($this->db);
        $snapshot = $service->snapshot((int) $this->state->USER['id'], $now);
        $scienceNetworkLevels = $this->summedScienceNetworkLevels();
        $levels = $snapshot['levels'];
        $queuedLevels = [];
        foreach ($snapshot['queue'] as $entry) {
            $queuedLevels[$entry['research_code']] = ($queuedLevels[$entry['research_code']] ?? 0) + 1;
        }
        $researches = [];
        foreach (BiolabCatalog::researches() as $research) {
            $research['level'] = $levels[$research['code']] ?? 0;
            $research['bonus'] = BiolabMechanics::bonus($research, $research['level']);
            $research['next_level'] = $research['level'] + ($queuedLevels[$research['code']] ?? 0) + 1;
            $research['next_cost'] = [];
            foreach ($research['base_cost'] as $currency => $amount) {
                $research['next_cost'][$currency] = BiolabMechanics::nextLevelCost(
                    $amount,
                    $research['next_level'],
                    $research['cost_growth'],
                );
            }
            $research['next_duration'] = BiolabMechanics::duration(
                $research['base_seconds'],
                $research['next_level'],
                $scienceNetworkLevels,
            );
            $research['capped'] = $research['cap'] !== null
                && $research['per_level'] !== null
                && abs($research['per_level']) * $research['next_level'] > $research['cap'];
            $researches[] = $research;
        }

        return $this->render('game/page.biolab.default.html.twig', [
            'wallet'          => $snapshot['wallet'],
            'queue'           => $snapshot['queue'],
            'researches'      => $researches,
            'completedPoints' => $snapshot['completed_points'],
            'queueLimit'      => BiolabMechanics::QUEUE_LIMIT,
            'scienceNetworkLevels' => $scienceNetworkLevels,
            'notice'          => (string) $this->input()->string('notice', ''),
        ]);
    }

    #[GameRoute('game', 'game/biolab/enqueue', 'biolab', 'enqueue', ['POST'])]
    public function enqueue(): Response
    {
        $research = BiolabCatalog::find($this->input()->string('research', ''));
        $service = new BiolabService($this->db);
        $result = $research === null
            ? 'invalid'
            : $service->enqueue(
                (int) $this->state->USER['id'],
                $research['code'],
                $research['base_cost'],
                $research['cost_growth'],
                $research['base_seconds'],
                $this->summedScienceNetworkLevels(),
                $this->input()->string('fill', '') === '1' ? BiolabMechanics::QUEUE_LIMIT : 1,
                $this->state->runtime->timestamp,
            );

        return $this->redirectToRoute('game_biolab_show', ['notice' => $result]);
    }

    private function summedScienceNetworkLevels(): int
    {
        $column = $this->elements()->column(\SCIENCE_NETWORK);
        $row = $this->db->selectSingle(
            'SELECT COALESCE(SUM(`' . $column . '`), 0) AS `levels` FROM %%PLANETS%%'
            . ' WHERE `id_owner` = :userId AND `universe` = :universe AND `planet_type` = 1 AND `destruyed` = 0;',
            [
                ':userId'   => (int) $this->state->USER['id'],
                ':universe' => (int) $this->state->USER['universe'],
            ],
        );

        return (int) ($row['levels'] ?? 0);
    }

    #[GameRoute('game', 'game/biolab/cancel', 'biolab', 'cancel', ['POST'])]
    public function cancel(): Response
    {
        $result = (new BiolabService($this->db))->cancelRunning((int) $this->state->USER['id'], $this->state->runtime->timestamp);

        return $this->redirectToRoute('game_biolab_show', ['notice' => $result]);
    }

    #[GameRoute('game', 'game/biolab/remove', 'biolab', 'remove', ['POST'])]
    public function remove(): Response
    {
        $result = (new BiolabService($this->db))->removeWaiting(
            (int) $this->state->USER['id'],
            $this->input()->int('id'),
            $this->state->runtime->timestamp,
        );

        return $this->redirectToRoute('game_biolab_show', ['notice' => $result]);
    }
}
