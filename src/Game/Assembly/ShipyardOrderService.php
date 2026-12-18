<?php

declare(strict_types=1);

namespace App\Game\Assembly;

use App\Game\Core\Database;
use App\Game\Government\GovernmentService;

/**
 * Place hangar orders from active blueprints and complete them into one
 * inventory row per ship or turret. Order quantity is a batch only.
 * Build time_actual = time_1x / shipyard_speed (not also divided by shipyard level).
 */
final class ShipyardOrderService
{
    public function __construct(
        private BlueprintStore $blueprints,
        private BuildQueueStore $queue,
        private UnitInventory $units,
        private AssemblyValidator $validator = new AssemblyValidator(),
        private AssemblyCatalog $catalog = new AssemblyCatalog(),
        private ?object $db = null,
    ) {
    }

    /**
     * @param array<string, mixed> $planet
     * @return array<string, mixed>
     */
    public function placeOrder(
        array $planet,
        int $universe,
        int $userId,
        int $blueprintId,
        int $quantity,
        int|float $shipyardSpeed,
        int $now,
        string $expectedKind = '',
    ): array {
        if ($quantity < 1) {
            return ['ok' => false, 'reason' => 'bad_quantity', 'planet' => $planet, 'order' => null];
        }
        $bp = $this->blueprints->find($blueprintId);
        if ($bp === null || (int) $bp['universe'] !== $universe || (int) $bp['user_id'] !== $userId) {
            return ['ok' => false, 'reason' => 'not_found', 'planet' => $planet, 'order' => null];
        }
        if (empty($bp['active'])) {
            return ['ok' => false, 'reason' => 'archived', 'planet' => $planet, 'order' => null];
        }
        $kind = (string) $bp['kind'];
        if ($expectedKind !== '' && $kind !== $expectedKind) {
            return ['ok' => false, 'reason' => 'wrong_page', 'planet' => $planet, 'order' => null];
        }

        $costOne = $this->validator->sumCost(
            $this->catalog->hull((string) $bp['hull_key']) ?? ['cost' => $bp['cost']],
            $bp['parts'] ?? [],
        );
        $time1x = $this->validator->sumTime(
            $this->catalog->hull((string) $bp['hull_key']) ?? ['time_1x' => (int) ($bp['time_1x'] ?? 0)],
            $bp['parts'] ?? [],
        );
        $stats = $this->validator->sumStats(
            $this->catalog->hull((string) $bp['hull_key']) ?? $bp,
            $bp['parts'] ?? [],
        );
        $factory = $this->catalog->applyFactoryBonus($stats, $this->techsFromPlanetUser($planet), $kind);
        $hash = $this->validator->designHash((string) $bp['hull_key'], $bp['parts'] ?? [], $factory);
        $timeActual = $this->catalog->buildTimeActual($time1x, $shipyardSpeed);
        if ($this->db instanceof Database) {
            $effects = GovernmentService::effectsForUser($this->db, $userId);
            $timePercent = (float) ($effects['ship_build_time_percent'] ?? 0);
            if ($kind === AssemblyCatalog::KIND_SHIP && in_array((string) $bp['hull_key'], ['escort', 'raider', 'cruiser', 'battleship', 'fortress'], true)) {
                $timePercent += (float) ($effects['combat_ship_build_time_percent'] ?? 0);
            }
            $timeActual = GovernmentService::applyPercent($timeActual, ['time_percent' => $timePercent], 'time_percent');
        }

        $total = [];
        foreach (['metal', 'crystal', 'deut', 'silica'] as $k) {
            $total[$k] = $costOne[$k] * $quantity;
        }
        $stock = $this->planetStock($planet);
        foreach (['metal', 'crystal', 'deut', 'silica'] as $k) {
            if ($stock[$k] < $total[$k]) {
                return ['ok' => false, 'reason' => 'insufficient_resources', 'planet' => $planet, 'order' => null, 'need' => $total];
            }
        }

        if ($kind === AssemblyCatalog::KIND_TURRET) {
            $used = (int) ($planet['field_current'] ?? 0) + $this->queuedTurrets((int) $planet['id']) + $quantity;
            $max = (int) ($planet['field_max'] ?? 0);
            if ($max > 0 && $used > $max) {
                return ['ok' => false, 'reason' => 'no_field', 'planet' => $planet, 'order' => null];
            }
        }

        $planet = $this->debitPlanet($planet, $total);
        $order = $this->queue->enqueue([
            'universe' => $universe,
            'user_id' => $userId,
            'planet_id' => (int) $planet['id'],
            'blueprint_id' => (int) $bp['id'],
            'kind' => $kind,
            'hull_key' => (string) $bp['hull_key'],
            'design_hash' => $hash,
            'quantity' => $quantity,
            'time_actual' => $timeActual,
            'time_1x' => $time1x,
            'cost_json' => $costOne,
            'stats_snapshot_json' => $factory,
            'created_at' => $now,
        ]);

        return ['ok' => true, 'reason' => '', 'planet' => $planet, 'order' => $order];
    }

