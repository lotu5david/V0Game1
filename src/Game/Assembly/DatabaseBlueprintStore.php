<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Persistence against the uni*_blueprints / uni*_blueprint_account tables
 * (tokens registered in Game/Support/tables.php). save() throws on failure.
 */
final class DatabaseBlueprintStore implements BlueprintStore
{
    public function __construct(private object $db)
    {
    }

    public function save(array $row): array
    {
        $parts = $row['parts'] ?? [];
        if (!is_string($parts)) {
            $parts = json_encode($parts, JSON_UNESCAPED_UNICODE);
        }
        $payload = [
            ':universe' => (int) $row['universe'],
            ':user_id' => (int) $row['user_id'],
            ':kind' => (string) $row['kind'],
            ':hull_key' => (string) $row['hull_key'],
            ':name' => (string) $row['name'],
            ':parts_json' => $parts,
            ':active' => !empty($row['active']) ? 1 : 0,
            ':ap_used' => (int) ($row['ap_used'] ?? 0),
            ':ap_max' => (int) ($row['ap_max'] ?? 0),
            ':stats_json' => $this->encode($row['stats'] ?? []),
            ':factory_json' => $this->encode($row['factory'] ?? []),
            ':cost_json' => $this->encode($row['cost'] ?? []),
            ':time_1x' => (int) ($row['time_1x'] ?? 0),
            ':design_hash' => (string) ($row['design_hash'] ?? ''),
            ':created_at' => (int) ($row['created_at'] ?? 0),
            ':updated_at' => (int) ($row['updated_at'] ?? 0),
        ];
        $isNew = empty($row['id']);
        // No fail-soft here: a failed INSERT/UPDATE must surface, never look saved.
        if ($isNew) {
            $ok = $this->db->insert(
                'INSERT INTO %%BLUEPRINTS%%
                    (universe, user_id, kind, hull_key, name, parts_json, active, ap_used, ap_max, stats_json, factory_json, cost_json, time_1x, design_hash, created_at, updated_at)
                 VALUES
                    (:universe, :user_id, :kind, :hull_key, :name, :parts_json, :active, :ap_used, :ap_max, :stats_json, :factory_json, :cost_json, :time_1x, :design_hash, :created_at, :updated_at);',
                $payload,
            );
            if ($ok === false) {
                throw new \RuntimeException('blueprint insert failed');
            }
            if (method_exists($this->db, 'lastInsertId')) {
                $row['id'] = (int) $this->db->lastInsertId();
            }
            if (empty($row['id'])) {
                throw new \RuntimeException('blueprint insert returned no id');
            }
        } else {
            $payload[':id'] = (int) $row['id'];
            $ok = $this->db->update(
                'UPDATE %%BLUEPRINTS%% SET
                    kind = :kind, hull_key = :hull_key, name = :name, parts_json = :parts_json, active = :active,
                    ap_used = :ap_used, ap_max = :ap_max, stats_json = :stats_json, factory_json = :factory_json,
                    cost_json = :cost_json, time_1x = :time_1x, design_hash = :design_hash, updated_at = :updated_at,
                    universe = :universe, user_id = :user_id, created_at = :created_at
                 WHERE id = :id;',
                $payload,
            );
            if ($ok === false) {
                throw new \RuntimeException('blueprint update failed');
            }
        }

        return $row;
    }

    public function find(int $id): ?array
    {
        try {
            $row = $this->db->selectSingle('SELECT * FROM %%BLUEPRINTS%% WHERE id = :id;', [':id' => $id]);
        } catch (\Throwable) {
            return null;
        }

        return $row ? $this->hydrate($row) : null;
    }

    public function listForUser(int $universe, int $userId): array
    {
        try {
            $rows = $this->db->select(
                'SELECT * FROM %%BLUEPRINTS%% WHERE universe = :u AND user_id = :id ORDER BY id;',
                [':u' => $universe, ':id' => $userId],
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

    public function extraSlots(int $universe, int $userId, string $kind): int
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT extra_ship_slots, extra_turret_slots FROM %%BLUEPRINT_ACCOUNT%% WHERE universe = :u AND user_id = :id;',
                [':u' => $universe, ':id' => $userId],
            );
        } catch (\Throwable) {
            return 0;
        }
        if (!$row) {
            return 0;
        }
        $col = $kind === AssemblyCatalog::KIND_TURRET ? 'extra_turret_slots' : 'extra_ship_slots';

        return (int) ($row[$col] ?? 0);
    }

    public function setExtraSlots(int $universe, int $userId, string $kind, int $count): void
    {
        $count = max(0, $count);
        $ship = $kind === AssemblyCatalog::KIND_SHIP ? $count : $this->extraSlots($universe, $userId, AssemblyCatalog::KIND_SHIP);
        $turret = $kind === AssemblyCatalog::KIND_TURRET ? $count : $this->extraSlots($universe, $userId, AssemblyCatalog::KIND_TURRET);
        if ($kind === AssemblyCatalog::KIND_SHIP) {
            $ship = $count;
        } else {
            $turret = $count;
        }
        try {
            $this->db->nativeQuery(
                'INSERT INTO %%BLUEPRINT_ACCOUNT%% (universe, user_id, extra_ship_slots, extra_turret_slots)
                 VALUES (:u, :id, :ship, :turret)
                 ON DUPLICATE KEY UPDATE extra_ship_slots = :ship, extra_turret_slots = :turret;',
                [':u' => $universe, ':id' => $userId, ':ship' => $ship, ':turret' => $turret],
            );
        } catch (\Throwable) {
            try {
                $this->db->update(
                    'INSERT INTO %%BLUEPRINT_ACCOUNT%% (universe, user_id, extra_ship_slots, extra_turret_slots)
                     VALUES (:u, :id, :ship, :turret)
                     ON DUPLICATE KEY UPDATE extra_ship_slots = :ship, extra_turret_slots = :turret;',
                    [':u' => $universe, ':id' => $userId, ':ship' => $ship, ':turret' => $turret],
                );
            } catch (\Throwable) {
                // fail soft
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['universe'] = (int) $row['universe'];
        $row['user_id'] = (int) $row['user_id'];
        $row['active'] = !empty($row['active']);
        $row['parts'] = $this->decode($row['parts_json'] ?? '[]');
        $row['stats'] = $this->decode($row['stats_json'] ?? '[]');
        $row['factory'] = $this->decode($row['factory_json'] ?? '[]');
        $row['cost'] = $this->decode($row['cost_json'] ?? '[]');
        $row['time_1x'] = (int) ($row['time_1x'] ?? 0);

        return $row;
    }

    private function encode(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return json_encode($value ?? [], JSON_UNESCAPED_UNICODE) ?: '[]';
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
