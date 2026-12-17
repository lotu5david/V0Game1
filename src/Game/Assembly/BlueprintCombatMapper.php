<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Maps instance rows into temporary combat stacks for the existing engines.
 *
 * The Rust protocol already accepts per-stack attack, hull (structure), shield
 * and amount (pass-through). Temporary numeric ids start at TEMP_ID_BASE and
 * never go into vars / universe=0. Speed is kept on the stack for marching
 * and reports; it is not a combat-round input.
 *
 * After the fight, losses are split back by deleting instance rows. Rule:
 * within each stack, sort ids ascending and delete the first (start - remaining)
 * rows. Survivors stay one row each and are not merged.
 */
final class BlueprintCombatMapper
{
    /** Reserved in-memory ship ids for one fight. Not written to vars. */
    public const TEMP_ID_BASE = 91001;

    public function __construct(
        private CombatSnapshotAggregator $aggregator = new CombatSnapshotAggregator(),
        private AssemblyCatalog $catalog = new AssemblyCatalog(),
    ) {
    }

    /**
     * @param list<array<string, mixed>> $units
     * @return array{units: array<int, int>, table: array<int, array<string, mixed>>, names: array<int, string>, next_id: int}
     */
    public function mapUnits(array $units, int $nextId = self::TEMP_ID_BASE): array
    {
        $stacks = $this->aggregator->aggregate($units);
        $unitMap = [];
        $table = [];
        $names = [];
        foreach ($stacks as $stack) {
            if ($stack['quantity'] <= 0) {
                continue;
            }
            $ids = $stack['ids'];
            sort($ids, SORT_NUMERIC);
            $shipId = $nextId++;
            $source = $this->sourceUnit($units, $ids);
            $kind = $this->kindOf($source, (string) $stack['hull_key']);
            $cost = $this->costOf($source);
            $cargo = $this->cargoOf($source);
            $name = $this->displayName((string) $stack['hull_key']);
            $row = [
                'shipid' => $shipId,
                'kind' => $kind,
                'hull_key' => (string) $stack['hull_key'],
                'name' => $name,
                'design_hash' => (string) $stack['design_hash'],
                'structure' => (int) $stack['structure'],
                'shield' => (int) $stack['shield'],
                'attack' => (int) $stack['attack'],
                'speed' => (int) $stack['speed'],
                'cargo' => $cargo,
                'cost' => $cost,
                'quantity' => (int) $stack['quantity'],
                'ids' => $ids,
            ];
            $table[$shipId] = $row;
            $unitMap[$shipId] = (int) $stack['quantity'];
            $names[$shipId] = $name;
        }

        return ['units' => $unitMap, 'table' => $table, 'names' => $names, 'next_id' => $nextId];
    }

    /**
     * Rust engine ship entry (key order matches BattleEngineRust::engineFleets).
     * Attack / hull / shield are the factory snapshot as-is (no classic tech multiply).
     * Rapid fire is empty. explode is 0.7 for ships and 0 for turrets.
     *
     * @param array<string, mixed> $row table row
     * @return array<string, mixed>
     */
    public function rustShipEntry(array $row, int $amount): array
    {
        $kind = (string) ($row['kind'] ?? AssemblyCatalog::KIND_SHIP);

        return [
            'shipid'    => (int) $row['shipid'],
            'attack'    => (float) $row['attack'],
            'hull'      => (float) $row['structure'],
            'shield'    => (float) $row['shield'],
            'bigshield' => false,
            'stun'      => 0,
            'explode'   => $kind === AssemblyCatalog::KIND_TURRET ? 0 : 0.7,
            'amount'    => $amount,
            'rapidfire' => new \stdClass(),
        ];
    }

