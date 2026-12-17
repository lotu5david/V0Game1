<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Fixed system equivalents from design 6.2. Used for listing fees, proxy fees, peer volume.
 * Separate from world supply mid_ratio_vs_metal.
 */
final class MarketEquivalence
{
    public const METAL = 1.0;
    public const CRYSTAL = 1.5;
    public const DEUT = 3.0;
    public const SILICA = 6.0;
    public const SOFT = 500.0;

    public static function of(string $res): float
    {
        return match ($res) {
            MarketAsset::METAL => self::METAL,
            MarketAsset::CRYSTAL => self::CRYSTAL,
            MarketAsset::DEUT => self::DEUT,
            MarketAsset::SILICA => self::SILICA,
            MarketAsset::SOFT => self::SOFT,
            default => 0.0,
        };
    }

    public static function amount(string $res, int|float $qty): float
    {
        return (float) $qty * self::of($res);
    }

    /**
     * Cold-start mid_ratio_vs_metal = system equivalent (metal = 1).
     * Pending design confirmation — see docs/P3_交易中心.md.
     *
     * @return array<string, float>
     */
    public static function coldStartMids(): array
    {
        $out = [];
        foreach (MarketAsset::all() as $res) {
            $out[$res] = self::of($res);
        }

        return $out;
    }
}
