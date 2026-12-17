<?php

declare(strict_types=1);

namespace App\Game\Assembly;

use App\Game\Economy\SoftCurrencyAccount;

/**
 * Save, archive, activate and rename blueprints. Extra slots are account-wide
 * and priced at 50 × 2^(n-1) 星徽. Parts are not inventory.
 */
final class BlueprintService
{
    public function __construct(
        private BlueprintStore $store,
        private AssemblyValidator $validator = new AssemblyValidator(),
        private AssemblyCatalog $catalog = new AssemblyCatalog(),
        private AssemblyUnlock $unlock = new AssemblyUnlock(),
        private BlueprintName $names = new BlueprintName(),
        private SoftCurrencyAccount $currency = new SoftCurrencyAccount(),
    ) {
    }

    /**
     * @param array<string, list<string>> $parts
     * @param array{buildings?: array<string, int>, techs?: array<string, int>, silica_unlocked?: bool} $context
     * @return array<string, mixed>
     */
    public function save(
        int $universe,
        int $userId,
        string $hullKey,
        array $parts,
        array $context,
        ?string $name = null,
        ?int $id = null,
        int $now = 0,
    ): array {
        $check = $this->validator->validate($hullKey, $parts, $context, true);
        if (!$check['ok']) {
            return ['ok' => false, 'reason' => 'invalid', 'errors' => $check['errors'], 'blueprint' => null];
        }

        $existing = $id ? $this->store->find($id) : null;
        if ($id && ($existing === null || (int) $existing['user_id'] !== $userId || (int) $existing['universe'] !== $universe)) {
            return ['ok' => false, 'reason' => 'not_found', 'errors' => ['找不到这张蓝图'], 'blueprint' => null];
        }

        if ($name === null || trim($name) === '') {
            $name = $existing['name'] ?? $this->defaultName($universe, $userId, (string) $check['kind']);
        }
        $named = $this->names->validate($name);
        if (!$named['ok']) {
            return ['ok' => false, 'reason' => $named['reason'], 'errors' => ['蓝图名称不合法'], 'blueprint' => null];
        }

        $active = $existing['active'] ?? true;
        if ($existing === null) {
            if (!$this->hasFreeActiveSlot($universe, $userId, (string) $check['kind'])) {
                return ['ok' => false, 'reason' => 'active_full', 'errors' => ['启用中蓝图已达上限，请先归档或购买额外槽'], 'blueprint' => null];
            }
            $active = true;
        }

        $row = [
            'id' => $existing['id'] ?? null,
            'universe' => $universe,
            'user_id' => $userId,
            'kind' => $check['kind'],
            'hull_key' => $hullKey,
            'name' => $named['name'],
            'parts' => $check['parts'],
            'active' => (bool) $active,
            'ap_used' => $check['ap_used'],
            'ap_max' => $check['ap_max'],
            'stats' => $check['stats'],
            'factory' => $check['factory'],
            'cost' => $check['cost'],
            'time_1x' => $check['time_1x'],
            'design_hash' => $check['design_hash'],
            'created_at' => $existing['created_at'] ?? $now,
            'updated_at' => $now,
        ];
        try {
            $saved = $this->store->save($row);
        } catch (\Throwable) {
            return ['ok' => false, 'reason' => 'persist_failed', 'errors' => ['蓝图保存失败，请稍后重试'], 'blueprint' => null];
        }
        if ($existing === null && empty($saved['id'])) {
            return ['ok' => false, 'reason' => 'persist_failed', 'errors' => ['蓝图保存失败，请稍后重试'], 'blueprint' => null];
        }

        return ['ok' => true, 'reason' => '', 'errors' => [], 'blueprint' => $saved, 'first' => $existing === null];
    }

