<?php

declare(strict_types=1);

namespace App\Game\Commanders;

use App\Game\Core\UniverseRuleset;

final readonly class CommanderResourceMapping
{
    private function __construct(
        public string $aslit,
        public string $crlit,
        public string $iopla,
        public string $sem,
        public string $geld,
    ) {
    }

    public static function forUniverse(int $universeId): ?self
    {
        $rules = UniverseRuleset::for($universeId);
        if (!$rules->hasNewEconomy()) {
            return null;
        }

        $mapping = new self(
            $rules->resourceColumn(RESOURCE_METAL),
            $rules->resourceColumn(RESOURCE_CRYSTAL),
            $rules->resourceColumn(RESOURCE_SILICA),
            $rules->resourceColumn(RESOURCE_DEUT),
            'soft_currency',
        );
        foreach ([$mapping->aslit, $mapping->crlit, $mapping->iopla, $mapping->sem] as $planetColumn) {
            if (!in_array($planetColumn, ['metal', 'crystal', 'deuterium', 'silica'], true)) {
                return null;
            }
        }

        return $mapping;
    }
}
