<?php

declare(strict_types=1);

namespace App\Game\Market;

use App\Game\Core\UniverseRuleset;

/**
 * Wiring helpers for fleet dispatch / cutover. Domain rules live in ClassicTransportGate.
 */
final class MarketHooks
{
    /**
     * @param array<string, int|float> $cargo metal/crystal/deuterium/silica
     * @return array{ok: bool, equivalent?: float, reason?: string}
     */
    public static function assertPeerTransport(
        int $universe,
        int $fromUserId,
        int $toUserId,
        ?string $fromVerifiedAt,
        array $cargo,
        float $prod24From,
        float $prod24To,
        MarketStore $store,
        \DateTimeImmutable $now,
    ): array {
        if (!UniverseRuleset::for($universe)->hasMarketV2()) {
            return ['ok' => true, 'equivalent' => 0.0];
        }
        $gate = new ClassicTransportGate($store);
        return $gate->assertOutgoingToOther(
            $fromUserId,
            $toUserId,
            $fromVerifiedAt,
            $cargo,
            $prod24From,
            $prod24To,
            $now,
        );
    }
}
