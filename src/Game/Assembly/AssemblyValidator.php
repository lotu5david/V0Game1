<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Validates a loadout against design 4.3: AP cap, required slots, per-slot
 * counts, research slot caps, and unlocks. Parts are design-only and are
 * never deducted as materials.
 */
final class AssemblyValidator
{
    public function __construct(
        private AssemblyCatalog $catalog = new AssemblyCatalog(),
        private AssemblyUnlock $unlock = new AssemblyUnlock(),
    ) {
    }

    /**
     * @param array<string, list<string>> $parts slot => list of part keys
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     * @return array<string, mixed>
     */
    public function validate(string $hullKey, array $parts, array $context, bool $requireSaveTech = true): array
    {
        $errors = [];
        $hull = $this->catalog->hull($hullKey);
        if ($hull === null) {
            return $this->fail(['未知底板'], $hullKey, $parts);
        }

        $kind = (string) $hull['kind'];
        if ($kind === AssemblyCatalog::KIND_SHIP && !$this->unlock->canOpenShipHulls($context)) {
            $errors[] = '需要船坞 1 级才能打开舰船底板';
        }
        if ($kind === AssemblyCatalog::KIND_TURRET && !$this->unlock->canOpenDefensePage($context)) {
            $errors[] = '需要船坞 1 级才能装配炮台';
        }
        $hullUnlock = $this->unlock->hullUnlocked($hullKey, $context);
        if (!$hullUnlock['ok']) {
            $errors[] = '底板未解锁：' . implode('、', $hullUnlock['missing']);
        }
        if ($requireSaveTech && !$this->unlock->canSaveBlueprint($context)) {
            $errors[] = '需要研究装配工学 1 级才能保存蓝图';
        }

        $normalized = $this->normalizeParts($parts);
        if ($kind === AssemblyCatalog::KIND_TURRET && ($normalized[AssemblyCatalog::SLOT_ENGINE] ?? []) !== []) {
            $errors[] = '炮台无引擎槽';
        }

        $techs = $context['techs'] ?? [];
        $counts = [];
        $ap = 0;
        foreach (AssemblyCatalog::SLOTS as $slot) {
            $keys = $normalized[$slot];
            $counts[$slot] = count($keys);
            $max = (int) ($hull['slots'][$slot] ?? 0);
            $cap = $this->catalog->slotCap($slot, $max, $techs);
            if ($counts[$slot] > $max) {
                $errors[] = $this->slotLabel($slot) . '超过底板槽位数';
            } elseif ($counts[$slot] > $cap) {
                $errors[] = $this->slotLabel($slot) . '超过当前研究可装上限';
            }
            foreach ($keys as $partKey) {
                $part = $this->catalog->part($partKey);
                if ($part === null) {
                    $errors[] = '未知部件';
                    continue;
                }
                if ($part['slot'] !== $slot) {
                    $errors[] = ($part['name'] ?? $partKey) . '不能放入' . $this->slotLabel($slot);
                    continue;
                }
                $partUnlock = $this->unlock->partUnlocked($partKey, $context);
                if (!$partUnlock['ok']) {
                    $errors[] = ($part['name'] ?? $partKey) . '未解锁：' . implode('、', $partUnlock['missing']);
                }
                $ap += (int) $part['ap'];
            }
        }

        if ($kind === AssemblyCatalog::KIND_SHIP) {
            if ($counts[AssemblyCatalog::SLOT_HULL] < 1) {
                $errors[] = '舰船至少需要 1 个船体部件';
            }
            if ($counts[AssemblyCatalog::SLOT_ENGINE] < 1) {
                $errors[] = '舰船至少需要 1 个引擎部件';
            }
        } else {
            if ($counts[AssemblyCatalog::SLOT_HULL] < 1) {
                $errors[] = '炮台至少需要 1 个船体部件';
            }
            // 盾墙 has 0 weapon slots (design 4.4) so the general 4.3 weapon requirement is waived.
            if ((int) ($hull['slots'][AssemblyCatalog::SLOT_WEAPON] ?? 0) > 0 && $counts[AssemblyCatalog::SLOT_WEAPON] < 1) {
                $errors[] = '炮台至少需要 1 个武器部件';
            }
        }

        if ($ap > (int) $hull['ap']) {
            $errors[] = '装配值超过底板上限';
        }

        $stats = $this->sumStats($hull, $normalized);
        $cost = $this->sumCost($hull, $normalized);
        $time1x = $this->sumTime($hull, $normalized);
        $factory = $this->catalog->applyFactoryBonus($stats, $techs, $kind);
        $hash = $this->designHash($hullKey, $normalized, $factory);

        return [
            'ok' => $errors === [],
            'errors' => array_values(array_unique($errors)),
            'hull_key' => $hullKey,
            'hull_name' => $hull['name'],
            'kind' => $kind,
            'parts' => $normalized,
            'ap_used' => $ap,
            'ap_max' => (int) $hull['ap'],
            'slot_counts' => $counts,
            'slot_caps' => array_combine(
                AssemblyCatalog::SLOTS,
                array_map(
                    fn (string $slot): int => $this->catalog->slotCap($slot, (int) ($hull['slots'][$slot] ?? 0), $techs),
                    AssemblyCatalog::SLOTS,
                ),
            ),
            'stats' => $stats,
            'factory' => $factory,
            'cost' => $cost,
            'time_1x' => $time1x,
            'design_hash' => $hash,
        ];
    }

