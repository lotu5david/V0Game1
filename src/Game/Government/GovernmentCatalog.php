<?php

declare(strict_types=1);

namespace App\Game\Government;

/**
 * The default Government rules from the VoidVerse Government wiki.
 *
 * Effect keys are intentionally engine-neutral. Consumers can use the snapshot to
 * apply effects without coupling this feature to the production or combat engines.
 */
final class GovernmentCatalog
{
    public const COOLDOWN = 2_592_000;

    /**
     * @return array<int, array{label: string, requirements: array<string, int>, doctrines: array<string, array{label: string, category: string, description: string, effects: array<string, int|float|string|array<string, int>>}>}>
     */
    public static function tiers(): array
    {
        return [
            1 => [
                'label'        => 'Government System',
                'requirements' => ['government_network' => 1],
                'doctrines'    => [
                    'confederation'  => self::doctrine('Confederation', 'civilian', 'Transport speed +25%.', ['transport_speed_percent' => 25]),
                    'oligarchy'      => self::doctrine('Oligarchy', 'economy', 'G.E.L.D. production +12%.', ['geld_production_percent' => 12]),
                    'republic'       => self::doctrine('Republic', 'economy', 'Resource production +2%.', ['resource_production_percent' => 2]),
                    'military_state' => self::doctrine('Military State', 'military', 'Combat ship build time -20%.', ['combat_ship_build_time_percent' => -20]),
                ],
            ],
            2 => [
                'label'        => 'Computing & Engineering',
                'requirements' => ['photonic_computing' => 10, 'robot_engineering' => 4],
                'doctrines'    => [
                    'core_terminus' => self::doctrine('Core Terminus', 'civilian', 'Interstellar speed +15%, including colony ships.', [
                        'interstellar_speed_percent' => 15,
                        'includes_colony_ships'      => 1,
                    ]),
                    'conservation'         => self::doctrine('Conservation', 'economy', 'Energy consumption -5%.', ['energy_consumption_percent' => -5]),
                    'skunkworks'           => self::doctrine('Skunkworks', 'military', 'Fleet fuel consumption -10%.', ['fleet_fuel_consumption_percent' => -10]),
                    'tactical_integration' => self::doctrine('Tactical Integration', 'military', 'Civilian ships deal four times their damage.', ['civilian_ship_damage_multiplier' => 4]),
                ],
            ],
            3 => [
                'label'        => 'Doctrine',
                'requirements' => [
                    'energy_research'    => 14,
                    'photonic_computing' => 16,
                    'subspace_drives'    => 4,
                ],
                'doctrines' => [
                    'utilitarianism' => self::doctrine('Utilitarianism', 'economy', 'Energy output +4%.', ['energy_output_percent' => 4]),
                    'expansionism'   => self::doctrine('Expansionism', 'civilian', '+1 colony slot; counts as +1 Science Network level for research access.', [
                        'colony_slots'                           => 1,
                        'science_network_research_access_levels' => 1,
                    ]),
                    'efficientism' => self::doctrine('Efficientism', 'economy', '+4 Matter Compression levels for Assembly component unlock checks.', ['assembly_research_levels' => ['matter_compression' => 4]]),
                    'militarism'   => self::doctrine('Militarism', 'military', '+1 Chassis Integrity and Weapon Research level for Assembly component unlock checks.', ['assembly_research_levels' => [
                        'chassis_integrity' => 1,
                        'weapon_research'   => 1,
                    ]]),
                ],
            ],
            4 => [
                'label'        => 'Cybernetics',
                'requirements' => [
                    'energy_research'    => 20,
                    'photonic_computing' => 22,
                    'neural_networks'    => 2,
                ],
                'doctrines' => [
                    'singularity'  => self::doctrine('Singularity', 'economy', 'Research cost -3%.', ['research_cost_percent' => -3]),
                    'neural_nexus' => self::doctrine('Neural Nexus', 'civilian', 'Fleet command slots +25%, rounded up.', [
                        'fleet_command_slots_percent'  => 25,
                        'fleet_command_slots_rounding' => 'ceil',
                    ]),
                    'omniscience' => self::doctrine('Omniscience', 'military', 'Spy probe and counterscan base success chance increases from 50% to 90%.', [
                        'spy_probe_base_success_percent'   => 90,
                        'counterscan_base_success_percent' => 90,
                    ]),
                    'cyber_ascendancy' => self::doctrine('Cyber Ascendancy', 'economy', 'Drone cost -20%.', ['drone_cost_percent' => -20]),
                ],
            ],
            5 => [
                'label'        => 'Transdisciplinary Science',
                'requirements' => [
                    'energy_research'   => 28,
                    'robot_engineering' => 14,
                    'neural_networks'   => 4,
                ],
                'doctrines' => [
                    'arcanum_protocol'  => self::doctrine('Arcanum Protocol', 'civilian', 'Every excursion reward +10%.', ['excursion_reward_percent' => 10]),
                    'resource_mapping'  => self::doctrine('Resource Mapping', 'economy', 'Counts as +4 Mining Efficiency levels.', ['mining_efficiency_levels' => 4]),
                    'stacking_protocol' => self::doctrine('Stacking Protocol', 'civilian', 'Counts as +2 Engine Engineering levels for engine types in Command.', ['command_engine_engineering_levels' => 2]),
                    'resonance_barrier' => self::doctrine('Resonance Barrier', 'military', 'With an available Shield Emitter, shield regeneration minimum and maximum each increase by 10%; per-round regeneration is capped at 50%.', [
                        'shield_regeneration_min_percent'       => 10,
                        'shield_regeneration_max_percent'       => 10,
                        'shield_regeneration_round_cap_percent' => 50,
                        'requires_shield_emitter'               => 1,
                    ]),
                ],
            ],
            6 => [
                'label'        => 'Sovereignty',
                'requirements' => [
                    'energy_research'    => 32,
                    'photonic_computing' => 32,
                    'robot_engineering'  => 18,
                    'neural_networks'    => 8,
                    'matter_compression' => 20,
                ],
                'doctrines' => [
                    'manifold' => self::doctrine('Manifold', 'civilian', '+1 Government Network level (colony slot and Science Network research-access check).', [
                        'government_network_levels'              => 1,
                        'colony_slots'                           => 1,
                        'science_network_research_access_levels' => 1,
                    ]),
                    'post_scarcity' => self::doctrine('Post-Scarcity', 'economy', 'Resource production +3%.', ['resource_production_percent' => 3]),
                    'reclamation'   => self::doctrine('Reclamation', 'economy', 'Debris and asteroid yield +15%.', [
                        'debris_yield_percent'   => 15,
                        'asteroid_yield_percent' => 15,
                    ]),
                    'last_light' => self::doctrine('Last Light', 'military', 'When one of your planets is attacked, your ships and defenses gain +15% hull and shields.', [
                        'defender_hull_percent'   => 15,
                        'defender_shield_percent' => 15,
                    ]),
                ],
            ],
            7 => [
                'label'        => 'Dominion',
                'requirements' => [
                    'energy_research'    => 40,
                    'photonic_computing' => 34,
                    'robot_engineering'  => 20,
                    'neural_networks'    => 10,
                    'matter_compression' => 22,
                ],
                'doctrines' => [
                    'pathfinders' => self::doctrine('Pathfinders', 'civilian', '+1 full excursion per day.', ['daily_full_excursions' => 1]),
                    'attunement'  => self::doctrine('Attunement', 'civilian', 'Installed relics are 10% stronger, up to 100%.', [
                        'installed_relic_strength_percent'     => 10,
                        'installed_relic_strength_cap_percent' => 100,
                    ]),
                    'hive_mind' => self::doctrine('Hive Mind', 'economy', 'Regular research time -10% and cost -5%; excludes Biolab.', [
                        'research_time_percent' => -10,
                        'research_cost_percent' => -5,
                        'excludes_biolab'       => 1,
                    ]),
                    'void_hunters' => self::doctrine('Void Hunters', 'military', 'Damage against Void bosses +15%.', ['void_boss_damage_percent' => 15]),
                ],
            ],
            8 => [
                'label'        => 'Ascendance',
                'requirements' => [
                    'energy_research'    => 44,
                    'photonic_computing' => 36,
                    'robot_engineering'  => 22,
                    'neural_networks'    => 12,
                    'matter_compression' => 24,
                ],
                'doctrines' => [
                    'spacetime' => self::doctrine('Spacetime', 'civilian', 'Ship speed +15% and ship build time -25%.', [
                        'ship_speed_percent'      => 15,
                        'ship_build_time_percent' => -25,
                    ]),
                    'matter' => self::doctrine('Matter', 'economy', 'Storage and ship cargo +30%.', [
                        'storage_capacity_percent'    => 30,
                        'ship_cargo_capacity_percent' => 30,
                    ]),
                    'existence' => self::doctrine('Existence', 'military', 'Damage +20% and fuel consumption -15%.', [
                        'damage_percent'           => 20,
                        'fuel_consumption_percent' => -15,
                    ]),
                    'permanence' => self::doctrine('Permanence', 'military', 'Hull and shields +15%.', [
                        'hull_percent'   => 15,
                        'shield_percent' => 15,
                    ]),
                ],
            ],
        ];
    }

    /**
     * @param array<string, int|float|string|array<string, int>> $effects
     * @return array{label: string, category: string, description: string, effects: array<string, int|float|string|array<string, int>>}
     */
    private static function doctrine(string $label, string $category, string $description, array $effects): array
    {
        return [
            'label'       => $label,
            'category'    => $category,
            'description' => $description,
            'effects'     => $effects,
        ];
    }

    /**
     * @return array<string, array{4: array<string, int|string>, 8: array<string, int|string>}>
     */
    public static function categoryBonuses(): array
    {
        return [
            'civilian' => [4 => ['ship_speed_percent' => 8], 8 => [
                'ship_speed_percent' => 20,
                'excludes_drones'    => 1,
            ]],
            'economy' => [
                4 => ['resource_production_percent' => 2],
                8 => ['resource_production_percent' => 5],
            ],
            'military' => [4 => ['attack_percent' => 4, 'shield_percent' => 4, 'hull_percent' => 4], 8 => [
                'attack_percent' => 10,
                'shield_percent' => 10,
                'hull_percent'   => 10,
            ]],
        ];
    }
}
