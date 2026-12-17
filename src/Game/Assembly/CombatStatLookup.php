<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * In-memory lookup of pass-through combat stats for temporary ship ids.
 * Discarded when the fight object is gone; never written to vars.
 */
final class CombatStatLookup
{
    /** @param array<int, array<string, mixed>> $table */
    public function __construct(private array $table)
    {
    }

    /**
     * @param array<int|string, mixed> $fleets BattleFleet list or toArray() fleets
     */
    public static function fromFleets(array $fleets): self
    {
        $table = [];
        foreach ($fleets as $fleet) {
            $overrides = [];
            if (is_object($fleet) && isset($fleet->statOverrides) && is_array($fleet->statOverrides)) {
                $overrides = $fleet->statOverrides;
            } elseif (is_array($fleet) && isset($fleet['statOverrides']) && is_array($fleet['statOverrides'])) {
                $overrides = $fleet['statOverrides'];
            }
            foreach ($overrides as $id => $row) {
                $table[(int) $id] = $row;
            }
        }

        return new self($table);
    }

    public function has(int $id): bool
    {
        return isset($this->table[$id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $id): ?array
    {
        return $this->table[$id] ?? null;
    }

    public function attack(int $id): float
    {
        return (float) ($this->table[$id]['attack'] ?? 0);
    }

    public function shield(int $id): float
    {
        return (float) ($this->table[$id]['shield'] ?? 0);
    }

    public function structure(int $id): float
    {
        return (float) ($this->table[$id]['structure'] ?? 0);
    }

    public function capacity(int $id): int
    {
        return (int) ($this->table[$id]['cargo'] ?? 0);
    }

    public function costMetal(int $id): int
    {
        return (int) ($this->table[$id]['cost']['metal'] ?? 0);
    }

    public function costCrystal(int $id): int
    {
        return (int) ($this->table[$id]['cost']['crystal'] ?? 0);
    }

    public function costSilica(int $id): int
    {
        return (int) ($this->table[$id]['cost']['silica'] ?? 0);
    }

    public function isShip(int $id): bool
    {
        return (($this->table[$id]['kind'] ?? '') === AssemblyCatalog::KIND_SHIP);
    }

    public function isTurret(int $id): bool
    {
        return (($this->table[$id]['kind'] ?? '') === AssemblyCatalog::KIND_TURRET);
    }

    public function name(int $id): string
    {
        return (string) ($this->table[$id]['name'] ?? '');
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        $out = [];
        foreach ($this->table as $id => $row) {
            $out[(int) $id] = (string) ($row['name'] ?? '');
        }

        return $out;
    }
}
