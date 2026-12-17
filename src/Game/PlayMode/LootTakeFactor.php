<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

use App\Game\Core\UniverseRuleset;

/**
 * Design 7.1 loot share of stock outside the bunker.
 * Normal 50%; miner defender 20%. Soft currency / energy never looted.
 */
final class LootTakeFactor
{
    public static function forDefender(bool $defenderIsMiner): float
    {
        return $defenderIsMiner
            ? UniverseRuleset::LOOT_TAKE_MINER
            : UniverseRuleset::LOOT_TAKE_NORMAL;
    }
}
