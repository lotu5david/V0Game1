<?php

declare(strict_types=1);

namespace App\Game\Market;

interface MarketStore
{
    public function nextId(string $seq): int;

    /** @param array<string, mixed> $order */
    public function saveOrder(array $order): void;

    public function getOrder(int $id): ?array;

    /** @return list<array<string, mixed>> */
    public function listOpenOrders(int $universe): array;

    /** @param array<string, mixed> $trade */
    public function saveTrade(array $trade): void;

    public function getTrade(int $id): ?array;

    /** @return list<array<string, mixed>> */
    public function listHoldingTrades(): array;

    /** @param array<string, mixed> $row */
    public function saveTransfer(array $row): void;

    /** @return list<array<string, mixed>> */
    public function transfersSince(int $userId, string $direction, \DateTimeImmutable $since): array;

    public function getPairUsed(int $a, int $b, \DateTimeImmutable $since): float;

    public function addPairUsed(int $a, int $b, float $eq, \DateTimeImmutable $at): void;

    /** @param array<string, float> $mids */
    public function saveSnapshot(int $universe, \DateTimeImmutable $at, array $mids, array $volumes): void;

    /** @return array<string, float>|null */
    public function latestMids(int $universe): ?array;

    public function addCommandPool(int $universe, string $dateYmd, int $emblem): void;

    public function commandPool(int $universe, string $dateYmd): int;
}
