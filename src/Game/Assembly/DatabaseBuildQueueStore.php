<?php

declare(strict_types=1);

namespace App\Game\Assembly;

final class DatabaseBuildQueueStore implements BuildQueueStore
{
    public function __construct(private object $db)
    {
    }

    public function enqueue(array $row): array
    {
        try {
            $this->db->insert(
                'INSERT INTO %%BLUEPRINT_BUILD_QUEUE%%
                    (universe, user_id, planet_id, blueprint_id, kind, hull_key, design_hash, quantity, time_actual, time_1x, cost_json, stats_snapshot_json, created_at)
                 VALUES
                    (:universe, :user_id, :planet_id, :blueprint_id, :kind, :hull_key, :design_hash, :quantity, :time_actual, :time_1x, :cost_json, :stats_snapshot_json, :created_at);',
                $this->params($row),
            );
            if (method_exists($this->db, 'lastInsertId')) {
                $row['id'] = (int) $this->db->lastInsertId();
            }
        } catch (\Throwable) {
            // fail soft
        }

        return $row;
    }

    public function listForPlanet(int $planetId): array
    {
        try {
            $rows = $this->db->select(
                'SELECT * FROM %%BLUEPRINT_BUILD_QUEUE%% WHERE planet_id = :id ORDER BY id;',
                [':id' => $planetId],
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[] = $this->hydrate($row);
        }

        return $out;
    }

    public function save(array $row): void
    {
        try {
            $params = $this->params($row);
            $params[':id'] = (int) $row['id'];
            $this->db->update(
                'UPDATE %%BLUEPRINT_BUILD_QUEUE%% SET
                    quantity = :quantity, time_actual = :time_actual, time_1x = :time_1x,
                    cost_json = :cost_json, stats_snapshot_json = :stats_snapshot_json,
                    design_hash = :design_hash, hull_key = :hull_key, kind = :kind,
                    blueprint_id = :blueprint_id, universe = :universe, user_id = :user_id,
                    planet_id = :planet_id, created_at = :created_at
                 WHERE id = :id;',
                $params,
            );
        } catch (\Throwable) {
            // fail soft
        }
    }

    public function delete(int $id): void
    {
        try {
            $this->db->delete('DELETE FROM %%BLUEPRINT_BUILD_QUEUE%% WHERE id = :id;', [':id' => $id]);
        } catch (\Throwable) {
            // fail soft
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function params(array $row): array
    {
        return [
            ':universe' => (int) ($row['universe'] ?? 0),
            ':user_id' => (int) ($row['user_id'] ?? 0),
            ':planet_id' => (int) ($row['planet_id'] ?? 0),
            ':blueprint_id' => (int) ($row['blueprint_id'] ?? 0),
            ':kind' => (string) ($row['kind'] ?? ''),
            ':hull_key' => (string) ($row['hull_key'] ?? ''),
            ':design_hash' => (string) ($row['design_hash'] ?? ''),
            ':quantity' => (int) ($row['quantity'] ?? 0),
            ':time_actual' => (int) ($row['time_actual'] ?? 0),
            ':time_1x' => (int) ($row['time_1x'] ?? 0),
            ':cost_json' => $this->encode($row['cost_json'] ?? []),
            ':stats_snapshot_json' => $this->encode($row['stats_snapshot_json'] ?? []),
            ':created_at' => (int) ($row['created_at'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['quantity'] = (int) $row['quantity'];
        $row['time_actual'] = (int) $row['time_actual'];
        $row['cost_json'] = $this->decode($row['cost_json'] ?? []);
        $row['stats_snapshot_json'] = $this->decode($row['stats_snapshot_json'] ?? []);

        return $row;
    }

    private function encode(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return json_encode($value ?? [], JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
