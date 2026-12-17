<?php

declare(strict_types=1);

namespace App\Game\Assembly;

use App\Game\BattleEngine\BattleFleet;

/**
 * Wires factory-snapshot stacks into a fight and splits losses back to instance rows.
 * Inventory, fleet lists and planet defense stay one row per unit.
 */
final class BlueprintCombatBridge
{
    public function __construct(
        private UnitInventory $inventory,
        private BlueprintCombatMapper $mapper = new BlueprintCombatMapper(),
    ) {
    }

    public function mapper(): BlueprintCombatMapper
    {
        return $this->mapper;
    }

    public function inventory(): UnitInventory
    {
        return $this->inventory;
    }

    /**
     * @return array{units: array<int, int>, table: array<int, array<string, mixed>>, names: array<int, string>, next_id: int}
     */
    public function mapFleet(int $fleetId, int $nextId = BlueprintCombatMapper::TEMP_ID_BASE): array
    {
        return $this->mapper->mapUnits($this->inventory->listInFleet($fleetId), $nextId);
    }

    /**
     * Parked ships plus turrets on the planet (fleet 0).
     *
     * @return array{units: array<int, int>, table: array<int, array<string, mixed>>, names: array<int, string>, next_id: int}
     */
    public function mapPlanet(int $planetId, int $nextId = BlueprintCombatMapper::TEMP_ID_BASE): array
    {
        $units = array_merge(
            $this->inventory->listParkedOnPlanet($planetId),
            $this->inventory->listOnPlanet($planetId, AssemblyCatalog::KIND_TURRET),
        );

        return $this->mapper->mapUnits($units, $nextId);
    }

    public function attach(BattleFleet $fleet, array $mapped): BattleFleet
    {
        $fleet->units = $mapped['units'];
        $fleet->statOverrides = $mapped['table'];

        return $fleet;
    }

    /**
     * Delete lost instance rows. Rule: within each stack, sort ids ascending
     * and delete the first (start - remaining) rows. Survivors stay separate rows.
     *
     * @return array{delete: list<array{kind: string, id: int}>, turrets_lost: int, names: array<int, string>}
     */
    public function applyLosses(BattleFleet $fleet): array
    {
        $split = $this->mapper->splitLosses($fleet->statOverrides, $fleet->units);
        $turrets = 0;
        foreach ($split['delete'] as $row) {
            $this->inventory->delete((string) $row['kind'], (int) $row['id']);
            if ($row['kind'] === AssemblyCatalog::KIND_TURRET) {
                $turrets++;
            }
        }

        return [
            'delete' => $split['delete'],
            'turrets_lost' => $turrets,
            'names' => $split['names'],
        ];
    }

    /**
     * Free cargo of one attacking fleet from snapshot cargo (not ElementCatalog).
     */
    public static function snapshotCargo(BattleFleet $fleet): int|float
    {
        $sum = 0;
        foreach ($fleet->units as $element => $amount) {
            if (!isset($fleet->statOverrides[$element])) {
                continue;
            }
            $sum += ((int) ($fleet->statOverrides[$element]['cargo'] ?? 0)) * $amount;
        }

        return $sum;
    }
}
