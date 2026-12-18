<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Government;

use App\Game\Core\UniverseRuleset;
use App\Game\Economy\NewEconomyProduction;
use App\Game\Government\GovernmentIncome;
use PHPUnit\Framework\TestCase;

final class GovernmentIncomeTest extends TestCase
{
    public function testGovernmentCenterOutputMatchesPublishedBenchmarks(): void
    {
        foreach ([1 => 12, 5 => 60, 10 => 187, 15 => 485, 20 => 1174] as $level => $output) {
            self::assertSame((float) $output, GovernmentIncome::baseProductionPerHour($level));
        }
    }

    public function testGovernmentCenterEnergyUseMatchesPublishedBenchmarks(): void
    {
        foreach ([1 => 246, 5 => 979, 10 => 2106, 15 => 3542, 20 => 5390] as $level => $energy) {
            self::assertSame($energy, GovernmentIncome::energyUse($level));
        }
    }

    public function testIncomeUsesAvailableEnergyAndOligarchyAndKeepsFractionsAcrossTicks(): void
    {
        $first = GovernmentIncome::accrue(80, 0, 1, 0.5, ['geld_production_percent' => 12], 1800);
        $second = GovernmentIncome::accrue(
            $first['balance'],
            $first['fraction'],
            1,
            0.5,
            ['geld_production_percent' => 12],
            1800,
        );

        self::assertSame(83, $first['balance']);
        self::assertSame(3, $first['earned']);
        self::assertEqualsWithDelta(0.36, $first['fraction'], 1e-9);
        self::assertSame(86, $second['balance']);
        self::assertSame(3, $second['earned']);
        self::assertEqualsWithDelta(0.72, $second['fraction'], 1e-9);
    }

    public function testNewEconomyCountsGovernmentCenterPowerAndStorageEffects(): void
    {
        $input = $this->newEconomyInput();
        $calculator = new NewEconomyProduction(UniverseRuleset::for(1));
        $base = $calculator->rebuild($input);

        $input['government_center_level'] = 1;
        $input['government_effects'] = ['storage_capacity_percent' => 30];
        $withGovernment = $calculator->rebuild($input);

        self::assertSame($base['energy_used'] + 246, $withGovernment['energy_used']);
        self::assertSame((int) floor($base['total_capacity'] * 1.3), $withGovernment['total_capacity']);
    }

    /** @return array<string, mixed> */
    private function newEconomyInput(): array
    {
        $resources = [RESOURCE_METAL, RESOURCE_CRYSTAL, RESOURCE_DEUT, RESOURCE_SILICA];

        return [
            'production_speed' => 1.0,
            'energy_multiplier' => 1.0,
            'storage_multiplier' => 1.0,
            'vacation' => false,
            'miner' => false,
            'now' => 1_800_000_000,
            'open_day_start' => null,
            'cutover_day_start' => null,
            'share_metal' => 25,
            'share_crystal' => 25,
            'share_deut' => 25,
            'share_silica' => 25,
            'warehouse_level' => 0,
            'rate' => [1 => 10, 2 => 10, 3 => 10, 4 => 10, 5 => 10, 12 => 0],
            'solar_level' => 0,
            'fusion_level' => 0,
            'bunker_level' => 0,
            'government_center_level' => 0,
            'lab_level' => 0,
            'matter_separation' => 0,
            'government_effects' => [],
            'stock' => array_fill_keys($resources, 0),
            'frac' => array_fill_keys($resources, 0.0),
            'mine_level' => array_fill_keys($resources, 0),
            'bonus_percent' => array_fill_keys($resources, 0),
        ];
    }
}
