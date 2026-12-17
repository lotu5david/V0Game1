<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

/**
 * Ranking / galaxy / profile markers (design 7.1 / 7.2). Player-facing Chinese only.
 */
final class PlayModeMarkers
{
    public const LABEL_MINER = '矿工';
    public const LABEL_VACATION = '休假';

    /**
     * @return list<string>
     */
    public function labels(AccountPlayMode $mode): array
    {
        $out = [];
        if ($mode->vacationEnabled) {
            $out[] = self::LABEL_VACATION;
        }
        if ($mode->minerEnabled && !$mode->vacationEnabled) {
            $out[] = self::LABEL_MINER;
        }

        return $out;
    }

    public function matchesFilter(AccountPlayMode $mode, string $filter): bool
    {
        return match ($filter) {
            'miner' => $mode->minerEnabled && !$mode->vacationEnabled,
            'vacation' => $mode->vacationEnabled,
            'any' => true,
            default => true,
        };
    }
}
