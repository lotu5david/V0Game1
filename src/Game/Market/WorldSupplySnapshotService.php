<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Builds a 10-minute world supply snapshot.
 * Cold start uses system equivalents when no trade history mid is provided.
 */
final class WorldSupplySnapshotService
{
    public const INTERVAL_SECONDS = 600;

    public function __construct(private MarketStore $store) {}

    /**
     * @param array<string, float>|null $computedMids from recent trades; null => cold start
     * @param array<string, int> $volumes24h
     * @return array<string, float>
     */
    public function snapshot(int $universe, \DateTimeImmutable $at, ?array $computedMids = null, array $volumes24h = []): array
    {
        $mids = $computedMids ?? MarketEquivalence::coldStartMids();
        $mids[MarketAsset::METAL] = 1.0;
        $this->store->saveSnapshot($universe, $at, $mids, $volumes24h);

        return $mids;
    }

    /** @return array<string, float> */
    public function currentMids(int $universe): array
    {
        return $this->store->latestMids($universe) ?? MarketEquivalence::coldStartMids();
    }
}
