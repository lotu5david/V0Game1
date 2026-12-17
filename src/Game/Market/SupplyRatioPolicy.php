<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Deviation d vs world mid_ratio_vs_metal (design 6.3).
 * d<=20% factor 1; 20%<d<=35% factor 2; d>35% reject (factor 0).
 */
final class SupplyRatioPolicy
{
    public const BAND_OK = 0.20;
    public const BAND_WARN = 0.35;

    /**
     * @param array<string, float> $midVsMetal
     * @return array{ok: bool, d: float, fee_factor: float, reason?: string}
     */
    public function evaluate(string $offerRes, int $offerAmount, string $wantRes, int $wantAmount, array $midVsMetal): array
    {
        if ($offerRes === $wantRes) {
            return ['ok' => false, 'd' => 0.0, 'fee_factor' => 0.0, 'reason' => 'same_asset'];
        }
        if (!MarketAsset::isTradable($offerRes) || !MarketAsset::isTradable($wantRes)) {
            return ['ok' => false, 'd' => 0.0, 'fee_factor' => 0.0, 'reason' => 'not_tradable'];
        }
        if ($offerAmount < 1 || $wantAmount < 1) {
            return ['ok' => false, 'd' => 0.0, 'fee_factor' => 0.0, 'reason' => 'invalid_amount'];
        }
        $midOffer = (float) ($midVsMetal[$offerRes] ?? 0.0);
        $midWant = (float) ($midVsMetal[$wantRes] ?? 0.0);
        if ($midOffer <= 0.0 || $midWant <= 0.0) {
            return ['ok' => false, 'd' => 0.0, 'fee_factor' => 0.0, 'reason' => 'missing_mid'];
        }
        $offerMe = $offerAmount * $midOffer;
        $wantMe = $wantAmount * $midWant;
        $d = abs($wantMe - $offerMe) / max($offerMe, 1e-9);
        if ($d > self::BAND_WARN) {
            return ['ok' => false, 'd' => $d, 'fee_factor' => 0.0, 'reason' => 'deviation_rejected'];
        }
        $factor = $d <= self::BAND_OK ? 1.0 : 2.0;

        return ['ok' => true, 'd' => $d, 'fee_factor' => $factor];
    }
}
