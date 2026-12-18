<?php

declare(strict_types=1);

// Work copy: new-economy branch. Do not deploy to 117 before cutover. Do not write back to /tmp/v0game-src.

namespace App\Controller\Game;

use App\Game\Assembly\AssemblyCatalog;
use App\Game\Assembly\AssemblyUnlock;
use App\Game\Assembly\BlueprintService;
use App\Game\Assembly\NewEconomyHangar;
use App\Game\Core\UniverseRuleset;
use App\Game\Economy\CommandGoalHooks;
use App\Game\Government\GovernmentService;
use App\Routing\GameRoute;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assembly page: pick a hull, fill four slots, validate, and save a blueprint.
 * Classic universes are redirected away.
 */
class AssemblyController extends AbstractGameController
{
    private const TABS = ['active', 'ship', 'turret', 'archive'];

    #[GameRoute('game', 'game/assembly', 'assembly')]
    public function show(): Response
    {
        $universe = (int) $this->state->USER['universe'];
        if (!UniverseRuleset::for($universe)->hasNewEconomy()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $service = $this->service();
        $context = $this->context();
        $unlock = new AssemblyUnlock();
        $catalog = new AssemblyCatalog();

        $tab = $this->resolveTab();
        $kind = $tab === 'turret' ? AssemblyCatalog::KIND_TURRET : AssemblyCatalog::KIND_SHIP;
        if ($tab === 'active' || $tab === 'archive') {
            $kindHint = (string) ($this->state->requestQuery['kind'] ?? '');
            if (in_array($kindHint, [AssemblyCatalog::KIND_SHIP, AssemblyCatalog::KIND_TURRET], true)) {
                $kind = $kindHint;
            }
        }

        $hulls = [];
        foreach ($catalog->hulls() as $key => $hull) {
            if ($hull['kind'] !== $kind) {
                continue;
            }
            $check = $unlock->hullUnlocked($key, $context);
            $hulls[] = $hull + ['unlocked' => $check['ok'], 'missing' => $check['missing']];
        }
        $parts = [];
        $partsBySlot = [
            AssemblyCatalog::SLOT_HULL => [],
            AssemblyCatalog::SLOT_WEAPON => [],
            AssemblyCatalog::SLOT_ARMOR => [],
            AssemblyCatalog::SLOT_ENGINE => [],
        ];
        foreach ($catalog->parts() as $key => $part) {
            $check = $unlock->partUnlocked($key, $context);
            $row = $part + ['unlocked' => $check['ok'], 'missing' => $check['missing']];
            $parts[] = $row;
            $slot = (string) ($part['slot'] ?? '');
            if (isset($partsBySlot[$slot])) {
                $partsBySlot[$slot][] = $row;
            }
        }

        $userId = (int) $this->state->USER['id'];
        $allBlueprints = $service->listForUser($universe, $userId);
        $activeBlueprints = [];
        $archivedBlueprints = [];
        foreach ($allBlueprints as $bp) {
            if (!empty($bp['active'])) {
                $activeBlueprints[] = $bp;
            } else {
                $archivedBlueprints[] = $bp;
            }
        }

        $techs = $context['techs'] ?? [];
        $defaultHullKey = '';
        foreach ($hulls as $hull) {
            if (!empty($hull['unlocked'])) {
                $defaultHullKey = (string) $hull['key'];
                break;
            }
        }
        if ($defaultHullKey === '' && $hulls !== []) {
            $defaultHullKey = (string) $hulls[0]['key'];
        }

        $nextShipSerial = count($service->listForUser($universe, $userId, AssemblyCatalog::KIND_SHIP)) + 1;
        $nextTurretSerial = count($service->listForUser($universe, $userId, AssemblyCatalog::KIND_TURRET)) + 1;

        return $this->render('game/page.assembly.default.html.twig', [
            'tab' => $tab,
            'kind' => $kind,
            'hulls' => $hulls,
            'parts' => $parts,
            'parts_by_slot' => $partsBySlot,
            'blueprints' => $allBlueprints,
            'active_blueprints' => $activeBlueprints,
            'archived_blueprints' => $archivedBlueprints,
            'active_ship' => $service->activeCount($universe, $userId, AssemblyCatalog::KIND_SHIP),
            'cap_ship' => $service->activeCap($universe, $userId, AssemblyCatalog::KIND_SHIP),
            'active_turret' => $service->activeCount($universe, $userId, AssemblyCatalog::KIND_TURRET),
            'cap_turret' => $service->activeCap($universe, $userId, AssemblyCatalog::KIND_TURRET),
            'next_ship_price' => $service->nextExtraPrice($universe, $userId, AssemblyCatalog::KIND_SHIP),
            'next_turret_price' => $service->nextExtraPrice($universe, $userId, AssemblyCatalog::KIND_TURRET),
            'can_open_ships' => $unlock->canOpenShipHulls($context),
            'can_save' => $unlock->canSaveBlueprint($context),
            'soft' => UniverseRuleset::for($universe)->softCurrencyPlayerName(),
            'balance' => (int) ($this->state->USER['soft_currency'] ?? 0),
            'flash' => $this->state->requestQuery['msg'] ?? '',
            'default_hull_key' => $defaultHullKey,
            'techs' => $techs,
            'next_name' => $catalog->defaultBlueprintName($kind, $kind === AssemblyCatalog::KIND_TURRET ? $nextTurretSerial : $nextShipSerial),
            'next_name_ship' => $catalog->defaultBlueprintName(AssemblyCatalog::KIND_SHIP, $nextShipSerial),
            'next_name_turret' => $catalog->defaultBlueprintName(AssemblyCatalog::KIND_TURRET, $nextTurretSerial),
            'catalog_payload' => [
                'kind' => $kind,
                'hulls' => $hulls,
                'parts' => $parts,
                'techs' => $techs,
                'factory_per_level' => AssemblyCatalog::FACTORY_PER_LEVEL,
                'factory_level_cap' => AssemblyCatalog::FACTORY_LEVEL_CAP,
                'factory_tech' => AssemblyCatalog::FACTORY_TECH,
                'slot_tech' => AssemblyCatalog::SLOT_TECH,
                'slot_cap_levels' => AssemblyCatalog::SLOT_CAP_LEVELS,
                'slot_cap_base' => AssemblyCatalog::SLOT_CAP_BASE,
                'slot_tech_names' => array_map(
                    static fn (string $techKey): string => AssemblyCatalog::TECH_NAMES[$techKey] ?? '',
                    AssemblyCatalog::SLOT_TECH,
                ),
            ],
            'copy' => [
                'title' => '装配',
                'caption' => '组件选项来自实时装配目录。',
                'intro_ship' => '每个系统选择底板与部件。未研究的技术仅供预览，研究后才会解锁。',
                'intro_turret' => '每个系统选择底板与部件。炮台无引擎槽。未研究的技术仅供预览，研究后才会解锁。',
                'active_sub' => '可供船坞和防御使用的蓝图。',
                'archive_sub' => '已停用的设计会保留记录，且不占用装配槽位。',
                'need_yard' => '需要船坞 1 级才能打开舰船底板。',
                'need_tech' => '需要研究装配工学 1 级才能保存蓝图。',
                'empty_active' => '没有启用中的蓝图。',
                'empty_archive' => '没有已归档的蓝图。',
            ],
        ]);
    }

    #[GameRoute('game', 'game/assembly/save', 'assembly', 'save', ['POST'])]
    public function save(): Response
    {
        return $this->run(function (BlueprintService $service, int $universe, int $userId): array {
            $parts = [
                AssemblyCatalog::SLOT_HULL => $this->partList('hull'),
                AssemblyCatalog::SLOT_WEAPON => $this->partList('weapon'),
                AssemblyCatalog::SLOT_ARMOR => $this->partList('armor'),
                AssemblyCatalog::SLOT_ENGINE => $this->partList('engine'),
            ];
            $id = (int) ($this->state->requestPost['id'] ?? 0);
            $result = $service->save(
                $universe,
                $userId,
                (string) ($this->state->requestPost['hull_key'] ?? ''),
                $parts,
                $this->context(),
                (string) ($this->state->requestPost['name'] ?? ''),
                $id > 0 ? $id : null,
                (int) $this->state->runtime->timestamp,
            );
            if ($result['ok'] && !empty($result['first'])) {
                // first_blueprint milestone is detected from has_blueprint on claim
            }

            return $result;
        }, 'editor', 'save');
    }

    #[GameRoute('game', 'game/assembly/archive', 'assembly', 'archive', ['POST'])]
    public function archive(): Response
    {
        return $this->run(function (BlueprintService $service, int $universe, int $userId): array {
            return $service->archive($universe, $userId, (int) ($this->state->requestPost['id'] ?? 0));
        }, 'active', 'archive');
    }

    #[GameRoute('game', 'game/assembly/activate', 'assembly', 'activate', ['POST'])]
    public function activate(): Response
    {
        return $this->run(function (BlueprintService $service, int $universe, int $userId): array {
            return $service->activate($universe, $userId, (int) ($this->state->requestPost['id'] ?? 0));
        }, 'archive', 'activate');
    }

    #[GameRoute('game', 'game/assembly/rename', 'assembly', 'rename', ['POST'])]
    public function rename(): Response
    {
        return $this->run(function (BlueprintService $service, int $universe, int $userId): array {
            return $service->rename(
                $universe,
                $userId,
                (int) ($this->state->requestPost['id'] ?? 0),
                (string) ($this->state->requestPost['name'] ?? ''),
            );
        }, 'active', 'rename');
    }

    #[GameRoute('game', 'game/assembly/buy-slot', 'assembly', 'buySlot', ['POST'])]
    public function buySlot(): Response
    {
        return $this->run(function (BlueprintService $service, int $universe, int $userId): array {
            $kind = (string) ($this->state->requestPost['kind'] ?? AssemblyCatalog::KIND_SHIP);
            $balance = (int) ($this->state->USER['soft_currency'] ?? 0);
            $result = $service->buyExtraSlot($universe, $userId, $kind, $balance);
            if ($result['ok']) {
                $this->state->USER['soft_currency'] = $result['balance'];
                NewEconomyHangar::applySlotDebit(
                    $this->db,
                    $userId,
                    $result['balance'],
                    -$result['price'],
                    (int) $this->state->runtime->timestamp,
                );
            }

            return $result;
        }, 'active', 'buy_slot');
    }

    /**
     * @param callable(BlueprintService, int, int): array<string, mixed> $fn
     */
    private function run(callable $fn, string $fallbackTab = 'active', string $action = 'save'): Response
    {
        $universe = (int) $this->state->USER['universe'];
        if (!UniverseRuleset::for($universe)->hasNewEconomy()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $result = $fn($this->service(), $universe, (int) $this->state->USER['id']);
        if (!empty($result['ok'])) {
            $msg = 'ok:' . $action;
        } else {
            $msg = 'error:' . ($result['reason'] ?? 'invalid');
            if (!empty($result['errors'])) {
                $msg .= ':' . implode(',', $result['errors']);
            }
        }

        $kind = (string) ($this->state->requestPost['kind'] ?? 'ship');
        if (!in_array($kind, [AssemblyCatalog::KIND_SHIP, AssemblyCatalog::KIND_TURRET], true)) {
            $kind = AssemblyCatalog::KIND_SHIP;
        }
        $tab = (string) ($this->state->requestPost['tab'] ?? $fallbackTab);
        if ($tab === 'editor') {
            $tab = $kind === AssemblyCatalog::KIND_TURRET ? 'turret' : 'ship';
        }
        if (!in_array($tab, self::TABS, true)) {
            $tab = $fallbackTab === 'editor' ? ($kind === AssemblyCatalog::KIND_TURRET ? 'turret' : 'ship') : 'active';
        }

        return $this->redirectToRoute('game_assembly_show', [
            'msg' => $msg,
            'kind' => $kind,
            'tab' => $tab,
        ]);
    }

    private function resolveTab(): string
    {
        $get = is_array($this->state->requestQuery) ? $this->state->requestQuery : [];
        $tab = (string) ($get['tab'] ?? '');
        if (in_array($tab, self::TABS, true)) {
            return $tab;
        }

        if (array_key_exists('kind', $get)) {
            $kind = (string) ($get['kind'] ?? AssemblyCatalog::KIND_SHIP);

            return $kind === AssemblyCatalog::KIND_TURRET ? 'turret' : 'ship';
        }

        return 'active';
    }

    /**
     * @return list<string>
     */
    private function partList(string $slot): array
    {
        $raw = $this->state->requestPost[$slot] ?? [];
        if (is_string($raw)) {
            $raw = $raw === '' ? [] : (preg_split('/[,\s]+/', $raw) ?: []);
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $key) {
            $key = (string) $key;
            if ($key !== '') {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * @return array{buildings: array<string, int>, techs: array<string, int>, silica_unlocked: bool}
     */
    private function context(): array
    {
        $effects = GovernmentService::effectsForUser($this->db, (int) $this->state->USER['id']);

        return (new AssemblyUnlock())->contextFromUserPlanet($this->state->USER, $this->state->PLANET, $effects);
    }

    private function service(): BlueprintService
    {
        $service = NewEconomyHangar::assembly($this->db, (int) $this->state->USER['universe']);
        if ($service === null) {
            throw new \RuntimeException('assembly requires the new-economy path');
        }

        return $service;
    }
}
