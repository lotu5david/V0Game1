<?php

declare(strict_types=1);

namespace App\Game\Economy;

/**
 * Cutover-gap costs from design 3.8 / 4.6 (2026-12-07). Numbers are copied
 * verbatim; do not invent. cost(level)=floor(base*index^(level-1)); cost911=0.
 * Order: 玄铁 / 晶砂 / 氘雾 / 硅尘.
 */
final class CutoverGapCosts
{
    /** @var array<int, array{name:string, cost901:int, cost902:int, cost903:int, cost904:int, index:float, maxLevel:int}> */
    public const RESEARCH = [
        135 => ['name' => '物质分离', 'cost901' => 400, 'cost902' => 200, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 1],
        140 => ['name' => '装配工学', 'cost901' => 800, 'cost902' => 400, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 8],
        141 => ['name' => '武器理论', 'cost901' => 800, 'cost902' => 200, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 20],
        142 => ['name' => '舰体结构', 'cost901' => 600, 'cost902' => 200, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 12],
        143 => ['name' => '装甲工艺', 'cost901' => 1000, 'cost902' => 0, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 20],
        144 => ['name' => '推进工学', 'cost901' => 400, 'cost902' => 200, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 20],
        145 => ['name' => '能量屏障', 'cost901' => 200, 'cost902' => 600, 'cost903' => 0, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 20],
        146 => ['name' => '殖民扩张', 'cost901' => 2000, 'cost902' => 2000, 'cost903' => 500, 'cost904' => 0, 'index' => 2.00, 'maxLevel' => 1],
    ];

    /** @var array<int, array{name:string, cost901:int, cost902:int, cost903:int, cost904:int, index:float, maxLevel:int, energy_base?:int, energy_factor?:float}> */
    public const BUILDINGS = [
        38 => ['name' => '轨道船坞', 'cost901' => 4000, 'cost902' => 2000, 'cost903' => 500, 'cost904' => 400, 'index' => 2.00, 'maxLevel' => 8],
        39 => ['name' => '护盾发生器', 'cost901' => 2000, 'cost902' => 2000, 'cost903' => 0, 'cost904' => 0, 'index' => 1.80, 'maxLevel' => 8, 'energy_base' => 30, 'energy_factor' => 1.20],
    ];

    /**
     * @return array{cost901:int,cost902:int,cost903:int,cost904:int}
     */
    public static function costAtLevel(array $row, int $level): array
    {
        if ($level < 1) {
            return ['cost901' => 0, 'cost902' => 0, 'cost903' => 0, 'cost904' => 0];
        }
        $out = [];
        foreach (['cost901', 'cost902', 'cost903', 'cost904'] as $k) {
            $base = (int) ($row[$k] ?? 0);
            $out[$k] = (int) floor($base * ((float) $row['index']) ** ($level - 1));
        }

        return $out;
    }

    /** Research time (seconds) with lab level and research_speed_display (10 for 10×). Metal+crystal only. */
    public static function researchTimeSeconds(int $metal, int $crystal, int $labLevel, float $researchSpeedDisplay, int $minBuildTime = 1): int
    {
        $sum = $metal + $crystal;
        $denom = 1000 * (1 + max(0, $labLevel)) * max(0.0001, $researchSpeedDisplay);
        $time = (int) floor($sum * 3600 / $denom);

        return max($minBuildTime, $time);
    }

    public static function shieldEnergy(int $level): int
    {
        if ($level < 1) {
            return 0;
        }
        $row = self::BUILDINGS[39];

        return (int) floor($row['energy_base'] * ($row['energy_factor'] ** ($level - 1)));
    }
}
