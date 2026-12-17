<?php

declare(strict_types=1);

namespace App\Game\Assembly;

final class ArrayBuildQueueStore implements BuildQueueStore
{
    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    private int $nextId = 1;

    public function enqueue(array $row): array
    {
        if (empty($row['id'])) {
            $row['id'] = $this->nextId++;
        } else {
            $this->nextId = max($this->nextId, ((int) $row['id']) + 1);
        }
        $row['id'] = (int) $row['id'];
        $this->rows[$row['id']] = $row;

        return $row;
    }

    public function listForPlanet(int $planetId): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            if ((int) $row['planet_id'] === $planetId) {
                $out[] = $row;
            }
        }
        usort($out, static fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));

        return $out;
    }

    public function save(array $row): void
    {
        $this->rows[(int) $row['id']] = $row;
    }

    public function delete(int $id): void
    {
        unset($this->rows[$id]);
    }
}
