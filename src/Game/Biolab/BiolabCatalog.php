<?php

declare(strict_types=1);

namespace App\Game\Biolab;

/**
 * VoidVerse Biolab effects transcribed from the official Biolab wiki page.
 * The wiki does not publish prices or base durations. Those values use the local V0Game progression schedule below;
 * the documented cost-growth and time rules remain unchanged.
 */
final class BiolabCatalog
{
    /**
     * @return list<array{
     *   code: string, category: string, name: string, effect: string, per_level: float|null,
     *   cap: float|null, cap_unit: string|null, base_cost: array{vxp: int, xenogen: int, artifacts: int},
     *   cost_growth: float, base_seconds: int, prerequisite: string|null
     * }>
     */
    public static function researches(): array
    {
        $science = 'science';
        $void = 'void';
        $schedule = [
            'archeotech'             => [[200, 0, 2], 1.90, 1800],
            'lithosymbiosis'         => [[250, 10, 1], 1.85, 1800],
            'bioenergetics_synthesis' => [[100, 0, 0], 1.80, 900],
            'void_propulsion'        => [[100, 0, 0], 1.80, 900],
            'deep_yield'             => [[125, 5, 0], 1.82, 1200],
            'yield_compression'      => [[150, 5, 0], 1.82, 1200],
            'matter_amplifier'       => [[200, 10, 0], 1.85, 1800],
            'research_advancement'   => [[150, 5, 0], 1.82, 1200],
            'excursion_instinct'     => [[150, 10, 0], 1.85, 1200],
            'matter_resonance'       => [[250, 20, 1], 1.88, 1800],
            'terran_evolution'       => [[300, 20, 1], 1.88, 2400],
            'vaar_evolution'         => [[300, 20, 1], 1.88, 2400],
            'qwant_evolution'        => [[300, 20, 1], 1.88, 2400],
            'bio_alloy'              => [[250, 25, 1], 1.88, 2400],
            'psionic_protection'     => [[250, 25, 1], 1.88, 2400],
            'cloning_vats'           => [[300, 25, 1], 1.90, 2700],
            'dread_dampening'        => [[250, 25, 1], 1.88, 2400],
            'neural_uplink'          => [[350, 30, 2], 1.90, 3000],
            'shard_resonance'        => [[350, 30, 2], 1.90, 3000],
            'void_salvage'           => [[400, 40, 2], 1.92, 3600],
        ];
        $parameters = static function (string $code, ?string $prerequisite = null) use ($schedule): array {
            [$cost, $growth, $seconds] = $schedule[$code];

            return [
                'base_cost'    => ['vxp' => $cost[0], 'xenogen' => $cost[1], 'artifacts' => $cost[2]],
                'cost_growth'  => $growth,
                'base_seconds' => $seconds,
                'prerequisite' => $prerequisite,
            ];
        };
        $percentage = static fn(string $code, string $category, string $name, string $effect, float $perLevel, ?float $cap = 25.0, ?string $capUnit = 'percent', ?string $prerequisite = null): array => [
            'code'         => $code,
            'category'     => $category,
            'name'         => $name,
            'effect'       => $effect,
            'per_level'    => $perLevel,
            'cap'          => $cap,
            'cap_unit'     => $capUnit,
        ] + $parameters($code, $prerequisite);

        return [
            [
                'code'      => 'archeotech', 'category' => $science, 'name' => 'Archeotech',
                'effect'    => 'Unlocks relic creation and fusion; +5 relic collection slots per level.',
                'per_level' => null, 'cap' => null, 'cap_unit' => null, 'prerequisite' => null,
            ] + $parameters('archeotech'),
            [
                'code'      => 'lithosymbiosis', 'category' => $science, 'name' => 'Lithosymbiosis',
                'effect'    => 'Reseeds one planet’s bonus resource every 7 days, grants the home planet its first bonus; shifts the roll by +0.1 per level.',
                'per_level' => 0.1, 'cap' => null, 'cap_unit' => 'roll_points', 'prerequisite' => 'Tectonic Stabilization level 1',
            ] + $parameters('lithosymbiosis', 'Tectonic Stabilization level 1'),
            $percentage('bioenergetics_synthesis', $science, 'Bioenergetics Synthesis', 'Building energy use −0.125% per level.', -0.125),
            $percentage('void_propulsion', $science, 'Void Propulsion', 'Fuel use −0.125% per level.', -0.125),
            $percentage('deep_yield', $science, 'Deep Yield', 'Asteroid and debris field yield +0.125% per level.', 0.125),
            $percentage('yield_compression', $science, 'Yield Compression', 'Borehole Aslit +0.25% per level.', 0.25),
            $percentage('matter_amplifier', $science, 'Matter Amplifier', 'All resource production +0.125% per level.', 0.125, null, null),
            $percentage('research_advancement', $science, 'Research Advancement', 'Regular research cost −0.125% per level.', -0.125),
            $percentage('excursion_instinct', $science, 'Excursion Instinct', 'Excursion failure chance −0.25 percentage points per level.', -0.25, 25.0, 'percentage_points'),
            $percentage('matter_resonance', $science, 'Matter Resonance', '0.5% chance per level to copy part of a fleet after a full excursion; doubled at 50% risk.', 0.5),
            $percentage('terran_evolution', $void, 'Terran Evolution', 'Terran commander base stats +0.5% per level.', 0.5),
            $percentage('vaar_evolution', $void, 'Vaa’r Evolution', 'Vaa’r commander base stats +0.5% per level.', 0.5),
            $percentage('qwant_evolution', $void, 'Qwant Evolution', 'Qwant commander base stats +0.5% per level.', 0.5),
            $percentage('bio_alloy', $void, 'Bio-Alloy', 'Void boss counterattack damage −0.5% per level.', -0.5),
            $percentage('psionic_protection', $void, 'Psionic Protection', 'Commander fatigue against Void holds −0.5% per level.', -0.5),
            $percentage('cloning_vats', $void, 'Cloning Vats', 'Commander downtime after a boss fight −1% per level.', -1.0),
            $percentage('dread_dampening', $void, 'Dread Dampening', 'Void realm dread −0.5% per level.', -0.5),
            $percentage('neural_uplink', $void, 'Neural Uplink', 'Commander experience +1% per level.', 1.0),
            $percentage('shard_resonance', $void, 'Shard Resonance', 'Chance of an extra Voidgen shard when breaking a Void hold +0.5% per level.', 0.5),
            $percentage('void_salvage', $void, 'Void Salvage', 'Artifacts and Xenogen from Void boss fights +0.25% per level.', 0.25),
        ];
    }

    /**
     * @return array{
     *   code: string, category: string, name: string, effect: string, per_level: float|null,
     *   cap: float|null, cap_unit: string|null, base_cost: array{vxp: int, xenogen: int, artifacts: int},
     *   cost_growth: float, base_seconds: int, prerequisite: string|null
     * }|null
     */
    public static function find(string $code): ?array
    {
        foreach (self::researches() as $research) {
            if ($research['code'] === $code) {
                return $research;
            }
        }

        return null;
    }
}
