<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * New-account homeworld opening stocks and the per-mineral planet_bonus roll
 * (0.90–1.15, then frozen). Colonies do not receive the homeworld opening
 * gift; they still roll planet_bonus independently.
 */
final class NewEconomyOpening
{
    /**
     * Inclusive 0.01 steps on the factor, stored as percent for the existing
     * `*_bonus_percent` columns: -10.00 … +15.00.
     */
    public static function rollBonusPercent(?callable $random01 = null): float
    {
        $min = (int) round(UniverseRuleset::PLANET_BONUS_MIN * 100); // 90
        $max = (int) round(UniverseRuleset::PLANET_BONUS_MAX * 100); // 115
        if ($random01 === null) {
            $hundredths = random_int($min, $max);
        } else {
            $hundredths = $min + (int) floor((float) $random01() * ($max - $min + 1));
            $hundredths = max($min, min($max, $hundredths));
        }

        return $hundredths - 100; // -10 … +15
    }

    /**
     * @return array{metal: int, crystal: int, deut: int, silica: int, soft_currency: int}
     */
    public static function homeStock(): array
    {
        return [
            'metal' => UniverseRuleset::OPENING_METAL,
            'crystal' => UniverseRuleset::OPENING_CRYSTAL,
            'deut' => UniverseRuleset::OPENING_DEUT,
            'silica' => UniverseRuleset::OPENING_SILICA,
            'soft_currency' => UniverseRuleset::OPENING_SOFT_CURRENCY,
        ];
    }

    /**
     * Overlay opening stocks and bonus percents onto PlanetManager insert params.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function applyToInsertParams(array $params, bool $isHome, ?callable $random01 = null): array
    {
        if ($isHome) {
            $stock = self::homeStock();
            $params[':metal_start'] = $stock['metal'];
            $params[':crystal_start'] = $stock['crystal'];
            $params[':deuterium_start'] = $stock['deut'];
            $params[':silica_start'] = $stock['silica'];
        } else {
            $params[':metal_start'] = 0;
            $params[':crystal_start'] = 0;
            $params[':deuterium_start'] = 0;
            $params[':silica_start'] = 0;
        }
        $params[':metalBonusPercent'] = self::rollBonusPercent($random01);
        $params[':crystalBonusPercent'] = self::rollBonusPercent($random01);
        $params[':deuteriumBonusPercent'] = self::rollBonusPercent($random01);
        $params[':silicaBonusPercent'] = self::rollBonusPercent($random01);
        $params[':storeShareMetal'] = UniverseRuleset::STORE_SHARE_DEFAULT[RESOURCE_METAL];
        $params[':storeShareCrystal'] = UniverseRuleset::STORE_SHARE_DEFAULT[RESOURCE_CRYSTAL];
        $params[':storeShareDeuterium'] = UniverseRuleset::STORE_SHARE_DEFAULT[RESOURCE_DEUT];
        $params[':storeShareSilica'] = UniverseRuleset::STORE_SHARE_DEFAULT[RESOURCE_SILICA];

        return $params;
    }
}
