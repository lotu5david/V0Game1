<?php

declare(strict_types=1);

namespace App\Game\Commanders;

use App\Game\Core\UniverseRuleset;

final class DatabaseCommanderEconomyGateway implements CommanderEconomyGateway
{
    private string $usersTable;

    public function __construct(private object $db)
    {
        $prefix = (string) $db->getTablePrefix();
        if (!preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('Invalid database table prefix');
        }
        $this->usersTable = $prefix . 'users';
    }

    public function supportsGeld(int $userId): bool
    {
        $universe = $this->userUniverse($userId, false);
        return $universe !== null
            && UniverseRuleset::for($universe)->hasNewEconomy()
            && $this->hasColumn('soft_currency');
    }

    public function debitAcademyUpgrade(int $userId, int $planetId, int $aslit, int $crlit, int $sem): bool
    {
        if (!$this->db->inTransaction() || min($aslit, $crlit, $sem) < 0) {
            return false;
        }
        $universe = $this->userUniverse($userId, true);
        if ($universe === null || !UniverseRuleset::for($universe)->hasNewEconomy()) {
            return false;
        }

        $mapping = CommanderResourceMapping::forUniverse($universe);
        if ($mapping === null) {
            return false;
        }
        $metal = $mapping->aslit;
        $crystal = $mapping->crlit;
        $deuterium = $mapping->sem;
        $planet = $this->db->selectSingle(
            'SELECT `' . $metal . '` AS aslit, `' . $crystal . '` AS crlit, `' . $deuterium . '` AS sem
             FROM %%PLANETS%%
             WHERE id = :planet AND id_owner = :user AND universe = :universe AND destruyed = 0
             FOR UPDATE;',
            [':planet' => $planetId, ':user' => $userId, ':universe' => $universe],
        );
        if (
            empty($planet)
            || (float) $planet['aslit'] < $aslit
            || (float) $planet['crlit'] < $crlit
            || (float) $planet['sem'] < $sem
        ) {
            return false;
        }

        return $this->db->update(
            'UPDATE %%PLANETS%% SET
                `' . $metal . '` = `' . $metal . '` - :aslit,
                `' . $crystal . '` = `' . $crystal . '` - :crlit,
                `' . $deuterium . '` = `' . $deuterium . '` - :sem
             WHERE id = :planet AND id_owner = :user AND universe = :universe AND destruyed = 0;',
            [
                ':aslit' => $aslit,
                ':crlit' => $crlit,
                ':sem' => $sem,
                ':planet' => $planetId,
                ':user' => $userId,
                ':universe' => $universe,
            ],
        ) !== false;
    }

    public function debitGeld(int $userId, int $amount): bool
    {
        if (!$this->db->inTransaction() || $amount < 1) {
            return false;
        }
        $universe = $this->userUniverse($userId, true);
        if (
            $universe === null
            || !UniverseRuleset::for($universe)->hasNewEconomy()
            || !$this->hasColumn('soft_currency')
        ) {
            return false;
        }
        $user = $this->db->selectSingle(
            'SELECT soft_currency FROM %%USERS%% WHERE id = :user AND universe = :universe FOR UPDATE;',
            [':user' => $userId, ':universe' => $universe],
        );
        if (empty($user) || (int) $user['soft_currency'] < $amount) {
            return false;
        }
        return $this->db->update(
            'UPDATE %%USERS%% SET soft_currency = soft_currency - :amount
             WHERE id = :user AND universe = :universe AND soft_currency >= :amount;',
            [':amount' => $amount, ':user' => $userId, ':universe' => $universe],
        ) !== false;
    }

    private function userUniverse(int $userId, bool $forUpdate): ?int
    {
        $row = $this->db->selectSingle(
            'SELECT universe FROM %%USERS%% WHERE id = :user' . ($forUpdate ? ' FOR UPDATE;' : ';'),
            [':user' => $userId],
        );

        return empty($row) ? null : (int) $row['universe'];
    }

    private function hasColumn(string $column): bool
    {
        try {
            $row = $this->db->selectSingle(
                'SELECT COUNT(*) AS column_count
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column;',
                [':table' => $this->usersTable, ':column' => $column],
            );
        } catch (\Throwable) {
            return false;
        }

        return (int) ($row['column_count'] ?? 0) > 0;
    }
}