    /**
     * Ids to delete for one stack: ascending id, first (start - remaining) rows.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function idsToDestroy(array $ids, int $startQuantity, int $remaining): array
    {
        $sorted = $ids;
        sort($sorted, SORT_NUMERIC);
        $lost = max(0, $startQuantity - max(0, $remaining));
        if ($lost <= 0) {
            return [];
        }

        return array_values(array_slice($sorted, 0, min($lost, count($sorted))));
    }

    /**
     * @param array<int, array<string, mixed>> $table
     * @param array<int, int> $remainingUnits shipid => remaining count
     * @return array{delete: list<array{kind: string, id: int}>, names: array<int, string>}
     */
    public function splitLosses(array $table, array $remainingUnits): array
    {
        $delete = [];
        foreach ($table as $shipId => $row) {
            $start = (int) $row['quantity'];
            $remain = (int) ($remainingUnits[$shipId] ?? 0);
            foreach ($this->idsToDestroy($row['ids'] ?? [], $start, $remain) as $id) {
                $delete[] = ['kind' => (string) $row['kind'], 'id' => $id];
            }
        }

        return ['delete' => $delete, 'names' => $this->namesOf($table)];
    }

    /**
     * Remaining amounts from a battlerust JSON result, last non-empty round per fleet.
     *
     * @return array<int|string, array<int, int>> fleetId => shipId => amount
     */
    public function remainingFromRustOutput(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !isset($decoded['rounds']) || !is_array($decoded['rounds'])) {
            return [];
        }
        $out = [];
        foreach ($decoded['rounds'] as $round) {
            foreach (['attacker', 'defender'] as $side) {
                $stats = $round[$side]['Roundstats'] ?? [];
                if (!is_array($stats)) {
                    continue;
                }
                foreach ($stats as $fleetId => $ships) {
                    if (!is_array($ships)) {
                        continue;
                    }
                    foreach ($ships as $shipId => $row) {
                        $out[$fleetId][(int) $shipId] = (int) ($row['amount'] ?? 0);
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $table
     * @return array<int, string>
     */
    public function namesOf(array $table): array
    {
        $names = [];
        foreach ($table as $id => $row) {
            $names[(int) $id] = (string) ($row['name'] ?? $this->displayName((string) ($row['hull_key'] ?? '')));
        }

        return $names;
    }

    public function displayName(string $hullKey): string
    {
        $hull = $this->catalog->hull($hullKey);

        return $hull['name'] ?? ($hullKey !== '' ? $hullKey : '蓝图单位');
    }

    public function isTempId(int $id): bool
    {
        return $id >= self::TEMP_ID_BASE;
    }

    /**
     * @param list<array<string, mixed>> $units
     * @param list<int> $ids
     * @return array<string, mixed>
     */
    private function sourceUnit(array $units, array $ids): array
    {
        $want = $ids[0] ?? 0;
        foreach ($units as $unit) {
            if ((int) ($unit['id'] ?? 0) === $want) {
                return $unit;
            }
        }

        return $units[0] ?? [];
    }

    /**
     * @param array<string, mixed> $unit
     */
    private function kindOf(array $unit, string $hullKey): string
    {
        if (($unit['kind'] ?? '') === AssemblyCatalog::KIND_TURRET || isset($unit['turret_key'])) {
            return AssemblyCatalog::KIND_TURRET;
        }
        $hull = $this->catalog->hull($hullKey);
        if ($hull && ($hull['kind'] ?? '') === AssemblyCatalog::KIND_TURRET) {
            return AssemblyCatalog::KIND_TURRET;
        }

        return AssemblyCatalog::KIND_SHIP;
    }

    /**
     * @param array<string, mixed> $unit
     * @return array{metal: int, crystal: int, deut: int, silica: int}
     */
    private function costOf(array $unit): array
    {
        $cost = $unit['cost_json'] ?? [];
        if (is_string($cost)) {
            $decoded = json_decode($cost, true);
            $cost = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($cost)) {
            $cost = [];
        }

        return [
            'metal' => (int) ($cost['metal'] ?? 0),
            'crystal' => (int) ($cost['crystal'] ?? 0),
            'deut' => (int) ($cost['deut'] ?? 0),
            'silica' => (int) ($cost['silica'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $unit
     */
    private function cargoOf(array $unit): int
    {
        $snap = $unit['stats_snapshot_json'] ?? $unit['factory'] ?? [];
        if (is_string($snap)) {
            $decoded = json_decode($snap, true);
            $snap = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($snap)) {
            return 0;
        }

        return (int) ($snap['cargo'] ?? 0);
    }
}
