<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Government;

use App\Game\Government\GovernmentCatalog;
use App\Game\Government\GovernmentService;
use PHPUnit\Framework\TestCase;

final class GovernmentCatalogTest extends TestCase
{
    public function testWikiResearchRequirementsArePreservedForAllEightTiers(): void
    {
        self::assertSame([
            1 => ['government_network' => 1],
            2 => ['photonic_computing' => 10, 'robot_engineering' => 4],
            3 => ['energy_research' => 14, 'photonic_computing' => 16, 'subspace_drives' => 4],
            4 => ['energy_research' => 20, 'photonic_computing' => 22, 'neural_networks' => 2],
            5 => ['energy_research' => 28, 'robot_engineering' => 14, 'neural_networks' => 4],
            6 => [
                'energy_research'    => 32,
                'photonic_computing' => 32,
                'robot_engineering'  => 18,
                'neural_networks'    => 8,
                'matter_compression' => 20,
            ],
            7 => [
                'energy_research'    => 40,
                'photonic_computing' => 34,
                'robot_engineering'  => 20,
                'neural_networks'    => 10,
                'matter_compression' => 22,
            ],
            8 => [
                'energy_research'    => 44,
                'photonic_computing' => 36,
                'robot_engineering'  => 22,
                'neural_networks'    => 12,
                'matter_compression' => 24,
            ],
        ], array_map(static fn(array $tier): array => $tier['requirements'], GovernmentCatalog::tiers()));
    }

    public function testRequirementGateNeedsEveryResearchThreshold(): void
    {
        $requirements = ['energy_research' => 14, 'photonic_computing' => 16];
        self::assertFalse(GovernmentService::isUnlocked($requirements, [
            'energy_research'    => 14,
            'photonic_computing' => 15,
        ]));
        self::assertTrue(GovernmentService::isUnlocked($requirements, [
            'energy_research'    => 14,
            'photonic_computing' => 16,
        ]));
    }

    public function testFirstChoiceStartsCooldownAndCannotBeClearedOrChangedDuringIt(): void
    {
        $requirements = ['government_network' => 1];
        $levels = ['government_network' => 1];
        $chosen = ['doctrine' => 'confederation', 'changed_at' => 1_000];

        self::assertSame(GovernmentService::OK, GovernmentService::selectionStatus(1, 'confederation', $levels, null, 1_000));
        self::assertSame(GovernmentService::UNCHANGED, GovernmentService::selectionStatus(1, 'confederation', $levels, $chosen, 1_001));
        self::assertSame(GovernmentService::COOLDOWN, GovernmentService::selectionStatus(1, 'oligarchy', $levels, $chosen, 1_000 + GovernmentCatalog::COOLDOWN - 1));
        self::assertSame(GovernmentService::OK, GovernmentService::selectionStatus(1, 'oligarchy', $levels, $chosen, 1_000 + GovernmentCatalog::COOLDOWN));
        self::assertSame(GovernmentService::INVALID, GovernmentService::selectionStatus(1, '', $levels, $chosen, 1_001));
        self::assertSame($requirements, GovernmentCatalog::tiers()[1]['requirements']);
    }

    public function testFourAndEightCategoryPointsApplyWikiMilestones(): void
    {
        self::assertSame([
            'civilian' => [4 => ['ship_speed_percent' => 8], 8 => [
                'ship_speed_percent' => 20,
                'excludes_drones'    => 1,
            ]],
            'economy' => [
                4 => ['resource_production_percent' => 2],
                8 => ['resource_production_percent' => 5],
            ],
            'military' => [
                4 => ['attack_percent' => 4, 'shield_percent' => 4, 'hull_percent' => 4],
                8 => ['attack_percent' => 10, 'shield_percent' => 10, 'hull_percent' => 10],
            ],
        ], GovernmentCatalog::categoryBonuses());

        $choices = [
            1 => ['doctrine' => 'confederation', 'changed_at' => 1],
            2 => ['doctrine' => 'core_terminus', 'changed_at' => 1],
            3 => ['doctrine' => 'expansionism', 'changed_at' => 1],
            4 => ['doctrine' => 'neural_nexus', 'changed_at' => 1],
            5 => ['doctrine' => 'arcanum_protocol', 'changed_at' => 1],
            6 => ['doctrine' => 'manifold', 'changed_at' => 1],
            7 => ['doctrine' => 'pathfinders', 'changed_at' => 1],
            8 => ['doctrine' => 'spacetime', 'changed_at' => 1],
        ];
        $snapshot = GovernmentService::effectSnapshot($choices);

        self::assertSame(['civilian' => 8, 'economy' => 0, 'military' => 0], $snapshot['categories']);
        self::assertSame(25, $snapshot['effects']['transport_speed_percent']);
        self::assertSame(8, $snapshot['category_bonuses']['civilian'][4]['ship_speed_percent']);
        self::assertSame(20, $snapshot['category_bonuses']['civilian'][8]['ship_speed_percent']);
        self::assertSame(1, $snapshot['category_bonuses']['civilian'][8]['excludes_drones']);
        self::assertSame(43, $snapshot['effects']['ship_speed_percent']);
    }

    public function testGovernmentResearchUsesTheMappedResearchColumns(): void
    {
        self::assertSame([
            'government_network' => 3,
            'photonic_computing' => 8,
            'robot_engineering' => 2,
            'energy_research' => 14,
            'subspace_drives' => 4,
            'neural_networks' => 5,
            'matter_compression' => 9,
        ], GovernmentService::researchLevelsFromUserRow([
            'government_network_tech' => 3,
            'computer_tech' => 8,
            'robot_engineering_tech' => 2,
            'energy_tech' => 14,
            'hyperspace_tech' => 4,
            'neural_network_tech' => 5,
            'matter_compression_tech' => 9,
        ]));
    }

    public function testEffectPercentagesScaleConsumerValuesWithoutChangingNoBonusValues(): void
    {
        self::assertSame(100.0, GovernmentService::applyPercent(100, [], 'storage_capacity_percent'));
        self::assertSame(130.0, GovernmentService::applyPercent(100, ['storage_capacity_percent' => 30], 'storage_capacity_percent'));
        self::assertSame(85.0, GovernmentService::applyPercent(100, ['fuel_consumption_percent' => -15], 'fuel_consumption_percent'));
    }
}
