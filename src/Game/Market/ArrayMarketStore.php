<?php

declare(strict_types=1);

namespace App\Game\Market;

/** In-memory store for P3 unit tests (no DB). */
final class ArrayMarketStore implements MarketStore
{
    /** @var array<string, int> */
    private array $seq = [];
    /** @var array<int, array<string, mixed>> */
    public array $orders = [];
    /** @var array<int, array<string, mixed>> */
    public array $trades = [];
    /** @var list<array<string, mixed>> */
    public array $transfers = [];
    /** @var array<string, float> */
    public array $pairUsed = [];
    /** @var list<array<string, mixed>> */
    public array $snapshots = [];
    /** @var array<string, int> */
    public array $pools = [];

    public function nextId(string $seq): int
    {
        $this->seq[$seq] = ($this->seq[$seq] ?? 0) + 1;
        return $this->seq[$seq];
    }

    public function saveOrder(array $order): void
    {
        $this->orders[(int) $order['id']] = $order;
    }

    public function getOrder(int $id): ?array
    {
        return $this->orders[$id] ?? null;
    }

    public function listOpenOrders(int $universe): array
    {
        $out = [];
        foreach ($this->orders as $o) {
            if ((int) $o['universe'] === $universe && in_array($o['status'], ['open', 'partial'], true)) {
                $out[] = $o;
            }
        }
        return $out;
    }

    public function saveTrade(array $trade): void
    {
        $this->trades[(int) $trade['id']] = $trade;
    }

    public function getTrade(int $id): ?array
    {
        return $this->trades[$id] ?? null;
    }

    public function listHoldingTrades(): array
    {
        $out = [];
        foreach ($this->trades as $t) {
            if (($t['escrow_status'] ?? '') === 'holding') {
                $out[] = $t;
            }
        }
        return $out;
    }

    public function saveTransfer(array $row): void
    {
        $this->transfers[] = $row;
    }

    public function transfersSince(int $userId, string $direction, \DateTimeImmutable $since): array
    {
        $key = $direction === 'from' ? 'from_id' : 'to_id';
        $out = [];
        foreach ($this->transfers as $t) {
            if ((int) $t[$key] === $userId && $t['created_at'] >= $since) {
                $out[] = $t;
            }
        }
        return $out;
    }

    public function getPairUsed(int $a, int $b, \DateTimeImmutable $since): float
    {
        [$x, $y] = PeerVolumeLimit::pairKey($a, $b);
        $sum = 0.0;
        foreach ($this->pairUsed as $k => $v) {
            // key format: a:b:iso
            $parts = explode(':', $k, 3);
            if (count($parts) !== 3) {
                continue;
            }
            if ((int) $parts[0] === $x && (int) $parts[1] === $y && $parts[2] >= $since->format('c')) {
                $sum += $v;
            }
        }
        // Also accumulate from a rolling map keyed without time buckets for tests:
        $simple = $x . ':' . $y;
        return $sum + (float) ($this->pairUsed[$simple] ?? 0.0);
    }

    public function addPairUsed(int $a, int $b, float $eq, \DateTimeImmutable $at): void
    {
        [$x, $y] = PeerVolumeLimit::pairKey($a, $b);
        $simple = $x . ':' . $y;
        $this->pairUsed[$simple] = (float) ($this->pairUsed[$simple] ?? 0.0) + $eq;
        $this->pairUsed[$simple . ':' . $at->format('c')] = $eq;
    }

    public function saveSnapshot(int $universe, \DateTimeImmutable $at, array $mids, array $volumes): void
    {
        foreach ($mids as $res => $mid) {
            $this->snapshots[] = [
                'universe' => $universe,
                'at' => $at,
                'res' => $res,
                'volume_24h' => (int) ($volumes[$res] ?? 0),
                'mid_ratio_vs_metal' => (float) $mid,
            ];
        }
    }

    public function latestMids(int $universe): ?array
    {
        $latestAt = null;
        $mids = [];
        foreach ($this->snapshots as $s) {
            if ((int) $s['universe'] !== $universe) {
                continue;
            }
            $at = $s['at'];
            if ($latestAt === null || $at > $latestAt) {
                $latestAt = $at;
                $mids = [];
            }
            if ($at == $latestAt) {
                $mids[$s['res']] = (float) $s['mid_ratio_vs_metal'];
            }
        }
        return $mids === [] ? null : $mids;
    }

    public function addCommandPool(int $universe, string $dateYmd, int $emblem): void
    {
        $k = $universe . ':' . $dateYmd;
        $this->pools[$k] = (int) ($this->pools[$k] ?? 0) + $emblem;
    }

    public function commandPool(int $universe, string $dateYmd): int
    {
        return (int) ($this->pools[$universe . ':' . $dateYmd] ?? 0);
    }
}