    /**
     * Apply $elapsed seconds of shipyard work to the planet's blueprint queue.
     * Completing N units inserts N inventory rows. Snapshot comes from the
     * order, so later blueprint edits do not change units already queued or launched.
     *
     * @param array<string, mixed> $planet
     * @return array{planet: array<string, mixed>, completed: list<array<string, mixed>>}
     */
    public function advance(array $planet, int $elapsed, int $now): array
    {
        $accrued = (int) ($planet['blueprint_hangar'] ?? 0) + max(0, $elapsed);
        $completed = [];
        foreach ($this->queue->listForPlanet((int) $planet['id']) as $row) {
            $per = max(1, (int) $row['time_actual']);
            $left = (int) $row['quantity'];
            while ($left > 0 && $accrued >= $per) {
                $accrued -= $per;
                $left--;
                $unit = $this->units->insert($this->unitRow($row, $planet, $now));
                $completed[] = $unit;
                if (($row['kind'] ?? '') === AssemblyCatalog::KIND_TURRET) {
                    $planet['field_current'] = (int) ($planet['field_current'] ?? 0) + 1;
                }
            }
            if ($left <= 0) {
                $this->queue->delete((int) $row['id']);
            } else {
                $row['quantity'] = $left;
                $this->queue->save($row);
                break;
            }
        }
        if ($this->queue->listForPlanet((int) $planet['id']) === []) {
            $accrued = 0;
        }
        $planet['blueprint_hangar'] = $accrued;

        return ['planet' => $planet, 'completed' => $completed];
    }

    /**
     * @param array<string, mixed> $planet
     * @return array<string, mixed>
     */
    public function dismantle(array $planet, int $universe, int $userId, string $kind, int $unitId): array
    {
        $unit = $this->units->find($kind, $unitId);
        if ($unit === null || (int) $unit['universe'] !== $universe || (int) $unit['owner_id'] !== $userId) {
            return ['ok' => false, 'reason' => 'not_found', 'planet' => $planet, 'refund' => $this->zeroCost()];
        }
        if ((int) ($unit['planet_id'] ?? 0) !== (int) $planet['id']) {
            return ['ok' => false, 'reason' => 'wrong_planet', 'planet' => $planet, 'refund' => $this->zeroCost()];
        }
        if (!empty($unit['fleet_id'])) {
            return ['ok' => false, 'reason' => 'in_transit', 'planet' => $planet, 'refund' => $this->zeroCost()];
        }
        $cost = $unit['cost_json'] ?? $this->zeroCost();
        if (is_string($cost)) {
            $decoded = json_decode($cost, true);
            $cost = is_array($decoded) ? $decoded : $this->zeroCost();
        }
        $refund = $this->catalog->dismantleRefund([
            'metal' => (int) ($cost['metal'] ?? 0),
            'crystal' => (int) ($cost['crystal'] ?? 0),
            'deut' => (int) ($cost['deut'] ?? 0),
            'silica' => (int) ($cost['silica'] ?? 0),
        ]);
        $planet = $this->creditPlanet($planet, $refund);
        if ($kind === AssemblyCatalog::KIND_TURRET) {
            $planet['field_current'] = max(0, (int) ($planet['field_current'] ?? 0) - 1);
        }
        $this->units->delete($kind, $unitId);

        return ['ok' => true, 'reason' => '', 'planet' => $planet, 'refund' => $refund];
    }

