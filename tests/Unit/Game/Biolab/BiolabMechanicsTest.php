<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Biolab;

use App\Game\Biolab\BiolabCatalog;
use App\Game\Biolab\BiolabMechanics;
use App\Game\Biolab\BiolabService;
use App\Game\Core\Database;
use PHPUnit\Framework\TestCase;

final class BiolabMechanicsTest extends TestCase
{
    public function testScienceNetworkAndDurationFollowWikiFactors(): void
    {
        self::assertSame(1.0, BiolabMechanics::scienceNetworkFactor(0));
        self::assertEqualsWithDelta(0.95 ** 3, BiolabMechanics::scienceNetworkFactor(3), 0.000001);
        self::assertSame(150, BiolabMechanics::duration(100, 2, 0));
        self::assertSame(143, BiolabMechanics::duration(100, 2, 1));
    }

    public function testCostGrowthIsBoundedToPublishedRange(): void
    {
        self::assertSame(100, BiolabMechanics::nextLevelCost(100, 1, 1.75));
        self::assertSame(175, BiolabMechanics::nextLevelCost(100, 2, 1.75));
        $this->expectException(\InvalidArgumentException::class);
        BiolabMechanics::nextLevelCost(100, 1, 1.7);
    }

    public function testRefundsAndBonusCaps(): void
    {
        self::assertSame(
            ['vxp' => 75, 'xenogen' => 75, 'artifacts' => 75],
            BiolabMechanics::refund(['vxp' => 100, 'xenogen' => 101, 'artifacts' => 100], true),
        );
        $neuralUplink = BiolabCatalog::find('neural_uplink');
        $matterAmplifier = BiolabCatalog::find('matter_amplifier');
        self::assertNotNull($neuralUplink);
        self::assertNotNull($matterAmplifier);
        self::assertSame(25.0, BiolabMechanics::bonus($neuralUplink, 30));
        self::assertSame(30.0, BiolabMechanics::bonus($matterAmplifier, 240));
    }

    public function testCatalogHasPlayableProgressionParametersForEveryResearch(): void
    {
        foreach (BiolabCatalog::researches() as $research) {
            self::assertNotNull($research['base_cost'], $research['code']);
            self::assertGreaterThan(0, array_sum($research['base_cost']), $research['code']);
            self::assertGreaterThanOrEqual(BiolabMechanics::MIN_COST_GROWTH, $research['cost_growth'], $research['code']);
            self::assertLessThanOrEqual(BiolabMechanics::MAX_COST_GROWTH, $research['cost_growth'], $research['code']);
            self::assertGreaterThan(0, $research['base_seconds'], $research['code']);
        }
    }

    public function testExcursionRewardsRequireSurvivalAndAnActualFind(): void
    {
        self::assertSame(
            ['vxp' => 100, 'xenogen' => 10, 'artifacts' => 0],
            BiolabMechanics::excursionRewards('Res', 'Medium', true, '{"metal":2400}'),
        );
        self::assertSame(
            ['vxp' => 200, 'xenogen' => 0, 'artifacts' => 4],
            BiolabMechanics::excursionRewards('Ships', 'Large', true, '{"204":2}'),
        );
        self::assertSame(
            ['vxp' => 0, 'xenogen' => 0, 'artifacts' => 0],
            BiolabMechanics::excursionRewards('Res', 'Large', false, '{"metal":2400}'),
        );
        self::assertSame(
            ['vxp' => 50, 'xenogen' => 0, 'artifacts' => 0],
            BiolabMechanics::excursionRewards('Res', 'Small', true, '{}'),
        );
    }

    public function testConfiguredResearchCanBeQueued(): void
    {
        $database = $this->createStub(Database::class);
        $database->method('getTablePrefix')->willReturn('');
        $database->method('insert')->willReturn(true);
        $database->method('select')->willReturn([]);
        $database->method('selectSingle')->willReturn(['vxp' => 10000, 'xenogen' => 10000, 'artifacts' => 10000]);
        $database->method('update')->willReturn(true);
        $database->method('transactional')->willReturnCallback(static fn(callable $callback): mixed => $callback());

        $research = BiolabCatalog::find('archeotech');
        self::assertNotNull($research);

        self::assertSame(
            'ok',
            (new BiolabService($database))->enqueue(
                7,
                $research['code'],
                $research['base_cost'],
                $research['cost_growth'],
                $research['base_seconds'],
                0,
                1,
                123,
            ),
        );
    }
}
