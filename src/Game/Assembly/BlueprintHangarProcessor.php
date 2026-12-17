<?php

declare(strict_types=1);

namespace App\Game\Assembly;

use App\Game\Economy\CommandGoalService;

/**
 * Advances the new-economy blueprint hangar queue and writes instance rows.
 * Classic HangarQueueProcessor must not increment planet element columns on
 * this path.
 */
final class BlueprintHangarProcessor
{
    public function __construct(
        private ShipyardOrderService $orders,
        private ?CommandGoalService $goals = null,
    ) {
    }

    /**
     * @param array<string, mixed> $planet
     * @return array{planet: array<string, mixed>, completed: list<array<string, mixed>>}
     */
    public function processPlanet(array $planet, int $elapsed, int $now): array
    {
        $result = $this->orders->advance($planet, $elapsed, $now);
        if ($this->goals !== null && $result['completed'] !== []) {
            $userId = (int) ($result['completed'][0]['owner_id'] ?? $planet['id_owner'] ?? 0);
            if ($userId > 0) {
                $this->goals->onBlueprintUnitsCompleted($userId, count($result['completed']), $now);
            }
        }

        return $result;
    }
}
