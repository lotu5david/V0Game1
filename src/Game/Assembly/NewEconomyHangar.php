<?php

declare(strict_types=1);

namespace App\Game\Assembly;

use App\Game\Core\UniverseRuleset;
use App\Game\Economy\CommandGoalHooks;
use App\Game\Economy\CommandGoalService;
use App\Game\Economy\DatabaseCommandGoalStore;
use App\Game\Economy\SoftCurrencyAccount;

/**
 * Factory for the new-economy hangar and assembly path. Not used when
 * hasNewEconomy() is false.
 */
final class NewEconomyHangar
{
    public static function assembly(?object $db, int $universe): ?BlueprintService
    {
        if ($db === null || !UniverseRuleset::for($universe)->hasNewEconomy()) {
            return null;
        }

        return new BlueprintService(new DatabaseBlueprintStore($db));
    }

    public static function orders(?object $db, int $universe): ?ShipyardOrderService
    {
        if ($db === null || !UniverseRuleset::for($universe)->hasNewEconomy()) {
            return null;
        }

        return new ShipyardOrderService(
            new DatabaseBlueprintStore($db),
            new DatabaseBuildQueueStore($db),
            new DatabaseUnitInventory($db),
            db: $db,
        );
    }

    public static function hangarProcessor(?object $db, int $universe): ?BlueprintHangarProcessor
    {
        $orders = self::orders($db, $universe);
        if ($orders === null) {
            return null;
        }

        return new BlueprintHangarProcessor($orders, CommandGoalHooks::service($db, $universe));
    }

    public static function currencyStore(?object $db): ?DatabaseCommandGoalStore
    {
        return $db === null ? null : new DatabaseCommandGoalStore($db);
    }

    public static function applySlotDebit(?object $db, int $userId, int $newBalance, int $delta, int $now): void
    {
        $store = self::currencyStore($db);
        if ($store === null) {
            return;
        }
        $store->setBalance($userId, $newBalance);
        if (method_exists($store, 'appendLedger')) {
            $store->appendLedger($userId, [
                'delta' => $delta,
                'balance_after' => $newBalance,
                'reason' => SoftCurrencyAccount::REASON_SLOT_UNLOCK,
                'created_at' => $now,
            ]);
        }
    }
}
