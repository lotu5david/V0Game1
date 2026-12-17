<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Minimal wallet surface for market tests / wiring.
 * Soft currency is account-level; minerals are planet-level in production.
 */
interface MarketWallet
{
    public function softBalance(int $userId): int;

    public function setSoftBalance(int $userId, int $balance): void;

    public function assetBalance(int $userId, string $res): int;

    public function creditAsset(int $userId, string $res, int $delta): bool;

    public function emailVerifiedAt(int $userId): ?string;

    public function setEmailVerifiedAt(int $userId, ?string $at): void;

    public function prod24Equivalent(int $userId): float;
}
