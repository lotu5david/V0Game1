<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Assembly;

use App\Game\Assembly\AssemblyUnlock;
use App\Game\Assembly\FleetSnapshotMath;
use PHPUnit\Framework\TestCase;

final class GovernmentAssemblyDoctrineTest extends TestCase
{
    public function testGovernmentResearchLevelsContributeToAssemblyUnlockContext(): void
    {
        $context = (new AssemblyUnlock())->contextFromUserPlanet(
            [
                'assembly_engineering_tech' => 1,
                'weapon_theory_tech' => 0,
                'hull_structure_tech' => 0,
                'matter_compression_tech' => 3,
            ],
            ['hangar' => 1],
            [
                'assembly_research_levels' => [
                    'matter_compression' => 4,
                    'chassis_integrity' => 1,
                    'weapon_research' => 1,
                ],
            ],
        );

        self::assertSame(7, $context['techs']['matter_compression']);
        self::assertSame(1, $context['techs']['hull_structure']);
        self::assertSame(1, $context['techs']['weapon_theory']);
        self::assertTrue((new AssemblyUnlock())->partUnlocked('light_cannon', $context)['ok']);
    }

    public function testGovernmentFleetEffectsApplySpeedCargoAndDroneExclusion(): void
    {
        $effects = [
            'ship_speed_percent' => 20,
            'transport_speed_percent' => 25,
            'ship_cargo_capacity_percent' => 30,
            'excludes_drones' => 1,
        ];
        $units = [
            ['hull_key' => 'drone', 'factory' => ['speed' => 100, 'cargo' => 10]],
            ['hull_key' => 'hauler', 'factory' => ['speed' => 100, 'cargo' => 90]],
        ];

        self::assertSame(100, FleetSnapshotMath::fleetSpeed($units, $effects));
        self::assertSame(130, FleetSnapshotMath::capacity($units, $effects));
    }
}