    /**
     * @return array<string, mixed>
     */
    public function archive(int $universe, int $userId, int $id): array
    {
        $row = $this->owned($universe, $userId, $id);
        if ($row === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        $row['active'] = false;
        $this->store->save($row);

        return ['ok' => true, 'reason' => '', 'blueprint' => $row];
    }

    /**
     * @return array<string, mixed>
     */
    public function activate(int $universe, int $userId, int $id): array
    {
        $row = $this->owned($universe, $userId, $id);
        if ($row === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        if (!empty($row['active'])) {
            return ['ok' => true, 'reason' => '', 'blueprint' => $row];
        }
        if (!$this->hasFreeActiveSlot($universe, $userId, (string) $row['kind'])) {
            return ['ok' => false, 'reason' => 'active_full'];
        }
        $row['active'] = true;
        $this->store->save($row);

        return ['ok' => true, 'reason' => '', 'blueprint' => $row];
    }

    /**
     * @return array<string, mixed>
     */
    public function rename(int $universe, int $userId, int $id, string $name): array
    {
        $row = $this->owned($universe, $userId, $id);
        if ($row === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        $named = $this->names->validate($name);
        if (!$named['ok']) {
            return ['ok' => false, 'reason' => $named['reason']];
        }
        $row['name'] = $named['name'];
        $this->store->save($row);

        return ['ok' => true, 'reason' => '', 'blueprint' => $row];
    }

    /**
     * @return array{ok: bool, reason: string, price: int, balance: int, extras: int}
     */
    public function buyExtraSlot(int $universe, int $userId, string $kind, int $balance): array
    {
        if (!in_array($kind, [AssemblyCatalog::KIND_SHIP, AssemblyCatalog::KIND_TURRET], true)) {
            return ['ok' => false, 'reason' => 'bad_kind', 'price' => 0, 'balance' => $balance, 'extras' => 0];
        }
        $have = $this->store->extraSlots($universe, $userId, $kind);
        $price = $this->catalog->extraSlotPrice($have + 1);
        $applied = $this->currency->apply($balance, -$price, SoftCurrencyAccount::REASON_SLOT_UNLOCK);
        if (!$applied['ok']) {
            return ['ok' => false, 'reason' => 'insufficient', 'price' => $price, 'balance' => $balance, 'extras' => $have];
        }
        $this->store->setExtraSlots($universe, $userId, $kind, $have + 1);

        return [
            'ok' => true,
            'reason' => SoftCurrencyAccount::REASON_SLOT_UNLOCK,
            'price' => $price,
            'balance' => $applied['balance'],
            'extras' => $have + 1,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $universe, int $userId, ?string $kind = null, ?bool $active = null): array
    {
        $out = [];
        foreach ($this->store->listForUser($universe, $userId) as $row) {
            if ($kind !== null && ($row['kind'] ?? '') !== $kind) {
                continue;
            }
            if ($active !== null && ((bool) $row['active']) !== $active) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    public function hasAny(int $universe, int $userId): bool
    {
        return $this->listForUser($universe, $userId) !== [];
    }

    public function activeCap(int $universe, int $userId, string $kind): int
    {
        return AssemblyCatalog::FREE_ACTIVE_PER_KIND + $this->store->extraSlots($universe, $userId, $kind);
    }

    public function activeCount(int $universe, int $userId, string $kind): int
    {
        return count($this->listForUser($universe, $userId, $kind, true));
    }

    public function hasFreeActiveSlot(int $universe, int $userId, string $kind): bool
    {
        return $this->activeCount($universe, $userId, $kind) < $this->activeCap($universe, $userId, $kind);
    }

    public function nextExtraPrice(int $universe, int $userId, string $kind): int
    {
        return $this->catalog->extraSlotPrice($this->store->extraSlots($universe, $userId, $kind) + 1);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function owned(int $universe, int $userId, int $id): ?array
    {
        $row = $this->store->find($id);
        if ($row === null || (int) $row['universe'] !== $universe || (int) $row['user_id'] !== $userId) {
            return null;
        }

        return $row;
    }

    private function defaultName(int $universe, int $userId, string $kind): string
    {
        $serial = count($this->listForUser($universe, $userId, $kind)) + 1;

        return $this->catalog->defaultBlueprintName($kind, $serial);
    }
}
