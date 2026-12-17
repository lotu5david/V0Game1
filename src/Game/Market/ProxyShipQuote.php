<?php

declare(strict_types=1);

namespace App\Game\Market;

/** Proxy delivery: 8% cut from shipped offer + emblem fee (design 6.4). */
final class ProxyShipQuote
{
    public const CUT_RATE = 0.08;
    public const EMBLEM_PER_EQ = 20000.0;
    public const ARRIVE_SECONDS = 1800; // 30 minutes, already includes 10x

    public function cutAmount(int $offerFill): int
    {
        return (int) floor($offerFill * self::CUT_RATE);
    }

    public function emblemFee(string $offerRes, int $offerFill): int
    {
        $eq = MarketEquivalence::amount($offerRes, $offerFill);
        return max(1, (int) ceil($eq / self::EMBLEM_PER_EQ));
    }

    public function arriveAt(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('+' . self::ARRIVE_SECONDS . ' seconds');
    }
}
