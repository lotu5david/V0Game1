<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Same-counterparty 24h rolling cap (design 6.4).
 * limit = clamp(min(prod24_a, prod24_b) / 6, 2e6, 8e7) in system resource-equivalent.
 */
final class PeerVolumeLimit
{
    public const MIN = 2_000_000.0;
    public const MAX = 80_000_000.0;

    public function limit(float $prod24a, float $prod24b): float
    {
        $raw = min($prod24a, $prod24b) / 6.0;
        return max(self::MIN, min(self::MAX, $raw));
    }

    /**
     * @return array{ok: bool, limit: float, used: float, remaining: float, reason?: string}
     */
    public function check(float $prod24a, float $prod24b, float $usedEquivalent, float $addEquivalent): array
    {
        $limit = $this->limit($prod24a, $prod24b);
        $remaining = max(0.0, $limit - $usedEquivalent);
        if ($addEquivalent > $remaining + 1e-9) {
            return ['ok' => false, 'limit' => $limit, 'used' => $usedEquivalent, 'remaining' => $remaining, 'reason' => 'peer_volume_exceeded'];
        }

        return ['ok' => true, 'limit' => $limit, 'used' => $usedEquivalent, 'remaining' => $remaining];
    }

    /** Canonical unordered pair key (smaller id first). */
    public static function pairKey(int $a, int $b): array
    {
        return $a <= $b ? [$a, $b] : [$b, $a];
    }
}
