<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Temporary combat stacks for unmodified units that share a factory snapshot.
 * Inventory stays one row per unit; this only groups for the engine intake.
 *
 * Mapping: structure, shield, attack, quantity, speed (speed is for marching).
 * The live engines receive these stacks via BlueprintCombatMapper (Rust
 * pass-through with in-memory temporary ship ids starting at 91001).
 */
final class CombatSnapshotAggregator
{
    /**
     * @param list<array<string, mixed>> $units
     * @return list<array{design_hash: string, hull_key: string, structure: int, shield: int, attack: int, speed: int, quantity: int, ids: list<int>}>
     */
    public function aggregate(array $units): array
    {
        $groups = [];
        foreach ($units as $unit) {
            if ($this->isModified($unit)) {
                $groups[] = $this->stack($unit, 1, [(int) ($unit['id'] ?? 0)]);
                continue;
            }
            $hash = (string) ($unit['design_hash'] ?? '');
            $stats = $this->stats($unit);
            $key = $hash . '|' . implode(',', $stats);
            if (!isset($groups[$key])) {
                $groups[$key] = $this->stack($unit, 0, []);
            }
            $groups[$key]['quantity']++;
            if (!empty($unit['id'])) {
                $groups[$key]['ids'][] = (int) $unit['id'];
            }
        }

        return array_values($groups);
    }

    /**
     * @param array<string, mixed> $unit
     */
    public function isModified(array $unit): bool
    {
        $eq = $unit['equipment_json'] ?? null;
        if ($eq === null || $eq === '' || $eq === [] || $eq === 'null') {
            return false;
        }
        if (is_string($eq)) {
            $trim = trim($eq);
            return $trim !== '' && $trim !== 'null' && $trim !== '[]' && $trim !== '{}';
        }
        if (is_array($eq)) {
            return $eq !== [];
        }

        return false;
    }

    /**
     * @param array<string, mixed> $unit
     * @param list<int> $ids
     * @return array{design_hash: string, hull_key: string, structure: int, shield: int, attack: int, speed: int, quantity: int, ids: list<int>}
     */
    private function stack(array $unit, int $quantity, array $ids): array
    {
        $stats = $this->stats($unit);

        return [
            'design_hash' => (string) ($unit['design_hash'] ?? ''),
            'hull_key' => (string) ($unit['hull_key'] ?? $unit['turret_key'] ?? ''),
            'structure' => $stats[0],
            'shield' => $stats[1],
            'attack' => $stats[2],
            'speed' => $stats[3],
            'quantity' => $quantity,
            'ids' => $ids,
        ];
    }

    /**
     * @param array<string, mixed> $unit
     * @return array{0:int,1:int,2:int,3:int}
     */
    private function stats(array $unit): array
    {
        $snap = $unit['stats_snapshot_json'] ?? $unit['factory'] ?? [];
        if (is_string($snap)) {
            $decoded = json_decode($snap, true);
            $snap = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($snap)) {
            $snap = [];
        }

        return [
            (int) ($snap['structure'] ?? 0),
            (int) ($snap['shield'] ?? 0),
            (int) ($snap['attack'] ?? 0),
            (int) ($snap['speed'] ?? 0),
        ];
    }
}
