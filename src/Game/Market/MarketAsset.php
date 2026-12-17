<?php

declare(strict_types=1);

namespace App\Game\Market;

use App\Game\Core\UniverseRuleset;

/**
 * Tradable assets for P3 market center (design 6.2 / 9.4).
 * Energy is never tradable. DB enum uses deut; planet column stays deuterium.
 */
final class MarketAsset
{
    public const METAL = 'metal';
    public const CRYSTAL = 'crystal';
    public const DEUT = 'deut';
    public const SILICA = 'silica';
    public const SOFT = 'soft_currency';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::METAL, self::CRYSTAL, self::DEUT, self::SILICA, self::SOFT];
    }

    public static function isTradable(string $res): bool
    {
        return in_array($res, self::all(), true);
    }

    public static function isEnergy(string $res): bool
    {
        return $res === 'energy' || $res === '电能';
    }

    /** Planet / soft-currency balance key used by the array store. */
    public static function balanceKey(string $res): string
    {
        return match ($res) {
            self::DEUT => 'deuterium',
            default => $res,
        };
    }

    public static function playerName(string $res): string
    {
        return match ($res) {
            self::METAL => UniverseRuleset::PLAYER_NAME_METAL,
            self::CRYSTAL => UniverseRuleset::PLAYER_NAME_CRYSTAL,
            self::DEUT => UniverseRuleset::PLAYER_NAME_DEUT,
            self::SILICA => UniverseRuleset::PLAYER_NAME_SILICA,
            self::SOFT => UniverseRuleset::PLAYER_NAME_SOFT,
            default => '',
        };
    }
}
