<?php

declare(strict_types=1);

namespace App\Game\Assembly;

final class ArrayUnitInventory implements UnitInventory
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $rows = [
        AssemblyCatalog::KIND_SHIP => [],
        AssemblyCatalog::KIND_TURRET => [],
    ];

    private int $nextId = 1;

    public function insert(array $row): array
    {
        $kind = (string) $row['kind'];
        if (empty($row['id'])) {
            $row['id'] = $this->nextId++;
        } else {
            $this->nextId = max($this->nextId, ((int) $row['id']) + 1);
        }
        $row['id'] = (int) $row['id'];
        $this->rows[$kind][$row['id']] = $row;

        return $row;
    }

    public function find(string $kind, int $id): ?array
    {
        return $this->rows[$kind][$id] ?? null;
    }

    public function delete(string $kind, int $id): void
    {
        unset($this->rows[$kind][$id]);
    }

    public function listOnPlanet(int $planetId, string $kind): array
    {
        $out = [];
        foreach ($this->rows[$kind] ?? [] as $row) {
            if ((int) ($row['planet_id'] ?? 0) === $planetId) {
                $out[] = $row;
            }
        }
        usort($out, static fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));

        return $out;
    }

    public function countInTransitColonizers(int $universe, int $ownerId): int
    {
        $n = 0;
        foreach ($this->rows[AssemblyCatalog::KIND_SHIP] as $row) {
            if ((int) $row['universe'] !== $universe || (int) $row['owner_id'] !== $ownerId) {
                continue;
            }
            if (($row['hull_key'] ?? '') !== 'colonizer') {
                continue;
            }
            if (!empty($row['fleet_id'])) {
                $n++;
            }
        }

        return $n;
    }


    public function listInFleet(int $fleetId): array
    {
        $out = [];
        foreach ($this->rows[AssemblyCatalog::KIND_SHIP] ?? [] as $row) {
            if ((int) ($row['fleet_id'] ?? 0) === $fleetId) {
                $out[] = $row;
            }
        }
        usort($out, static fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));

        return $out;
    }

    /**
     * Parked ships: on the planet and not in a fleet.
     *
     * @return list<array<string, mixed>>
     */
    public function listParkedOnPlanet(int $planetId): array
    {
        $out = [];
        foreach ($this->rows[AssemblyCatalog::KIND_SHIP] ?? [] as $row) {
            if ((int) ($row['planet_id'] ?? 0) === $planetId && empty($row['fleet_id'])) {
                $out[] = $row;
            }
        }
        usort($out, static fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));

        return $out;
    }
    /**
     * @return list<array<string, mixed>>
     */
    public function all(string $kind): array
    {
        return array_values($this->rows[$kind] ?? []);
    }
    public function parkFleet(int $fleetId, int $planetId): int
    {
        $n = 0;
        foreach ($this->rows[AssemblyCatalog::KIND_SHIP] ?? [] as $id => $row) {
            if ((int) ($row['fleet_id'] ?? 0) === $fleetId) {
                $this->rows[AssemblyCatalog::KIND_SHIP][$id]['fleet_id'] = null;
                $this->rows[AssemblyCatalog::KIND_SHIP][$id]['planet_id'] = $planetId;
                $n++;
            }
        }

        return $n;
    }

    public function assignToFleet(int $fleetId, array $unitIds): int
    {
        $want = array_fill_keys(array_map('intval', $unitIds), true);
        $n = 0;
        foreach ($this->rows[AssemblyCatalog::KIND_SHIP] ?? [] as $id => $row) {
            if (!isset($want[(int) $id])) {
                continue;
            }
            if (!empty($row['fleet_id'])) {
                continue;
            }
            $this->rows[AssemblyCatalog::KIND_SHIP][$id]['fleet_id'] = $fleetId;
            $this->rows[AssemblyCatalog::KIND_SHIP][$id]['planet_id'] = null;
            $n++;
        }

        return $n;
    }
}
