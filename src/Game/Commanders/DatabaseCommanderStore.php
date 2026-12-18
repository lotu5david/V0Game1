<?php

declare(strict_types=1);

namespace App\Game\Commanders;

final class DatabaseCommanderStore implements CommanderStore
{
    private string $table;

    public function __construct(private object $db)
    {
        $prefix = (string) $db->getTablePrefix();
        if (!preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('Invalid database table prefix');
        }
        $this->table = '`' . $prefix . 'void_commanders_profile`';
    }

    public function load(int $userId, int $universeId): array
    {
        $row = $this->db->selectSingle(
            'SELECT profile_json FROM ' . $this->table . '
             WHERE user_id = :user AND universe_id = :universe;',
            [':user' => $userId, ':universe' => $universeId],
        );
        if (empty($row['profile_json'])) {
            return [];
        }
        $profile = json_decode((string) $row['profile_json'], true);

        return is_array($profile) ? $profile : [];
    }

    public function save(int $userId, int $universeId, array $profile): void
    {
        $this->db->insert(
            'INSERT INTO ' . $this->table . ' (user_id, universe_id, profile_json, updated_at)
             VALUES (:user, :universe, :profile, :updated)
             ON DUPLICATE KEY UPDATE profile_json = VALUES(profile_json), updated_at = VALUES(updated_at);',
            [
                ':user' => $userId,
                ':universe' => $universeId,
                ':profile' => json_encode($profile, JSON_THROW_ON_ERROR),
                ':updated' => gmdate('Y-m-d H:i:s'),
            ],
        );
    }
}
