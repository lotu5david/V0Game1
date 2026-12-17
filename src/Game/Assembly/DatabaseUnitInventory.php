<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Inserts into the already-settled ship_units / defense_units tables
 * (migration_1795700100). Does not invent a second instance table set.
 */
final class DatabaseUnitInventory implements UnitInventory
{
    public function __construct(private object $db)
    {
    }

    public function insert(array $row): array
    {
        $kind = (string) $row['kind'];
        $stats = $this->encode($row['stats_snapshot_json'] ?? []);
        $cost = $this->encode($row['cost_json'] ?? []);
        $eq = $row['equipment_json'] ?? null;
        $eqSql = ($eq === null || $eq === '') ? null : $this->encode($eq);
        $params = [
            ':universe' => (int) $row['universe'],
            ':owner_id' => (int) $row['owner_id'],
            ':planet_id' => $row['planet_id'] ?? null,
            ':design_id' => $row['design_id'] ?? null,
            ':design_hash' => (string) ($row['design_hash'] ?? ''),
            ':stats' => $stats,
            ':cost' => $cost,
            ':eq' => $eqSql,
            ':created_at' => (int) ($row['created_at'] ?? 0),
        ];
        try {
            if ($kind === AssemblyCatalog::KIND_TURRET) {
                $params[':turret_key'] = (string) ($row['turret_key'] ?? $row['hull_key'] ?? '');
                $this->db->insert(
                    'INSERT INTO %%DEFENSE_UNITS%%
                        (universe, owner_id, planet_id, design_id, design_hash, turret_key, stats_snapshot_json, cost_json, equipment_json, created_at)
                     VALUES
                        (:universe, :owner_id, :planet_id, :design_id, :design_hash, :turret_key, :stats, :cost, :eq, :created_at);',
                    $params,
                );
            } else {
                $params[':fleet_id'] = $row['fleet_id'] ?? null;
                $params[':hull_key'] = (string) ($row['hull_key'] ?? '');
                $this->db->insert(
                    'INSERT INTO %%SHIP_UNITS%%
                        (universe, owner_id, planet_id, fleet_id, design_id, design_hash, hull_key, stats_snapshot_json, cost_json, equipment_json, created_at)
                     VALUES
                        (:universe, :owner_id, :planet_id, :fleet_id, :design_id, :design_hash, :hull_key, :stats, :cost, :eq, :created_at);',
                    $params,
                );
            }
            if (method_exists($this->db, 'lastInsertId')) {
                $row['id'] = (int) $this->db->lastInsertId();
            }
        } catch (\Throwable) {
            // fail soft
        }

        return $row;
    }

    public function find(string $kind, int $id): ?array
    {
        $table = $kind === AssemblyCatalog::KIND_TURRET ? '%%DEFENSE_UNITS%%' : '%%SHIP_UNITS%%';
        try {
            $row = $this->db->selectSingle("SELECT * FROM $table WHERE id = :id;", [':id' => $id]);
        } catch (\Throwable) {
            return null;
        }
        if (!$row) {
            return null;
        }
        $row['kind'] = $kind;
        if ($kind === AssemblyCatalog::KIND_TURRET && empty($row['hull_key'])) {
            $row['hull_key'] = $row['turret_key'] ?? '';
        }

        return $row;
    }

    public function delete(string $kind, int $id): void
    {
        $table = $kind === AssemblyCatalog::KIND_TURRET ? '%%DEFENSE_UNITS%%' : '%%SHIP_UNITS%%';
        try {
            $this->db->delete("DELETE FROM $table WHERE id = :id;", [':id' => $id]);
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function listOnPlanet(int $planetId, string $kind): array
    {
        $table = $kind === AssemblyCatalog::KIND_TURRET ? '%%DEFENSE_UNITS%%' : '%%SHIP_UNITS%%';
        try {
            $rows = $this->db->select("SELECT * FROM $table WHERE planet_id = :id ORDER BY id;", [':id' => $planetId]);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $row['kind'] = $kind;
            if ($kind === AssemblyCatalog::KIND_TURRET) {
                $row['hull_key'] = $row['turret_key'] ?? '';
            }
            $out[] = $row;
        }

        return $out;
    }


    public function listInFleet(int $fleetId): array
    {
        try {
            $rows = $this->db->select(
                'SELECT * FROM %%SHIP_UNITS%% WHERE fleet_id = :id ORDER BY id;',
                [':id' => $fleetId],
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $row['kind'] = AssemblyCatalog::KIND_SHIP;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Parked ships: on the planet and not assigned to a fleet.
     *
     * @return list<array<string, mixed>>
     */
    public function listParkedOnPlanet(int $planetId): array
    {
        try {
            $rows = $this->db->select(
                'SELECT * FROM %%SHIP_UNITS%% WHERE planet_id = :id AND fleet_id IS NULL ORDER BY id;',
                [':id' => $planetId],
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $row['kind'] = AssemblyCatalog::KIND_SHIP;
            $out[] = $row;
        }

        return $out;
    }

    public function countInTransitColonizers(int $universe, int $ownerId): int
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT COUNT(*) AS n FROM %%SHIP_UNITS%%
                 WHERE universe = :u AND owner_id = :id AND hull_key = :hull AND fleet_id IS NOT NULL;',
                [':u' => $universe, ':id' => $ownerId, ':hull' => 'colonizer'],
            );
        } catch (\Throwable) {
            return 0;
        }

        return (int) ($row['n'] ?? 0);
    }

    private function encode(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return json_encode($value ?? [], JSON_UNESCAPED_UNICODE) ?: '{}';
    }
    public function parkFleet(int $fleetId, int $planetId): int
    {
        try {
            return (int) $this->db->update(
                'UPDATE %%SHIP_UNITS%% SET fleet_id = NULL, planet_id = :planetId WHERE fleet_id = :fleetId;',
                [':planetId' => $planetId, ':fleetId' => $fleetId],
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    public function assignToFleet(int $fleetId, array $unitIds): int
    {
        $ids = array_values(array_unique(array_map('intval', $unitIds)));
        if ($ids === []) {
            return 0;
        }
        try {
            $placeholders = [];
            $params = [':fleetId' => $fleetId];
            foreach ($ids as $i => $id) {
                $key = ':id' . $i;
                $placeholders[] = $key;
                $params[$key] = $id;
            }
            return (int) $this->db->update(
                'UPDATE %%SHIP_UNITS%% SET fleet_id = :fleetId, planet_id = NULL
                 WHERE id IN (' . implode(', ', $placeholders) . ') AND fleet_id IS NULL;',
                $params,
            );
        } catch (\Throwable) {
            return 0;
        }
    }
}
