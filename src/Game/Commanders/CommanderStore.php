<?php

declare(strict_types=1);

namespace App\Game\Commanders;

interface CommanderStore
{
    /** @return array<string, mixed> */
    public function load(int $userId, int $universeId): array;

    /** @param array<string, mixed> $profile */
    public function save(int $userId, int $universeId, array $profile): void;
}
