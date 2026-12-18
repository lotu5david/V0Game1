<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller\Game;

use App\Controller\Game\BuildingsController;
use App\Game\Core\Singleton;
use App\Game\Model\ElementCatalog;
use App\Runtime\RuntimeContext;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

final class BuildingsControllerTest extends TestCase
{
    public function testBuildingWithoutEnergyFormulaOmitsEnergyChange(): void
    {
        $state = new Singleton(new RuntimeContext(sys_get_temp_dir()));
        $state->elementCatalog = ElementCatalog::fromArrays(
            [1200 => 'silica_extractor'],
            ['prod' => [1200]],
            [],
            [],
            [1200 => ['production' => [904 => '10 * $BuildLevel']]],
            [],
        );

        $controller = new BuildingsController();
        (new ReflectionProperty(BuildingsController::class, 'state'))->setValue($controller, $state);
        $energyChange = new ReflectionMethod(BuildingsController::class, 'energyChange');

        self::assertNull($energyChange->invoke($controller, 1200, 1, (object) ['energy_multiplier' => 1]));
    }
}