    /**
     * @param array<string, list<string>> $parts
     * @return array<string, list<string>>
     */
    public function normalizeParts(array $parts): array
    {
        $out = [];
        foreach (AssemblyCatalog::SLOTS as $slot) {
            $keys = [];
            $raw = $parts[$slot] ?? [];
            if (!is_array($raw)) {
                $raw = [];
            }
            foreach ($raw as $key) {
                $key = (string) $key;
                if ($key !== '') {
                    $keys[] = $key;
                }
            }
            $out[$slot] = $keys;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $hull
     * @param array<string, list<string>> $parts
     * @return array{structure: int, shield: int, attack: int, speed: int, cargo: int}
     */
    public function sumStats(array $hull, array $parts): array
    {
        $stats = [
            'structure' => (int) $hull['structure'],
            'shield' => (int) $hull['shield'],
            'attack' => (int) $hull['attack'],
            'speed' => (int) $hull['speed'],
            'cargo' => (int) $hull['cargo'],
        ];
        foreach (AssemblyCatalog::SLOTS as $slot) {
            foreach ($parts[$slot] ?? [] as $partKey) {
                $part = $this->catalog->part((string) $partKey);
                if ($part === null) {
                    continue;
                }
                foreach ($stats as $k => $_) {
                    $stats[$k] += (int) ($part[$k] ?? 0);
                }
            }
        }
        if (($hull['kind'] ?? '') === AssemblyCatalog::KIND_TURRET) {
            $stats['speed'] = 0;
        }

        return $stats;
    }

    /**
     * @param array<string, mixed> $hull
     * @param array<string, list<string>> $parts
     * @return array{metal: int, crystal: int, deut: int, silica: int}
     */
    public function sumCost(array $hull, array $parts): array
    {
        $cost = $hull['cost'];
        foreach (AssemblyCatalog::SLOTS as $slot) {
            foreach ($parts[$slot] ?? [] as $partKey) {
                $part = $this->catalog->part((string) $partKey);
                if ($part === null) {
                    continue;
                }
                foreach (['metal', 'crystal', 'deut', 'silica'] as $k) {
                    $cost[$k] += (int) ($part['cost'][$k] ?? 0);
                }
            }
        }

        return $cost;
    }

    /**
     * @param array<string, mixed> $hull
     * @param array<string, list<string>> $parts
     */
    public function sumTime(array $hull, array $parts): int
    {
        $time = (int) $hull['time_1x'];
        foreach (AssemblyCatalog::SLOTS as $slot) {
            foreach ($parts[$slot] ?? [] as $partKey) {
                $part = $this->catalog->part((string) $partKey);
                if ($part !== null) {
                    $time += (int) $part['time_1x'];
                }
            }
        }

        return $time;
    }

    /**
     * @param array<string, list<string>> $parts
     * @param array<string, int> $factory
     */
    public function designHash(string $hullKey, array $parts, array $factory): string
    {
        $norm = $this->normalizeParts($parts);
        foreach (AssemblyCatalog::SLOTS as $slot) {
            sort($norm[$slot]);
        }
        $payload = [
            'hull' => $hullKey,
            'parts' => $norm,
            'stats' => [
                'structure' => (int) ($factory['structure'] ?? 0),
                'shield' => (int) ($factory['shield'] ?? 0),
                'attack' => (int) ($factory['attack'] ?? 0),
                'speed' => (int) ($factory['speed'] ?? 0),
                'cargo' => (int) ($factory['cargo'] ?? 0),
            ],
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function slotLabel(string $slot): string
    {
        return match ($slot) {
            AssemblyCatalog::SLOT_HULL => '船体槽',
            AssemblyCatalog::SLOT_WEAPON => '武器槽',
            AssemblyCatalog::SLOT_ARMOR => '装甲槽',
            AssemblyCatalog::SLOT_ENGINE => '引擎槽',
            default => $slot,
        };
    }

    /**
     * @param list<string> $errors
     * @param array<string, list<string>> $parts
     * @return array<string, mixed>
     */
    private function fail(array $errors, string $hullKey, array $parts): array
    {
        return [
            'ok' => false,
            'errors' => $errors,
            'hull_key' => $hullKey,
            'parts' => $this->normalizeParts($parts),
            'ap_used' => 0,
            'ap_max' => 0,
            'stats' => ['structure' => 0, 'shield' => 0, 'attack' => 0, 'speed' => 0, 'cargo' => 0],
            'factory' => ['structure' => 0, 'shield' => 0, 'attack' => 0, 'speed' => 0, 'cargo' => 0],
            'cost' => ['metal' => 0, 'crystal' => 0, 'deut' => 0, 'silica' => 0],
            'time_1x' => 0,
            'design_hash' => '',
        ];
    }
}
