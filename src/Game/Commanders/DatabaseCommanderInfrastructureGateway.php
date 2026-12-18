<?php

declare(strict_types=1);

namespace App\Game\Commanders;

final class DatabaseCommanderInfrastructureGateway implements CommanderInfrastructureGateway
{
    private string $planetsTable;

    public function __construct(private object $db)
    {
        $prefix = (string) $db->getTablePrefix();
        if (!preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('Invalid database table prefix');
        }
        $this->planetsTable = $prefix . 'planets';
    }

    public function prerequisiteLevels(int $userId, int $planetId): ?array
    {
        if ($userId < 1 || $planetId < 1) {
            return null;
        }

        $user = $this->db->selectSingle(
            'SELECT `universe` FROM %%USERS%% WHERE `id` = :user;',
            [':user' => $userId],
        );
        $universe = (int) ($user['universe'] ?? 0);
        if ($universe < 1) {
            return null;
        }

        $catalogRows = $this->db->select(
            'SELECT `universe`, `name` FROM %%VARS%%'
            . ' WHERE `universe` IN (0, :universe)'
            . ' AND `name` IN (\'government_center\', \'command_center\', \'planetary_shipyard\')'
            . ' ORDER BY `universe` DESC;',
            [':universe' => $universe],
        );
        $catalog = [];
        foreach ($catalogRows as $row) {
            $name = (string) ($row['name'] ?? '');
            if (in_array($name, ['government_center', 'command_center', 'planetary_shipyard'], true) && !isset($catalog[$name])) {
                $catalog[$name] = $name;
            }
        }
        if (!isset($catalog['government_center'], $catalog['command_center'], $catalog['planetary_shipyard'])) {
            return null;
        }

        foreach ($catalog as $column) {
            if (!$this->hasPlanetColumn($column)) {
                return null;
            }
        }

        $lock = $this->db->inTransaction() ? ' FOR UPDATE' : '';
        $planet = $this->db->selectSingle(
            'SELECT `' . $catalog['government_center'] . '` AS `government_center`,'
            . ' `' . $catalog['command_center'] . '` AS `command_center`,'
            . ' `' . $catalog['planetary_shipyard'] . '` AS `planetary_shipyard`'
            . ' FROM %%PLANETS%%'
            . ' WHERE `id` = :planet AND `id_owner` = :user AND `universe` = :universe AND `destruyed` = 0'
            . $lock . ';',
            [':planet' => $planetId, ':user' => $userId, ':universe' => $universe],
        );
        if (!is_array($planet) || $planet === []) {
            return null;
        }

        return [
            'government_center' => (int) ($planet['government_center'] ?? 0),
            'command_center' => (int) ($planet['command_center'] ?? 0),
            'planetary_shipyard' => (int) ($planet['planetary_shipyard'] ?? 0),
        ];
    }

    private function hasPlanetColumn(string $column): bool
    {
        $row = $this->db->selectSingle(
            'SELECT COUNT(*) AS `column_count` FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column;',
            [':table' => $this->planetsTable, ':column' => $column],
        );

        return (int) ($row['column_count'] ?? 0) > 0;
    }
}
