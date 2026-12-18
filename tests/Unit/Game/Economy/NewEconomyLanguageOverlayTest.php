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
            'feature_commander_build_before_refresh' => 'Build an academy before refreshing.',
            'feature_commander_no_candidates' => 'No candidates until an academy exists.',
        ]);

        self::assertSame('政府中心', $language['feature_government_title']);
        self::assertSame('指挥中心', $language['feature_commander_title']);
        self::assertSame('指挥中心状态', $language['feature_commander_status']);
        self::assertSame('请先通过游戏设施系统建造指挥中心，再刷新候选人。', $language['feature_commander_build_before_refresh']);
        self::assertSame('暂无候选人。建造指挥中心后即可刷新。', $language['feature_commander_no_candidates']);
    }
}
