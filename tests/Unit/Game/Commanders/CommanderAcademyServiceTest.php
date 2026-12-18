<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game\Commanders;

use App\Game\Commanders\ArrayCommanderStore;
use App\Game\Commanders\CommanderAcademyRules;
use App\Game\Commanders\CommanderAcademyService;
use App\Game\Commanders\CommanderEconomyGateway;
use PHPUnit\Framework\TestCase;

final class CommanderAcademyServiceTest extends TestCase
{
    public function testAcademyRequirementsCostsAndRating(): void
    {
        self::assertSame(['aslit' => 2500, 'crlit' => 15000, 'sem' => 2000], CommanderAcademyRules::upgradeCost(0));
        self::assertSame(['aslit' => 5000, 'crlit' => 30000, 'sem' => 4000], CommanderAcademyRules::upgradeCost(1));
        self::assertSame(10800, CommanderAcademyRules::upgradeDuration(0));

        $store = new ArrayCommanderStore();
        $service = new CommanderAcademyService($store);
        $wallet = new TestCommanderEconomy();
        $blocked = $service->upgradeAcademy(1, 2, 3, [
            'government_center' => 2,
            'command_center' => 3,
            'planetary_shipyard' => 4,
        ], $wallet, 1000);
        self::assertSame('prerequisites', $blocked['reason']);
        self::assertSame(0.0, CommanderAcademyRules::academyRating([]));

        $created = $service->upgradeAcademy(1, 2, 3, [
            'government_center' => 3,
            'command_center' => 3,
            'planetary_shipyard' => 4,
        ], $wallet, 1000);
        self::assertTrue($created['ok']);
        self::assertSame(1, $created['level']);
        self::assertSame(0.0, $service->snapshot(1, 2, 1000)['academy_rating']);
        self::assertGreaterThan(0.0, $service->snapshot(1, 2, 1000 + $created['duration'])['academy_rating']);
    }

    public function testRefreshCooldownRecruitmentLimitAndMissionTiming(): void
    {
        $store = new ArrayCommanderStore();
        $service = new CommanderAcademyService($store);
        $profile = [
            'academies' => [['planet_id' => 10, 'level' => 1]],
            'candidates' => [],
            'commanders' => [],
            'last_refresh_at' => 0,
        ];
        $store->save(8, 1, $profile);

        $refreshed = $service->refreshCandidates(8, 1, 1000);
        self::assertTrue($refreshed['ok']);
        self::assertCount(3, $refreshed['candidates']);
        self::assertSame('refresh_cooldown', $service->refreshCandidates(8, 1, 1001)['reason']);
        self::assertSame('geld_integration_required', $service->recruit(8, 1, $refreshed['candidates'][0]['id'], null)['reason']);

        $wallet = new TestCommanderEconomy();
        $ids = array_column($refreshed['candidates'], 'id');
        foreach (array_slice($ids, 0, 3) as $candidateId) {
            $recruited = $service->recruit(8, 1, $candidateId, $wallet);
            self::assertTrue($recruited['ok']);
        }
        self::assertSame('roster_full', $service->recruit(8, 1, $ids[0], $wallet)['reason']);

        $commander = $service->snapshot(8, 1, 1000)['commanders'][0];
        self::assertTrue($service->bookForMission(8, 1, $commander['id'], 2000));
        self::assertSame('commander_on_mission', $service->dismiss(8, 1, $commander['id'])['reason']);
        self::assertTrue($service->finishMission(8, 1, $commander['id'], 3000, false, true, 0, 100)['ok']);
        $updated = $service->snapshot(8, 1, 3001)['commanders'][0];
        self::assertFalse($updated['available']);
        self::assertSame(2, $updated['level']);
        self::assertSame(6 * 3600 + 3000, $updated['rest_until']);
    }

    public function testExperienceAndRecruitmentCostFormulas(): void
    {
        self::assertSame(100, CommanderAcademyRules::experienceForNextLevel(1));
        self::assertSame(1060, CommanderAcademyRules::experienceForNextLevel(49));
        self::assertSame(0, CommanderAcademyRules::experienceForNextLevel(50));
        self::assertSame(345, (int) (CommanderAcademyRules::levelMultiplier(50) * 100));
        self::assertSame(5, CommanderAcademyRules::highestDocumentedSkeletonTier(15.5));
        self::assertSame(6, CommanderAcademyRules::highestDocumentedSkeletonTier(18, [5, 8, 11, 13.5, 15.5, 18]));
        self::assertSame(1313, CommanderAcademyRules::recruitCost([
            'p_dmg' => 0.25,
            'e_dmg' => 0.25,
            'hull' => 0.25,
            'shield' => 0.25,
        ]));
        self::assertSame(1050, CommanderAcademyRules::recruitCost([], 1));
        self::assertSame(1375, CommanderAcademyRules::recruitCost([
            'p_dmg' => 0.25,
            'e_dmg' => 0.25,
            'hull' => 0.25,
            'shield' => 0.25,
        ], 2));
        self::assertSame(10, (new CommanderAcademyService(new ArrayCommanderStore()))->awardBossDamageExperience(100, 10000));
        self::assertSame(1000, (new CommanderAcademyService(new ArrayCommanderStore()))->awardBossDamageExperience(10000, 10000));
        self::assertSame(50, (new CommanderAcademyService(new ArrayCommanderStore()))->awardExcursionExperience(1, true, true));
        self::assertSame(16, (new CommanderAcademyService(new ArrayCommanderStore()))->awardExcursionExperience(3, false, false));
    }
}

final class TestCommanderEconomy implements CommanderEconomyGateway
{
    public function supportsGeld(int $userId): bool
    {
        return true;
    }

    public function debitAcademyUpgrade(int $userId, int $planetId, int $aslit, int $crlit, int $sem): bool
    {
        return true;
    }

    public function debitGeld(int $userId, int $amount): bool
    {
        return true;
    }
}
