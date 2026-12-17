<?php

declare(strict_types=1);

namespace App\Game\Assembly;

interface BlueprintStore
{
    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function save(array $row): array;

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $universe, int $userId): array;

    public function extraSlots(int $universe, int $userId, string $kind): int;

    public function setExtraSlots(int $universe, int $userId, string $kind, int $count): void;
}
