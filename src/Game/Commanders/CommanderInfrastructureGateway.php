<?php

declare(strict_types=1);

namespace App\Game\Commanders;

interface CommanderInfrastructureGateway
{
    /**
     * Read the current planet's infrastructure levels from the live game catalog.
     *
     * @return array{government_center: int, command_center: int, planetary_shipyard: int}|null
     */
    public function prerequisiteLevels(int $userId, int $planetId): ?array;
}
