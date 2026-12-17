<?php

declare(strict_types=1);

namespace App\Game\Market;

/** 20% of listing fee booked into daily command pool — accounting only, never paid out here. */
final class CommandPoolBookkeeping
{
    public const SHARE = 0.20;

    public function bookFromListingFee(int $feePaid): int
    {
        if ($feePaid < 1) {
            return 0;
        }

        return (int) floor($feePaid * self::SHARE);
    }
}
