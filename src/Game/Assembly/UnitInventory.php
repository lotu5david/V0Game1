<?php

declare(strict_types=1);

namespace App\Game\Assembly;

interface UnitInventory
{
    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function insert(array $row): array;

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $kind, int $id): ?array;

    public function delete(string $kind, int $id): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listOnPlanet(int $planetId, string $kind): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listInFleet(int $fleetId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listParkedOnPlanet(int $planetId): array;

    public function countInTransitColonizers(int $universe, int $ownerId): int;

    /** Park all ships of a fleet on a planet (clear fleet_id). */
    public function parkFleet(int $fleetId, int $planetId): int;

    /**
     * Assign parked ships (by id) to a fleet and clear their planet_id.
     *
     * @param list<int> $unitIds
     */
    public function assignToFleet(int $fleetId, array $unitIds): int;
}
