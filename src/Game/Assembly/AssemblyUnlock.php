<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Unlock checks from design 4.2 and 4.5, read from catalog configuration.
 * Planner values later change only the catalog, not this class.
 */
final class AssemblyUnlock
{
    public function __construct(private AssemblyCatalog $catalog = new AssemblyCatalog())
    {
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $planet
     * @param array<string, int|float|string|array<string, int>> $governmentEffects
     * @return array{buildings: array<string, int>, techs: array<string, int>, silica_unlocked: bool}
     */
    public function contextFromUserPlanet(array $user, array $planet, array $governmentEffects = []): array
    {
        $buildings = [];
        foreach (AssemblyCatalog::BUILDING_COLUMNS as $key => $col) {
            $buildings[$key] = $this->readLevel($planet, $col, AssemblyCatalog::BUILDING_IDS[$key]);
        }
        $techs = [];
        foreach (AssemblyCatalog::TECH_COLUMNS as $key => $col) {
            $techs[$key] = $this->readLevel($user, $col, AssemblyCatalog::TECH_IDS[$key]);
        }
        $assemblyLevels = $governmentEffects['assembly_research_levels'] ?? [];
        $techs['matter_compression'] += (int) ($assemblyLevels['matter_compression'] ?? 0);
        $techs['hull_structure'] += (int) ($assemblyLevels['chassis_integrity'] ?? 0);
        $techs['weapon_theory'] += (int) ($assemblyLevels['weapon_research'] ?? 0);
        $lab = $this->readLevel($planet, 'laboratory', defined('RESEARCH_LABORATORY') ? (int) RESEARCH_LABORATORY : 6);
        $warehouse = $this->readLevel($planet, 'metal_store', defined('RESOURCE_WAREHOUSE') ? (int) RESOURCE_WAREHOUSE : 22);
        // Same P0 rule: 科研枢纽 1 + 物质分离 1 + 资源仓库 2.
        $silica = $lab >= 1 && $techs['matter_separation'] >= 1 && $warehouse >= 2;

        return [
            'buildings' => $buildings,
            'techs' => $techs,
            'silica_unlocked' => $silica,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function readLevel(array $row, string $column, int $elementId): int
    {
        $best = 0;
        if ($column !== '' && isset($row[$column])) {
            $best = max($best, (int) $row[$column]);
        }
        if ($elementId > 0 && isset($row[$elementId])) {
            $best = max($best, (int) $row[$elementId]);
        }

        return $best;
    }

    /**
     * @param array<string, mixed> $unlock
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     * @return array{ok: bool, missing: list<string>}
     */
    public function evaluate(array $unlock, array $context): array
    {
        $missing = [];
        foreach ($unlock['buildings'] ?? [] as $key => $need) {
            $have = (int) (($context['buildings'] ?? [])[$key] ?? 0);
            if ($have < (int) $need) {
                $missing[] = (AssemblyCatalog::BUILDING_NAMES[$key] ?? $key) . ' ' . (int) $need;
            }
        }
        foreach ($unlock['techs'] ?? [] as $key => $need) {
            $have = (int) (($context['techs'] ?? [])[$key] ?? 0);
            if ($have < (int) $need) {
                $missing[] = (AssemblyCatalog::TECH_NAMES[$key] ?? $key) . ' ' . (int) $need;
            }
        }
        if (!empty($unlock['silica_unlocked']) && empty($context['silica_unlocked'])) {
            $missing[] = '硅尘已解锁';
        }

        return ['ok' => $missing === [], 'missing' => $missing];
    }

    /**
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     * @return array{ok: bool, missing: list<string>}
     */
    public function hullUnlocked(string $hullKey, array $context): array
    {
        $hull = $this->catalog->hull($hullKey);
        if ($hull === null) {
            return ['ok' => false, 'missing' => ['未知底板']];
        }
        $needYard = [
            'buildings' => [AssemblyCatalog::BUILDING_GROUND_SHIPYARD => 1],
        ];
        $yard = $this->evaluate($needYard, $context);
        if (!$yard['ok']) {
            return $yard;
        }

        return $this->evaluate($hull['unlock'] ?? [], $context);
    }

    /**
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     * @return array{ok: bool, missing: list<string>}
     */
    public function partUnlocked(string $partKey, array $context): array
    {
        $part = $this->catalog->part($partKey);
        if ($part === null) {
            return ['ok' => false, 'missing' => ['未知部件']];
        }

        return $this->evaluate($part['unlock'] ?? [], $context);
    }

    /**
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     */
    public function canOpenShipHulls(array $context): bool
    {
        return ((int) (($context['buildings'] ?? [])[AssemblyCatalog::BUILDING_GROUND_SHIPYARD] ?? 0)) >= 1;
    }

    /**
     * Defense page also requires ground shipyard 1 (design 4.2).
     *
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     */
    public function canOpenDefensePage(array $context): bool
    {
        return $this->canOpenShipHulls($context);
    }

    /**
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     */
    public function canSaveBlueprint(array $context): bool
    {
        return ((int) (($context['techs'] ?? [])['assembly_engineering'] ?? 0)) >= 1;
    }
}
