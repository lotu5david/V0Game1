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
        ]);

        self::assertSame('政府中心', $language['feature_government_title']);
        self::assertSame('指挥中心', $language['feature_commander_title']);
        self::assertSame('指挥中心状态', $language['feature_commander_status']);
    }
}
