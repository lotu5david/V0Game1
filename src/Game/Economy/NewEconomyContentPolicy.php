<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * New-economy path hides dark-matter / officer surfaces and skips tutorial or
 * achievement steps that still ask the player to recruit officers or spend
 * dark matter. Classic universes are left untouched.
 */
final class NewEconomyContentPolicy
{
    /**
     * @var list<string>
     */
    private const SKIP_KEY_NEEDLES = [
        'officer',
        'offizier',
        'darkmatter',
        'dark_matter',
        'dark-matter',
        '招募军官',
        '使用暗物质',
        '暗物质',
        '军官',
    ];

    public function shouldSkip(int $universe, string $keyOrText): bool
    {
        if (!UniverseRuleset::for($universe)->hasNewEconomy()) {
            return false;
        }
        $haystack = mb_strtolower($keyOrText);
        foreach (self::SKIP_KEY_NEEDLES as $needle) {
            if ($needle !== '' && mb_strpos($haystack, mb_strtolower($needle)) !== false) {
                return true;
            }
        }

        return false;
    }

    public function hideClassicStores(int $universe, int $elementId): bool
    {
        $rules = UniverseRuleset::for($universe);

        return $rules->hasNewEconomy() && in_array($elementId, $rules->hiddenBuildingIds(), true);
    }
}
