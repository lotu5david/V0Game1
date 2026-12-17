<?php

declare(strict_types=1);

namespace App\Game\Market;

final class ArrayMarketWallet implements MarketWallet
{
    /** @var array<int, int> */
    public array $soft = [];
    /** @var array<int, array<string, int>> */
    public array $assets = [];
    /** @var array<int, ?string> */
    public array $email = [];
    /** @var array<int, float> */
    public array $prod24 = [];

    public function softBalance(int $userId): int
    {
        return (int) ($this->soft[$userId] ?? 0);
    }

    public function setSoftBalance(int $userId, int $balance): void
    {
        $this->soft[$userId] = $balance;
    }

    public function assetBalance(int $userId, string $res): int
    {
        if ($res === MarketAsset::SOFT) {
            return $this->softBalance($userId);
        }
        return (int) ($this->assets[$userId][$res] ?? 0);
    }

    public function creditAsset(int $userId, string $res, int $delta): bool
    {
        if ($res === MarketAsset::SOFT) {
            $next = $this->softBalance($userId) + $delta;
            if ($next < 0) {
                return false;
            }
            $this->soft[$userId] = $next;
            return true;
        }
        $cur = $this->assetBalance($userId, $res);
        $next = $cur + $delta;
        if ($next < 0) {
            return false;
        }
        $this->assets[$userId][$res] = $next;
        return true;
    }

    public function emailVerifiedAt(int $userId): ?string
    {
        return $this->email[$userId] ?? null;
    }

    public function setEmailVerifiedAt(int $userId, ?string $at): void
    {
        $this->email[$userId] = $at;
    }

    public function prod24Equivalent(int $userId): float
    {
        return (float) ($this->prod24[$userId] ?? 0.0);
    }
}
