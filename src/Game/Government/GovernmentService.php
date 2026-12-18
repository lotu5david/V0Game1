<?php

declare(strict_types=1);

namespace App\Game\Government;

use App\Game\Core\Database;

/**
 * Persists irreversible per-tier doctrine selections and builds the engine-neutral active-effect snapshot.
 */
final class GovernmentService
{
    public const OK = 'ok';
    public const LOCKED = 'locked';
    public const COOLDOWN = 'cooldown';
    public const INVALID = 'invalid';
    public const UNAVAILABLE = 'unavailable';
    public const UNCHANGED = 'unchanged';

    public function __construct(private readonly Database $db) {}

    /**
     * @return array<int, array{doctrine: string, changed_at: int}>
     */
    public function choices(int $userId): array
    {
        $rows = $this->db->select(
            'SELECT `tier`, `doctrine`, `changed_at` FROM ' . $this->table() . ' WHERE `user_id` = :user;',
            [':user' => $userId],
        );
        $choices = [];
        foreach ($rows as $row) {
            $choices[(int) $row['tier']] = [
                'doctrine'   => (string) $row['doctrine'],
                'changed_at' => (int) $row['changed_at'],
            ];
        }

        return $choices;
    }

    /**
     * Attempt a doctrine choice. The player's row serializes first-pick races even when no tier choice exists yet.
     *
     * @param array<string, int> $researchLevels current user research levels by catalog key
     */
    public function choose(int $userId, int $universeId, int $tier, string $doctrine, int $now, array $researchLevels): string
    {
        if (!isset(GovernmentCatalog::tiers()[$tier]['doctrines'][$doctrine])) {
            return self::INVALID;
        }

        $this->db->startTransaction();
        try {
            $player = $this->db->selectSingle(
                'SELECT * FROM %%USERS%% WHERE `id` = :user AND `universe` = :universe FOR UPDATE;',
                [':user' => $userId, ':universe' => $universeId],
            );
            if (empty($player)) {
                $this->db->rollback();
                return self::UNAVAILABLE;
            }

            $current = $this->db->selectSingle(
                'SELECT `doctrine`, `changed_at` FROM ' . $this->table() . ' WHERE `user_id` = :user AND `tier` = :tier FOR UPDATE;',
                [':user' => $userId, ':tier' => $tier],
            );
            $liveResearchLevels = array_replace($researchLevels, self::researchLevelsFromUserRow($player));
            $status = self::selectionStatus($tier, $doctrine, $liveResearchLevels, is_array($current) ? [
                'doctrine'   => (string) $current['doctrine'],
                'changed_at' => (int) $current['changed_at'],
            ] : null, $now);
            if ($status !== self::OK) {
                $this->db->commit();
                return $status;
            }

            $this->db->replace(
                'REPLACE INTO ' . $this->table() . ' (`user_id`, `tier`, `doctrine`, `changed_at`) VALUES (:user, :tier, :doctrine, :changed);',
                [
                    ':user'     => $userId,
                    ':tier'     => $tier,
                    ':doctrine' => $doctrine,
                    ':changed'  => $now,
                ],
            );
            $this->db->commit();

            return self::OK;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $error;
        }
    }

    /**
     * The choice policy shared by the persistence action and its focused tests.
     *
     * @param array<string, int> $researchLevels
     * @param array{doctrine: string, changed_at: int}|null $current
     */
    public static function selectionStatus(int $tier, string $doctrine, array $researchLevels, ?array $current, int $now): string
    {
        $catalog = GovernmentCatalog::tiers();
        if (!isset($catalog[$tier]['doctrines'][$doctrine])) {
            return self::INVALID;
        }
        if (!self::isUnlocked($catalog[$tier]['requirements'], $researchLevels)) {
            return self::LOCKED;
        }
        if ($current !== null && $current['doctrine'] === $doctrine) {
            return self::UNCHANGED;
        }
        if ($current !== null && $now < $current['changed_at'] + GovernmentCatalog::COOLDOWN) {
            return self::COOLDOWN;
        }

        return self::OK;
    }

