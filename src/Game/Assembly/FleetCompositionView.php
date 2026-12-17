<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Player-facing fleet and defense composition for the new-economy path.
 * Source of truth is ship_units / defense_units (hull Chinese names + counts).
 * Temporary combat ids (91001+) are never shown as names or numbers.
 */
final class FleetCompositionView
{
    public function __construct(
        private UnitInventory $inventory,
        private BlueprintCombatMapper $mapper = new BlueprintCombatMapper(),
    ) {
    }

    public static function isTempId(int|string $id): bool
    {
        return is_numeric((string) $id) && (int) $id >= BlueprintCombatMapper::TEMP_ID_BASE;
    }

    /**
     * Visible name for a stored id. Never returns the temporary combat number.
     *
     * @param array<int|string, string> $unitNames
     * @param array<int|string, string> $lngTech
     */
    public function label(int|string $id, array $unitNames = [], array $lngTech = []): string
    {
        if (isset($unitNames[$id]) && $unitNames[$id] !== '' && !self::isTempId((string) $unitNames[$id])) {
            return (string) $unitNames[$id];
        }
        if (self::isTempId($id)) {
            return '蓝图单位';
        }
        $lng = $lngTech[$id] ?? $lngTech[(int) $id] ?? '';

        return $lng !== '' ? (string) $lng : (string) $id;
    }

    public function displayName(string $hullKey): string
    {
        return $this->mapper->displayName($hullKey);
    }

    /**
     * @param list<array<string, mixed>> $units
     * @return list<array{key: string, name: string, kind: string, quantity: int, attack: int, cost: array{metal: int, crystal: int, deut: int, silica: int}}>
     */
    public function stacksFromUnits(array $units): array
    {
        $groups = [];
        foreach ($units as $unit) {
            $key = (string) ($unit['hull_key'] ?? $unit['turret_key'] ?? '');
            if ($key === '') {
                $key = 'unknown';
            }
            $kind = (($unit['kind'] ?? '') === AssemblyCatalog::KIND_TURRET || isset($unit['turret_key']))
                ? AssemblyCatalog::KIND_TURRET
                : AssemblyCatalog::KIND_SHIP;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'name' => $this->displayName($key),
                    'kind' => $kind,
                    'quantity' => 0,
                    'attack' => $this->attackOf($unit),
                    'cost' => ['metal' => 0, 'crystal' => 0, 'deut' => 0, 'silica' => 0],
                ];
            }
            $groups[$key]['quantity']++;
            $cost = $this->costOf($unit);
            foreach (['metal', 'crystal', 'deut', 'silica'] as $res) {
                $groups[$key]['cost'][$res] += $cost[$res];
            }
        }

        return array_values($groups);
    }

    /**
     * @return list<array{key: string, name: string, kind: string, quantity: int, attack: int, cost: array{metal: int, crystal: int, deut: int, silica: int}}>
     */
    public function forFleet(int $fleetId): array
    {
        return $this->stacksFromUnits($this->inventory->listInFleet($fleetId));
    }

    /**
     * Parked ships plus turrets on the planet (and optionally hold fleets at that planet).
     *
     * @param list<int> $holdFleetIds
     * @return list<array{key: string, name: string, kind: string, quantity: int, attack: int, cost: array{metal: int, crystal: int, deut: int, silica: int}}>
     */
    public function forPlanet(int $planetId, array $holdFleetIds = []): array
    {
        $units = array_merge(
            $this->inventory->listParkedOnPlanet($planetId),
            $this->inventory->listOnPlanet($planetId, AssemblyCatalog::KIND_TURRET),
        );
        foreach ($holdFleetIds as $fleetId) {
            $units = array_merge($units, $this->inventory->listInFleet((int) $fleetId));
        }

        return $this->stacksFromUnits($units);
    }

    /**
     * @param list<array{quantity?: int}> $stacks
     */
    public function totalQuantity(array $stacks): int
    {
        $n = 0;
        foreach ($stacks as $stack) {
            $n += (int) ($stack['quantity'] ?? 0);
        }

        return $n;
    }

    /**
     * @param list<array{key?: string, cost?: array{metal?: int, crystal?: int, deut?: int}}> $stacks
     * @return array<string, array{0: int, 1: int, 2: int}>
     */
    public function priceIndex(array $stacks): array
    {
        $prices = [];
        foreach ($stacks as $stack) {
            $qty = max(1, (int) ($stack['quantity'] ?? 1));
            $cost = $stack['cost'] ?? [];
            $prices[(string) ($stack['key'] ?? '')] = [
                (int) floor(($cost['metal'] ?? 0) / $qty),
                (int) floor(($cost['crystal'] ?? 0) / $qty),
                (int) floor(($cost['deut'] ?? 0) / $qty),
            ];
        }

        return $prices;
    }

    public function inventory(): UnitInventory
    {
        return $this->inventory;
    }

    /**
     * @param array<string, mixed> $unit
     * @return array{metal: int, crystal: int, deut: int, silica: int}
     */
    private function attackOf(array $unit): int
    {
        $snap = $unit['stats_snapshot_json'] ?? $unit['factory'] ?? [];
        if (is_string($snap)) {
            $decoded = json_decode($snap, true);
            $snap = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($snap)) {
            return 0;
        }

        return (int) ($snap['attack'] ?? 0);
    }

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
}
