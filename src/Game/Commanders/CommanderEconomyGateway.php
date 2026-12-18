<?php

declare(strict_types=1);

namespace App\Game\Commanders;

/**
 * Economy operations use the V0Game new-economy compatibility mapping.
 * G.E.L.D. still requires the users.soft_currency migration. Debits share the
 * caller's transaction with the commander profile save.
 */
interface CommanderEconomyGateway
{
    public function supportsGeld(int $userId): bool;

    public function debitAcademyUpgrade(int $userId, int $planetId, int $aslit, int $crlit, int $sem): bool;

    public function debitGeld(int $userId, int $amount): bool;
}
