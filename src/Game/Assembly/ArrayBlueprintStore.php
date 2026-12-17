<?php

declare(strict_types=1);

namespace App\Game\Assembly;

final class ArrayBlueprintStore implements BlueprintStore
{
    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    /** @var array<string, array{ship: int, turret: int}> */
    private array $extras = [];

    private int $nextId = 1;

    public function save(array $row): array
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

    public function find(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function listForUser(int $universe, int $userId): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            if ((int) $row['universe'] === $universe && (int) $row['user_id'] === $userId) {
                $out[] = $row;
            }
        }
        usort($out, static fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));

        return $out;
    }

    public function extraSlots(int $universe, int $userId, string $kind): int
    {
        $key = $universe . ':' . $userId;
        $row = $this->extras[$key] ?? ['ship' => 0, 'turret' => 0];

        return (int) ($row[$kind] ?? 0);
    }

    public function setExtraSlots(int $universe, int $userId, string $kind, int $count): void
    {
        $key = $universe . ':' . $userId;
        if (!isset($this->extras[$key])) {
            $this->extras[$key] = ['ship' => 0, 'turret' => 0];
        }
        $this->extras[$key][$kind] = max(0, $count);
    }
}
