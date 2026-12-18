<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Commanders;

use App\Game\Commanders\CommanderResourceMapping;
use App\Game\Commanders\DatabaseCommanderEconomyGateway;
use PHPUnit\Framework\TestCase;

final class DatabaseCommanderEconomyGatewayTest extends TestCase
{
    public function testCompatibilityMappingIsRestrictedToNewEconomyUniverses(): void
    {
        $mapping = CommanderResourceMapping::forUniverse(1);

        self::assertNotNull($mapping);
        self::assertSame('metal', $mapping->aslit);
        self::assertSame('crystal', $mapping->crlit);
        self::assertSame('silica', $mapping->iopla);
        self::assertSame('deuterium', $mapping->sem);
        self::assertSame('soft_currency', $mapping->geld);
        self::assertNull(CommanderResourceMapping::forUniverse(2));
    }

    public function testAcademyDebitLocksAndValidatesTheOwnedPlanet(): void
    {
        $db = new FakeCommanderEconomyDatabase();
        $gateway = new DatabaseCommanderEconomyGateway($db);

        self::assertTrue($gateway->debitAcademyUpgrade(17, 91, 2500, 15000, 2000));
        self::assertCount(1, $db->updates);
        self::assertStringContainsString('`metal` = `metal` - :aslit', $db->updates[0]['query']);
        self::assertStringContainsString('`crystal` = `crystal` - :crlit', $db->updates[0]['query']);
        self::assertStringContainsString('`deuterium` = `deuterium` - :sem', $db->updates[0]['query']);
        self::assertStringContainsString('id_owner = :user AND universe = :universe', $db->updates[0]['query']);
        self::assertSame(17, $db->updates[0]['params'][':user']);

        $db->planetExists = false;
        self::assertFalse($gateway->debitAcademyUpgrade(17, 999, 2500, 15000, 2000));
        self::assertCount(1, $db->updates);
    }

    public function testClassicUniverseAndMissingSoftCurrencyMigrationCannotDebit(): void
    {
        $db = new FakeCommanderEconomyDatabase();
        $db->universe = 2;
        $gateway = new DatabaseCommanderEconomyGateway($db);

        self::assertFalse($gateway->debitAcademyUpgrade(17, 91, 2500, 15000, 2000));
        self::assertFalse($gateway->supportsGeld(17));
        self::assertSame([], $db->updates);

        $db->universe = 1;
        $db->hasSoftCurrencyColumn = false;
        self::assertFalse($gateway->supportsGeld(17));
        self::assertFalse($gateway->debitGeld(17, 1000));
        self::assertSame([], $db->updates);
        self::assertFalse($db->selectedSoftCurrency);
    }

    public function testGeldDebitUsesTheLockedUsersSoftCurrencyBalance(): void
    {
        $db = new FakeCommanderEconomyDatabase();
        $gateway = new DatabaseCommanderEconomyGateway($db);

        self::assertTrue($gateway->supportsGeld(17));
        self::assertTrue($gateway->debitGeld(17, 1500));
        self::assertCount(1, $db->updates);
        self::assertStringContainsString('soft_currency = soft_currency - :amount', $db->updates[0]['query']);
        self::assertSame(17, $db->updates[0]['params'][':user']);

        $db->softCurrencyBalance = 1499;
        self::assertFalse($gateway->debitGeld(17, 1500));
        self::assertCount(1, $db->updates);
    }

    public function testDebitsRequireAnOpenTransaction(): void
    {
        $db = new FakeCommanderEconomyDatabase();
        $db->transaction = false;
        $gateway = new DatabaseCommanderEconomyGateway($db);

        self::assertFalse($gateway->debitAcademyUpgrade(17, 91, 1, 1, 1));
        self::assertFalse($gateway->debitGeld(17, 1));
        self::assertSame([], $db->updates);
    }

    public function testSchemaProbeFailureFailsClosed(): void
    {
        $db = new FakeCommanderEconomyDatabase();
        $db->schemaLookupFails = true;
        $gateway = new DatabaseCommanderEconomyGateway($db);

        self::assertFalse($gateway->supportsGeld(17));
        self::assertFalse($gateway->debitGeld(17, 1000));
        self::assertFalse($db->selectedSoftCurrency);
        self::assertSame([], $db->updates);
    }
}

final class FakeCommanderEconomyDatabase
{
    public int $universe = 1;
    public bool $transaction = true;
    public bool $hasSoftCurrencyColumn = true;
    public bool $schemaLookupFails = false;
    public float $aslitBalance = 10000;
    public float $crlitBalance = 30000;
    public float $semBalance = 5000;
    public int $softCurrencyBalance = 5000;
    public bool $selectedSoftCurrency = false;
    public bool $planetExists = true;
    /** @var array{aslit: float, crlit: float, sem: float}|null */
    public ?array $planet = null;
    /** @var list<array{query: string, params: array<string, mixed>}> */
    public array $updates = [];

    public function getTablePrefix(): string
    {
        return 'uni1_';
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    /** @param array<string, int|string> $params */
    public function selectSingle(string $query, array $params = []): mixed
    {
        if (str_contains($query, 'information_schema.COLUMNS')) {
            if ($this->schemaLookupFails) {
                throw new \RuntimeException('schema metadata unavailable');
            }
            return ['column_count' => $this->hasSoftCurrencyColumn ? 1 : 0];
        }
        if (str_contains($query, 'SELECT universe FROM %%USERS%%')) {
            return ['universe' => $this->universe];
        }
        if (str_contains($query, 'AS aslit')) {
            if (!$this->planetExists) {
                return false;
            }

            return $this->planet ?? [
                'aslit' => $this->aslitBalance,
                'crlit' => $this->crlitBalance,
                'sem' => $this->semBalance,
            ];
        }
        if (str_contains($query, 'SELECT soft_currency FROM %%USERS%%')) {
            $this->selectedSoftCurrency = true;

            return ['soft_currency' => $this->softCurrencyBalance];
        }

        return false;
    }

    /** @param array<string, int|string> $params */
    public function update(string $query, array $params = []): bool
    {
        $this->updates[] = ['query' => $query, 'params' => $params];

        return true;
    }
}
