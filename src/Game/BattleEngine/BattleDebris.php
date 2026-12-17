<?php

// Work copy: new-economy branch. Do not deploy to 117 before cutover. Do not write back to /tmp/v0game-src.

declare(strict_types=1);

namespace App\Game\BattleEngine;

/**
 * Debris of a fight by origin: destroyed ships (and defender defense remainder) leave
 * metal, crystal, and (for blueprint ships) silica after universe debris percentages.
 * 氘雾 and 星徽 never enter the field. Immutable.
 */
final class BattleDebris
{
    /**
     * @param int|float $attackerMetal   metal from the attacking side's losses
     * @param int|float $attackerCrystal crystal from the attacking side's losses
     * @param int|float $defenderMetal   metal from the defending side's losses
     * @param int|float $defenderCrystal crystal from the defending side's losses
     * @param int|float $attackerSilica  silica from the attacking side's blueprint losses
     * @param int|float $defenderSilica  silica from the defending side's blueprint losses
     */
    public function __construct(
        public readonly int|float $attackerMetal,
        public readonly int|float $attackerCrystal,
        public readonly int|float $defenderMetal,
        public readonly int|float $defenderCrystal,
        public readonly int|float $attackerSilica = 0,
        public readonly int|float $defenderSilica = 0,
    ) {}

    public function metal(): int|float
    {
        return $this->attackerMetal + $this->defenderMetal;
    }

    public function crystal(): int|float
    {
        return $this->attackerCrystal + $this->defenderCrystal;
    }

    public function silica(): int|float
    {
        return $this->attackerSilica + $this->defenderSilica;
    }

    /**
     * @param int $resourceId RESOURCE_METAL (901), RESOURCE_CRYSTAL (902), or RESOURCE_SILICA (904)
     */
    public function total(int $resourceId): int|float
    {
        return match ($resourceId) {
            RESOURCE_METAL => $this->metal(),
            RESOURCE_CRYSTAL => $this->crystal(),
            RESOURCE_SILICA => $this->silica(),
            default => 0,
        };
    }

    /**
     * @return array{901: int|float, 902: int|float, 904: int|float}
     */
    public function totals(): array
    {
        return [
            RESOURCE_METAL => $this->metal(),
            RESOURCE_CRYSTAL => $this->crystal(),
            RESOURCE_SILICA => $this->silica(),
        ];
    }

    /**
     * @return array{attacker: array{901: int|float, 902: int|float, 904: int|float}, defender: array{901: int|float, 902: int|float, 904: int|float}}
     */
    public function toArray(): array
    {
        return [
            'attacker' => [
                RESOURCE_METAL => $this->attackerMetal,
                RESOURCE_CRYSTAL => $this->attackerCrystal,
                RESOURCE_SILICA => $this->attackerSilica,
            ],
            'defender' => [
                RESOURCE_METAL => $this->defenderMetal,
                RESOURCE_CRYSTAL => $this->defenderCrystal,
                RESOURCE_SILICA => $this->defenderSilica,
            ],
        ];
    }
}
