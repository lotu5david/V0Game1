<?php

declare(strict_types=1);

namespace App\Game\Commanders;

final class ArrayCommanderStore implements CommanderStore
{
    /** @var array<string, array<string, mixed>> */
    private array $profiles = [];

    public function load(int $userId, int $universeId): array
    {
        return $this->profiles[$this->key($userId, $universeId)] ?? [];
    }

    public function save(int $userId, int $universeId, array $profile): void
    {
        $this->profiles[$this->key($userId, $universeId)] = $profile;
    }

    private function key(int $userId, int $universeId): string
    {
        return $universeId . ':' . $userId;
    }
}
