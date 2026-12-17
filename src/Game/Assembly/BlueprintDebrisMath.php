<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Battlefield debris for blueprint units: same universe percentages as the classic engine,
 * but the cost input is the destroyed unit's factory cost_json (出厂造价), not the classic ship table.
 *
 * Source of the percentages (do not invent new battlefield rates):
 * - ships: config `fleet_debris_percentage` (universe attacks schema default 30)
 * - defenses/turrets (destroyed remainder after rebuild): config `def_debris_percentage` (default 0)
 *
 * Explicitly NOT the cutover 70% (cancelled) and NOT the player dismantle 60%.
 * 星徽 never enters debris. 重氢 never enters debris.
 * Silica from destroyed blueprint ships is written to planets.der_silica (design 4.7).
 * Per-resource rounding: floor(出厂造价 * 比例) then × amount (design 4.7).
 */
final class BlueprintDebrisMath
{
    /**
     * @param array<string, mixed> $cost factory cost_json keys metal/crystal/deut/silica
     * @return array{metal: float, crystal: float, silica: float}
     */
    public static function shipDebris(array $cost, int|float $amount, int|float $fleetDebrisPercentage): array
    {
        return self::apply($cost, $amount, $fleetDebrisPercentage, true);
    }

    /**
     * Destroyed turret remainder (no classic rebuild for blueprint turrets: giveback = 0).
     * With def_debris_percentage=0 (schema default), all resources stay 0 (design 4.7: 炮台不掉残骸).
     *
     * @param array<string, mixed> $cost
     * @return array{metal: float, crystal: float, silica: float}
     */
    public static function turretDebris(array $cost, int|float $amountDestroyed, int|float $defDebrisPercentage): array
    {
        return self::apply($cost, $amountDestroyed, $defDebrisPercentage, true);
    }

    /**
     * @param array<string, mixed> $cost
     * @return array{metal: float, crystal: float, silica: float}
     */
    private static function apply(array $cost, int|float $amount, int|float $percentage, bool $includeSilica): array
    {
        $amount = max(0, (float) $amount);
        $factor = max(0, (float) $percentage) / 100.0;
        $metal = (float) ((int) ($cost['metal'] ?? 0));
        $crystal = (float) ((int) ($cost['crystal'] ?? 0));
        $silica = $includeSilica ? (float) ((int) ($cost['silica'] ?? 0)) : 0.0;
        // deut / soft_currency intentionally unused here

        return [
            'metal' => (float) (floor($metal * $factor) * $amount),
            'crystal' => (float) (floor($crystal * $factor) * $amount),
            'silica' => (float) (floor($silica * $factor) * $amount),
        ];
    }

    /**
     * Sum ship + turret debris into BattleDebris totals shape (901/902/904).
     *
     * @param list<array{cost: array<string, mixed>, amount: int|float, kind: string}> $losses
     * @return array{901: float, 902: float, 904: float}
     */
    public static function totalsFromLosses(array $losses, int|float $fleetDebrisPercentage, int|float $defDebrisPercentage): array
    {
        $metal = 0.0;
        $crystal = 0.0;
        $silica = 0.0;
        foreach ($losses as $row) {
            $kind = (string) ($row['kind'] ?? AssemblyCatalog::KIND_SHIP);
            $piece = $kind === AssemblyCatalog::KIND_TURRET
                ? self::turretDebris($row['cost'] ?? [], $row['amount'] ?? 0, $defDebrisPercentage)
                : self::shipDebris($row['cost'] ?? [], $row['amount'] ?? 0, $fleetDebrisPercentage);
            $metal += $piece['metal'];
            $crystal += $piece['crystal'];
            $silica += $piece['silica'];
        }

        return [
            RESOURCE_METAL => $metal,
            RESOURCE_CRYSTAL => $crystal,
            RESOURCE_SILICA => $silica,
        ];
    }
}