    public function emptyYardMessage(): string
    {
        return AssemblyCatalog::EMPTY_YARD_MESSAGE;
    }

    public function queuedTurrets(int $planetId): int
    {
        $n = 0;
        foreach ($this->queue->listForPlanet($planetId) as $row) {
            if (($row['kind'] ?? '') === AssemblyCatalog::KIND_TURRET) {
                $n += (int) $row['quantity'];
            }
        }

        return $n;
    }

    /**
     * @param array<string, mixed> $planet
     * @return array{metal: int, crystal: int, deut: int, silica: int}
     */
    private function planetStock(array $planet): array
    {
        return [
            'metal' => (int) ($planet['metal'] ?? 0),
            'crystal' => (int) ($planet['crystal'] ?? 0),
            'deut' => (int) ($planet['deuterium'] ?? $planet['deut'] ?? 0),
            'silica' => (int) ($planet['silica'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $planet
     * @param array{metal: int, crystal: int, deut: int, silica: int} $cost
     * @return array<string, mixed>
     */
    private function debitPlanet(array $planet, array $cost): array
    {
        $planet['metal'] = (int) ($planet['metal'] ?? 0) - $cost['metal'];
        $planet['crystal'] = (int) ($planet['crystal'] ?? 0) - $cost['crystal'];
        $deutKey = array_key_exists('deuterium', $planet) ? 'deuterium' : 'deut';
        $planet[$deutKey] = (int) ($planet[$deutKey] ?? 0) - $cost['deut'];
        $planet['silica'] = (int) ($planet['silica'] ?? 0) - $cost['silica'];

        return $planet;
    }

    /**
     * @param array<string, mixed> $planet
     * @param array{metal: int, crystal: int, deut: int, silica: int} $credit
     * @return array<string, mixed>
     */
    private function creditPlanet(array $planet, array $credit): array
    {
        $planet['metal'] = (int) ($planet['metal'] ?? 0) + $credit['metal'];
        $planet['crystal'] = (int) ($planet['crystal'] ?? 0) + $credit['crystal'];
        $deutKey = array_key_exists('deuterium', $planet) ? 'deuterium' : 'deut';
        $planet[$deutKey] = (int) ($planet[$deutKey] ?? 0) + $credit['deut'];
        $planet['silica'] = (int) ($planet['silica'] ?? 0) + $credit['silica'];

        return $planet;
    }

    /**
     * Techs for factory bonus: prefer planet['_techs'] injected by the caller,
     * otherwise empty (no bonus). Controllers pass user techs this way so the
     * order service does not read the user table itself.
     *
     * @param array<string, mixed> $planet
     * @return array<string, int>
     */
    private function techsFromPlanetUser(array $planet): array
    {
        $techs = $planet['_techs'] ?? [];
        if (!is_array($techs)) {
            return [];
        }
        $out = [];
        foreach ($techs as $k => $v) {
            $out[(string) $k] = (int) $v;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $planet
     * @return array<string, mixed>
     */
    private function unitRow(array $order, array $planet, int $now): array
    {
        $kind = (string) $order['kind'];
        $row = [
            'kind' => $kind,
            'universe' => (int) $order['universe'],
            'owner_id' => (int) $order['user_id'],
            'planet_id' => (int) $planet['id'],
            'fleet_id' => null,
            'design_id' => (int) ($order['blueprint_id'] ?? 0),
            'design_hash' => (string) $order['design_hash'],
            'stats_snapshot_json' => $order['stats_snapshot_json'],
            'cost_json' => $order['cost_json'],
            'equipment_json' => null,
            'created_at' => $now,
        ];
        if ($kind === AssemblyCatalog::KIND_TURRET) {
            $row['turret_key'] = (string) $order['hull_key'];
            $row['hull_key'] = (string) $order['hull_key'];
        } else {
            $row['hull_key'] = (string) $order['hull_key'];
        }

        return $row;
    }

    /**
     * @return array{metal: int, crystal: int, deut: int, silica: int}
     */
    private function zeroCost(): array
    {
        return ['metal' => 0, 'crystal' => 0, 'deut' => 0, 'silica' => 0];
    }
}
