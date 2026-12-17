<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

/** In-memory store for unit tests and domain services without DB. */
final class ArrayPlayModeStore implements PlayModeStore
{
    /** @var array<int, AccountPlayMode> */
    private array $rows = [];

    public function load(int $userId): AccountPlayMode
    {
        return $this->rows[$userId] ?? AccountPlayMode::empty($userId);
    }

    public function save(AccountPlayMode $mode): void
    {
        $this->rows[$mode->userId] = $mode;
    }
}
