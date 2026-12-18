<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Commanders;

use App\Game\Commanders\DatabaseCommanderInfrastructureGateway;
use PHPUnit\Framework\TestCase;

final class DatabaseCommanderInfrastructureGatewayTest extends TestCase
{
    public function testMissingCatalogBuildingsKeepAcademyUnavailable(): void
    {
        $db = new FakeCommanderInfrastructureDatabase(
            [['universe' => 0, 'name' => 'planetary_shipyard']],
            ['government_center' => 3, 'command_center' => 3, 'planetary_shipyard' => 4],
        );

        self::assertNull((new DatabaseCommanderInfrastructureGateway($db))->prerequisiteLevels(7, 11));
        self::assertSame(0, $db->planetLookups);
    }

    public function testReadsLivePrerequisitesOnlyFromTheOwnedPlanet(): void
    {
        $db = new FakeCommanderInfrastructureDatabase(
            [
                ['universe' => 0, 'name' => 'government_center'],
                ['universe' => 0, 'name' => 'command_center'],
                ['universe' => 0, 'name' => 'planetary_shipyard'],
            ],
            ['government_center' => 3, 'command_center' => 2, 'planetary_shipyard' => 4],
        );

        self::assertSame(
            ['government_center' => 3, 'command_center' => 2, 'planetary_shipyard' => 4],
            (new DatabaseCommanderInfrastructureGateway($db))->prerequisiteLevels(7, 11),
        );
        self::assertSame([':planet' => 11, ':user' => 7, ':universe' => 1], $db->planetParameters);
        self::assertStringContainsString('`id_owner` = :user', $db->planetQuery);
    }
}

final class FakeCommanderInfrastructureDatabase
{
    public int $planetLookups = 0;
    /** @var array<string, int|string> */
    public array $planetParameters = [];
    public string $planetQuery = '';

    /**
     * @param list<array{universe: int, name: string}> $catalogRows
     * @param array{government_center: int, command_center: int, planetary_shipyard: int} $planet
     */
    public function __construct(private array $catalogRows, private array $planet) {}

    public function getTablePrefix(): string
    {
        return 'game_';
    }

    public function inTransaction(): bool
    {
        return false;
    }

    /** @param array<string, int|string> $parameters */
    /**
     * @param array<string, int|string> $parameters
     * @return array<string, int>
     */
    public function selectSingle(string $query, array $parameters = []): array
    {
        if (str_contains($query, 'FROM %%USERS%%')) {
            return ['universe' => 1];
        }
        if (str_contains($query, 'information_schema.COLUMNS')) {
            return ['column_count' => 1];
        }
        if (str_contains($query, 'FROM %%PLANETS%%')) {
            $this->planetLookups++;
            $this->planetQuery = $query;
            $this->planetParameters = $parameters;

            return $this->planet;
        }

        return [];
    }

    /** @param array<string, int|string> $parameters
     * @return list<array{universe: int, name: string}>
     */
    public function select(string $query, array $parameters = []): array
    {
        return $this->catalogRows;
    }
}
