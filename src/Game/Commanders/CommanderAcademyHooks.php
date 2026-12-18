<?php

declare(strict_types=1);

namespace App\Game\Commanders;

use App\Game\Core\UniverseRuleset;

final class CommanderAcademyHooks
{
    public static function service(object $db): CommanderAcademyService
    {
        return new CommanderAcademyService(new DatabaseCommanderStore($db));
    }

    public static function economyGateway(object $db, int $universeId): ?CommanderEconomyGateway
    {
        if (!UniverseRuleset::for($universeId)->hasNewEconomy()) {
            return null;
        }

        return new DatabaseCommanderEconomyGateway($db);
    }

    public static function infrastructureGateway(object $db): CommanderInfrastructureGateway
    {
        return new DatabaseCommanderInfrastructureGateway($db);
    }

    public static function withUserLock(object $db, int $userId, callable $operation): mixed
    {
        $db->startTransaction();
        try {
            $db->selectSingle('SELECT id FROM %%USERS%% WHERE id = :id FOR UPDATE;', [':id' => $userId]);
            $result = $operation();
            $db->commit();

            return $result;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            throw $error;
        }
    }
}
