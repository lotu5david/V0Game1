<?php

declare(strict_types=1);

namespace App\Game\Assembly;

interface BuildQueueStore
{
    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function enqueue(array $row): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listForPlanet(int $planetId): array;

    /**
     * @param array<string, mixed> $row
     */
    public function save(array $row): void;

    public function delete(int $id): void;
}