    /**
     * @param array<string, int> $requirements
     * @param array<string, int> $researchLevels
     */
    public static function isUnlocked(array $requirements, array $researchLevels): bool
    {
        foreach ($requirements as $research => $level) {
            if (($researchLevels[$research] ?? 0) < $level) {
                return false;
            }
        }

        return true;
    }

    /**
     * Read canonical Government research levels from a locked/current user row.
     *
     * @param array<string, mixed> $user
     * @return array<string, int>
     */
    public static function researchLevelsFromUserRow(array $user): array
    {
        $columns = [
            'government_network' => ['government_network_tech', 'government_network'],
            'photonic_computing' => ['computer_tech', 'photonic_computing_tech', 'photonic_computing', 'photonics_tech'],
            'robot_engineering'  => ['robot_engineering_tech', 'robot_engineering'],
            'energy_research'    => ['energy_tech', 'energy_research_tech', 'energy_research'],
            'subspace_drives'    => ['hyperspace_tech', 'subspace_drives_tech', 'subspace_drive_tech', 'subspace_drives'],
            'neural_networks'    => ['neural_network_tech', 'neural_networks_tech', 'neural_networks'],
            'matter_compression' => ['matter_compression_tech', 'matter_compression'],
        ];
        $levels = [];
        foreach ($columns as $research => $aliases) {
            foreach ($aliases as $column) {
                if (array_key_exists($column, $user) && $user[$column] !== null) {
                    $levels[$research] = max(0, (int) $user[$column]);
                    break;
                }
            }
        }

        return $levels;
    }

    /**
     * Active effects for a player, suitable for direct use by game-engine calculations.
     *
     * @return array<string, int|float|string|array<string, int>>
     */
    public static function effectsForUser(Database $db, int $userId): array
    {
        return self::effectSnapshot((new self($db))->choices($userId))['effects'];
    }

    /**
     * Apply a percentage effect to a numeric game value.
     *
     * @param array<string, int|float|string|array<string, int>> $effects
     */
    public static function applyPercent(int|float $value, array $effects, string $effect): int|float
    {
        return $value * max(0, 1 + (float) ($effects[$effect] ?? 0) / 100);
    }

    /**
     * @param array<int, array{doctrine: string, changed_at: int}> $choices
     * @return array{effects: array<string, int|float|string|array<string, int>>, categories: array<string, int>, category_bonuses: array<string, array<int, array<string, int|string>>>, active_doctrines: array<int, string>}
     */
    public static function effectSnapshot(array $choices): array
    {
        $effects = [];
        $categories = ['civilian' => 0, 'economy' => 0, 'military' => 0];
        $active = [];
        $tiers = GovernmentCatalog::tiers();
        foreach ($choices as $tier => $choice) {
            $doctrine = $tiers[(int) $tier]['doctrines'][$choice['doctrine']] ?? null;
            if ($doctrine === null) {
                continue;
            }
            $active[(int) $tier] = $choice['doctrine'];
            ++$categories[$doctrine['category']];
            self::mergeEffects($effects, $doctrine['effects']);
        }
        $categoryBonuses = [];
        foreach (GovernmentCatalog::categoryBonuses() as $category => $milestones) {
            foreach ([4, 8] as $milestone) {
                if ($categories[$category] >= $milestone) {
                    $categoryBonuses[$category][$milestone] = $milestones[$milestone];
                    self::mergeEffects($effects, $milestones[$milestone]);
                }
            }
        }

        return [
            'effects'          => $effects,
            'categories'       => $categories,
            'category_bonuses' => $categoryBonuses,
            'active_doctrines' => $active,
        ];
    }

    /**
     * @param array<string, int|float|string|array<string, int>> $into
     * @param array<string, int|float|string|array<string, int>> $add
     */
    private static function mergeEffects(array &$into, array $add): void
    {
        foreach ($add as $key => $value) {
            if (is_numeric($value) && isset($into[$key]) && is_numeric($into[$key])) {
                $into[$key] += $value;
            } else {
                $into[$key] = $value;
            }
        }
    }

    private function table(): string
    {
        $prefix = $this->db->getTablePrefix();
        if (!preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \LogicException('The configured database table prefix is invalid.');
        }

        return '`' . $prefix . 'government_choices`';
    }
}
