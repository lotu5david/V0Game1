<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Listing fee: max(5, ceil(0.005 * equivalent / 500)) * duration factor * deviation factor.
 */
final class ListingFeeCalculator
{
    public const MIN_FEE = 5;
    public const DURATION_FACTORS = [12 => 1.0, 24 => 1.8, 48 => 3.0];

    public function baseFee(string $offerRes, int $offerAmount): int
    {
        $eq = MarketEquivalence::amount($offerRes, $offerAmount);
        return max(self::MIN_FEE, (int) ceil(0.005 * $eq / 500.0));
    }

    public function durationFactor(int $hours): float
    {
        if (!isset(self::DURATION_FACTORS[$hours])) {
            throw new \InvalidArgumentException('duration_hours must be 12, 24 or 48');
        }

        return self::DURATION_FACTORS[$hours];
    }

    /**
     * @return array{ok: bool, fee: int, base: int, duration_factor: float, deviation_factor: float, reason?: string}
     */
    public function quote(string $offerRes, int $offerAmount, int $hours, float $deviationFactor = 1.0): array
    {
        if ($offerAmount < 1 || !MarketAsset::isTradable($offerRes)) {
            return ['ok' => false, 'fee' => 0, 'base' => 0, 'duration_factor' => 0.0, 'deviation_factor' => 0.0, 'reason' => 'invalid_offer'];
        }
        if ($deviationFactor <= 0) {
            return ['ok' => false, 'fee' => 0, 'base' => 0, 'duration_factor' => 0.0, 'deviation_factor' => 0.0, 'reason' => 'rejected_deviation'];
        }
        try {
            $df = $this->durationFactor($hours);
        } catch (\InvalidArgumentException) {
            return ['ok' => false, 'fee' => 0, 'base' => 0, 'duration_factor' => 0.0, 'deviation_factor' => 0.0, 'reason' => 'invalid_duration'];
        }
        $base = $this->baseFee($offerRes, $offerAmount);
        $fee = (int) ceil($base * $df * $deviationFactor);

        return [
            'ok' => true,
            'fee' => $fee,
            'base' => $base,
            'duration_factor' => $df,
            'deviation_factor' => $deviationFactor,
        ];
    }
}
