<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

use App\Game\Core\UniverseRuleset;

/**
 * Facade for settings UI / hooks: miner + vacation + markers + loot + fleet gates.
 */
final class PlayModeService
{
    public function __construct(
        private PlayModeStore $store,
        private MinerModeService $miner,
        private VacationPlayModeService $vacation,
        private PlayModeFleetGate $fleet = new PlayModeFleetGate(),
        private PlayModeMarkers $markers = new PlayModeMarkers(),
        private ProductionGoalGate $goals = new ProductionGoalGate(),
    ) {}

    public static function withArrayStore(?ArrayPlayModeStore $store = null): self
    {
        $store ??= new ArrayPlayModeStore();
        $miner = new MinerModeService($store);

        return new self($store, $miner, new VacationPlayModeService($store, $miner));
    }

    public function store(): PlayModeStore
    {
        return $this->store;
    }

    public function get(int $userId): AccountPlayMode
    {
        return $this->store->load($userId);
    }

    public function enableMiner(int $userId, int $now): array
    {
        return $this->miner->enable($userId, $now);
    }

    public function disableMiner(int $userId, int $now): array
    {
        return $this->miner->disable($userId, $now);
    }

    public function enterVacation(int $userId, int $now, bool $allFleetsDocked, bool $noIncomingAttacks): array
    {
        return $this->vacation->enter($userId, $now, $allFleetsDocked, $noIncomingAttacks);
    }

    public function leaveVacation(int $userId, int $now): array
    {
        return $this->vacation->leave($userId, $now);
    }

    public function minerBonus(int $userId): float
    {
        return $this->miner->minerBonus($this->get($userId));
    }

    public function lootTakeFactor(int $defenderUserId): float
    {
        $mode = $this->get($defenderUserId);

        return LootTakeFactor::forDefender($mode->minerEnabled && !$mode->vacationEnabled);
    }

    public function fleetGate(): PlayModeFleetGate
    {
        return $this->fleet;
    }

    public function markers(): PlayModeMarkers
    {
        return $this->markers;
    }

    public function productionGoalGate(): ProductionGoalGate
    {
        return $this->goals;
    }

    public function classicMirror(int $userId): array
    {
        return $this->vacation->classicMirror($this->get($userId));
    }

    public function rulesetAllows(int $universe): bool
    {
        return UniverseRuleset::for($universe)->hasPlayModeV2();
    }
}
