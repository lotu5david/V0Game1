<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

interface PlayModeStore
{
    public function load(int $userId): AccountPlayMode;

    public function save(AccountPlayMode $mode): void;
}
