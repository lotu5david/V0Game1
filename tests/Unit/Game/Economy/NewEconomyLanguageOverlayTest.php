<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Economy;

use App\Game\Economy\NewEconomyLanguageOverlay;
use PHPUnit\Framework\TestCase;

final class NewEconomyLanguageOverlayTest extends TestCase
{
    public function testGovernmentAndCommanderFeatureTitlesMatchTheirBuildingNames(): void
    {
        $language = NewEconomyLanguageOverlay::apply([
            'feature_government_title' => 'Government',
            'feature_commander_title' => 'Commander Academy',
            'feature_commander_status' => 'Academy status',
            'feature_commander_upgrade_rules' => 'Requirements for the academy.',
            'feature_commander_no_academy' => 'No academy.',
            'feature_commander_infrastructure_missing' => 'Missing building mappings.',
            'feature_commander_build_academy' => 'Build the academy.',
            'feature_commander_msg_academy_required' => 'Build an academy first.',
            'feature_commander_build_before_refresh' => 'Build an academy before refreshing.',
            'feature_commander_no_candidates' => 'No candidates until an academy exists.',
        ]);

        self::assertSame('政府中心', $language['feature_government_title']);
        self::assertSame('指挥中心', $language['feature_commander_title']);
        self::assertSame('指挥中心状态', $language['feature_commander_status']);
        self::assertSame('建造或升级指挥中心设施需满足：政府中心 3 级、指挥中心建筑 3 级和行星船坞 4 级。1 级费用为 2,500 金属、15,000 晶体和 2,000 重氢，耗时 3 小时；此后每级费用翻倍，耗时乘以 1.92。', $language['feature_commander_upgrade_rules']);
        self::assertSame('此星球尚未建造指挥中心设施。', $language['feature_commander_no_academy']);
        self::assertSame('当前建筑目录缺少政府中心、指挥中心或行星船坞映射。', $language['feature_commander_infrastructure_missing']);
        self::assertSame('在此星球建造或升级指挥中心设施', $language['feature_commander_build_academy']);
        self::assertSame('请先在本页建造指挥中心设施，再刷新候选人。', $language['feature_commander_msg_academy_required']);
        self::assertSame('请先在本页建造指挥中心设施，再刷新候选人。', $language['feature_commander_build_before_refresh']);
        self::assertSame('暂无候选人。请先在本页建造指挥中心设施，再刷新。', $language['feature_commander_no_candidates']);
    }

    public function testPlanetaryShipyardDescriptionMatchesItsImplementedRole(): void
    {
        $descriptions = NewEconomyLanguageOverlay::shortDescriptions();

        self::assertSame(
            '指挥中心设施升级的前置建筑；需达到 4 级。普通舰船建造由船坞负责。',
            $descriptions[\PLANETARY_SHIPYARD],
        );
    }
}
