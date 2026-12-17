<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * View-model for the new-economy shipyard and defense pages.
 */
final class HangarPage
{
    public function __construct(
        private BlueprintService $blueprints,
        private BuildQueueStore $queue,
        private UnitInventory $units,
        private AssemblyUnlock $unlock = new AssemblyUnlock(),
    ) {
    }

    /**
     * @param array<string, mixed> $planet
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     * @return array<string, mixed>
     */
    public function view(int $universe, int $userId, array $planet, array $context, string $kind): array
    {
        $canOpen = $kind === AssemblyCatalog::KIND_TURRET
            ? $this->unlock->canOpenDefensePage($context)
            : $this->unlock->canOpenShipHulls($context);
        $active = $canOpen ? $this->blueprints->listForUser($universe, $userId, $kind, true) : [];
        $queue = [];
        $accrued = max(0, (int) ($planet['blueprint_hangar'] ?? 0));
        foreach ($this->queue->listForPlanet((int) $planet['id']) as $row) {
            if (($row['kind'] ?? '') === $kind) {
                $per = max(1, (int) ($row['time_actual'] ?? 0));
                $quantity = max(1, (int) ($row['quantity'] ?? 1));
                $remaining = max(0, $per - $accrued) + ($per * ($quantity - 1));
                $row['remaining_seconds'] = $remaining;
                $queue[] = $row;
                $accrued = 0;
            }
        }
        $units = $kind === AssemblyCatalog::KIND_SHIP
            ? $this->units->listParkedOnPlanet((int) $planet['id'])
            : $this->units->listOnPlanet((int) $planet['id'], $kind);
        $ownedByHull = [];
        foreach ($units as $unit) {
            $hull = (string) ($unit['hull_key'] ?? '');
            if ($hull !== '') {
                $ownedByHull[$hull] = (int) ($ownedByHull[$hull] ?? 0) + 1;
            }
        }
        foreach ($active as &$blueprint) {
            $hull = (string) ($blueprint['hull_key'] ?? '');
            $blueprint['owned'] = (int) ($ownedByHull[$hull] ?? 0);
        }
        unset($blueprint);
        $empty = $active === [];
        $message = '';
        if (!$canOpen) {
            $message = '需要船坞 1 级。';
        } elseif ($empty) {
            $message = AssemblyCatalog::EMPTY_YARD_MESSAGE;
        }

        return [
            'kind' => $kind,
            'can_open' => $canOpen,
            'empty' => $empty,
            'message' => $message,
            'blueprints' => $active,
            'queue' => $queue,
            'units' => $units,
            'field_current' => (int) ($planet['field_current'] ?? 0),
            'field_max' => (int) ($planet['field_max'] ?? 0),
        ];
    }
}
