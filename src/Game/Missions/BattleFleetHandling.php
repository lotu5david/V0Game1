<?php

// Work copy: new-economy branch. Do not deploy to 117 before cutover. Do not write back to /tmp/v0game-src.

/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

namespace App\Game\Missions;

use App\Game\Enum\Mission;
use App\Game\BattleEngine\BattleFleet;
use App\Game\Assembly\BlueprintCombatBridge;
use App\Game\Assembly\BlueprintCombatMapper;
use App\Game\Assembly\DatabaseUnitInventory;
use App\Game\Core\UniverseRuleset;
use App\Game\Government\GovernmentService;
use OutOfRangeException;

/**
 * Fleet side of a fight for AbstractBattleMission: collecting the attacking (ACS) and defending fleets and writing the
 * losses back to fleets and planet. Uses the mission's _fleet, db, state and the properties of AbstractBattleMission.
 */
trait BattleFleetHandling
{
    private int $blueprintNextTempId = BlueprintCombatMapper::TEMP_ID_BASE;

    private ?BlueprintCombatBridge $blueprintCombat = null;

    /**
     * Collects the fleets of the fight: the attacking fleets (the whole ACS group, deleting the group), the fleets holding at the
     * target that arrived before, and the planet's own ships and defense as fleet 0; and the current fleet state of every
     * involved player (for the rebuild protection).
     *
     * @param array<string, mixed> $targetUser   owner of the target
     * @param array<string, mixed> $targetPlanet target planet row
     */
    protected function collectParticipants(array $targetUser, array $targetPlanet): BattleSetup
    {
        $targetUser['government_effects'] = GovernmentService::effectsForUser($this->db, (int) $targetUser['id']);
        $userAttack = [];
        $userDefend = [];

        [$incomingFleets, $attacker_id] = $this->loadIncomingFleets();

        $currentTotalFleetState = [];
        $fleetAttack = $this->battleFleetsOf($incomingFleets, $userAttack, $currentTotalFleetState);
        $firstFleet = reset($incomingFleets);
        $mainAttacker = $firstFleet === false ? null : $firstFleet['owner'];

        $fleetDefend = $this->battleFleetsOf($this->loadHoldingFleets($attacker_id), $userDefend, $currentTotalFleetState);

        $userDefend[$targetUser['id']] = $targetUser['username'];
        if (!isset($currentTotalFleetState[$targetUser['id']])) {
            $currentTotalFleetState[$targetUser['id']] = $this->fleetFunctions()->calculateCurrentTotalFleetState($targetUser['id']);
        }
        $planetUnits = $this->planetBattleUnits($targetPlanet);
        $planetOverrides = [];
        if ($this->usesNewEconomyCombat($targetUser)) {
            $mapped = $this->blueprintCombat()->mapPlanet((int) $targetPlanet['id'], $this->blueprintNextTempId);
            $this->blueprintNextTempId = $mapped['next_id'];
            $planetUnits = $mapped['units'];
            $planetOverrides = $mapped['table'];
        }
        $fleetDefend[0] = new BattleFleet(
            0,
            $targetUser,
            $planetUnits,
            [
                'start_galaxy'    => $targetPlanet['galaxy'],
                'start_system'    => $targetPlanet['system'],
                'start_planet'    => $targetPlanet['planet'],
                'start_type'      => $targetPlanet['planet_type'],
            ],
            $currentTotalFleetState[$targetUser['id']],
        );
        $fleetDefend[0]->statOverrides = $planetOverrides;

        $setup = new BattleSetup();
        $setup->fleetAttack = $fleetAttack;
        $setup->fleetDefend = $fleetDefend;
        $setup->userAttack = $userAttack;
        $setup->userDefend = $userDefend;
        $setup->currentTotalFleetState = $currentTotalFleetState;
        $setup->mainAttacker = $mainAttacker;

        return $setup;
    }

    /**
     * The attacking fleet rows: the whole ACS group (the group is deleted, its fleets row-locked or ordered by id, see
     * $acsFleetsLocked), or just this fleet.
     *
     * @return array{0: array<int|string, array<string, mixed>>, 1: int|string} fleet rows by fleet id, and the id of the
     *         lead fleet (first of the group when acsLeadIsFirstFleet, otherwise this fleet)
     */
    private function loadIncomingFleets(): array
    {
        $db = $this->db;
        $incomingFleets = [];

        if ($this->_fleet['group'] != 0) {
            $sql = "DELETE FROM %%AKS%% WHERE `id` = :acsId;";
            $db->delete($sql, [
                ':acsId'    => $this->_fleet['group'],
            ]);

            $acsQuery = $db->qb()
                ->select('*')
                ->from($db->table('FLEETS'))
                ->where('`group` = :acsId')
                ->setParameter('acsId', $this->_fleet['group']);
            if ($this->acsFleetsLocked) {
                $acsQuery->forUpdate();
            } else {
                $acsQuery->orderBy('`id`', 'ASC');
            }
            $incomingFleetsResult = $db->fetchAll($acsQuery);

            foreach ($incomingFleetsResult as $incomingFleetRow) {
                $incomingFleets[$incomingFleetRow['id']] = $incomingFleetRow;
            }

            $attacker_id = $this->acsLeadIsFirstFleet ? $incomingFleetsResult[0]['id'] : $this->_fleet['id'];
        } else {
            $incomingFleets = [$this->_fleet['id'] => $this->_fleet];
            $attacker_id = $this->_fleet['id'];
        }

        return [$incomingFleets, $attacker_id];
    }

    /**
     * Fleets holding at the target that arrived before the attack (earlier arrival time, or the same time and a lower
     * fleet id than the lead attacker); row-locked.
     *
     * @return list<array<string, mixed>> fleet rows
     */
    private function loadHoldingFleets(int|string $attackerId): array
    {
        $sql = "SELECT * FROM %%FLEETS%%
            WHERE `mission` = :mission
            AND `end_id` = :fleetEndId
            AND (`arrival_time` < :timeStamp OR (`arrival_time` = :timeStamp AND `id` < :acsFleetId))
            AND `stay_time` >= :timeStamp FOR UPDATE;";

        return $this->db->select($sql, [
            ':mission'      => Mission::Hold->value,
            ':fleetEndId'   => $this->_fleet['end_id'],
            ':timeStamp'    => $this->_fleet['arrival_time'],
            ':acsFleetId'   => $attackerId,
        ]);
    }

    /**
     * Turns fleet rows into battle fleets (with the owner's user row) and registers every owner: his name in $users and
     * his current total fleet state (for the rebuild protection) once in $currentTotalFleetState.
     *
     * @param iterable<array<string, mixed>> $fleetRows
     * @param array<int|string, string> $users out: user id => username
     * @param array<int|string, mixed> $currentTotalFleetState out: owner id => state
     * @return array<int|string, BattleFleet> by fleet id
     */
    private function battleFleetsOf(iterable $fleetRows, array &$users, array &$currentTotalFleetState): array
    {
        $fleets = [];
        foreach ($fleetRows as $fleetDetail) {
            $fleetID = $fleetDetail['id'];

            $sql = "SELECT * FROM %%USERS%% WHERE `id` = :userId;";
            $player = $this->db->selectSingle($sql, [
                ':userId'   => $fleetDetail['owner'],
            ]);
            if (!empty($player)) {
                $player['government_effects'] = GovernmentService::effectsForUser($this->db, (int) $player['id']);
            }

            $units = $this->fleetFunctions()->unserialize($fleetDetail['ships']);
            $overrides = [];
            if ($this->usesNewEconomyCombat($player)) {
                $mapped = $this->blueprintCombat()->mapFleet((int) $fleetID, $this->blueprintNextTempId);
                $this->blueprintNextTempId = $mapped['next_id'];
                $units = $mapped['units'];
                $overrides = $mapped['table'];
            }
            $fleets[$fleetID] = new BattleFleet(
                $fleetID,
                $player,
                $units,
                $fleetDetail,
            );
            $fleets[$fleetID]->statOverrides = $overrides;

            if (!isset($currentTotalFleetState[$fleetDetail['owner']])) {
                $currentTotalFleetState[$fleetDetail['owner']] = $this->fleetFunctions()->calculateCurrentTotalFleetState($fleetDetail['owner']);
            }

            $users[$player['id']] = $player['username'];
        }

        return $fleets;
    }

    /**
     * The ships and defense standing on the planet (non-empty types only): the planet's own side of the fight, as the
     * units of fleet 0.
     *
     * @param array<string, mixed> $targetPlanet planet row
     * @return array<int, int|float|string> element id => amount
     */
    private function planetBattleUnits(array $targetPlanet): array
    {
        $e = $this->elements();
        $planetUnits = [];
        foreach (array_merge($e->ids('fleet'), $e->ids('defense')) as $elementID) {
            if (empty($targetPlanet[$e->column($elementID)])) {
                continue;
            }

            $planetUnits[$elementID] = $targetPlanet[$e->column($elementID)];
        }

        return $planetUnits;
    }

    /**
     * Writes the fight result to the fleets: surviving ships are saved (fleet and log), fleets without ships are deleted and
     * logged as destroyed, the planet's ships and defense are set to what survived. Destroyed fleets are removed from the setup.
     */
    protected function applyLosses(BattleSetup $setup, string $reportID): void
    {
        if ($this->usesNewEconomyCombat()) {
            $this->applyNewEconomyLosses($setup, $reportID);

            return;
        }

        $e = $this->elements();

        foreach ($setup->fleetAttack as $fleetID => $fleet) {
            if ($this->saveFleetSurvivors($fleetID, $fleet, $reportID)) {
                unset($setup->fleetAttack[$fleetID]);
            }
        }

        foreach ($setup->fleetDefend as $fleetID => $fleet) {
            if ($fleetID != 0) {
                // Stay fleet
                if ($this->saveFleetSurvivors($fleetID, $fleet, $reportID)) {
                    unset($setup->fleetDefend[$fleetID]);
                }
            } else {
                // Planet fleet: the surviving ships and defense (the resource names are fixed game data)
                $survivorColumns = [];
                foreach ($fleet->units as $elementID => $amount) {
                    $survivorColumns[$e->column($elementID)] = $amount;
                }
                $this->db->updateRows('PLANETS', $survivorColumns, ['id' => $this->_fleet['end_id']]);
            }
        }
    }

    /** Kills or deletes a fleet without survivors and marks its log entry destroyed with the report id. */
    private function destroyFleet(int|string $fleetID, string $reportID): void
    {
        $db = $this->db;
        if ($this->_fleet['id'] == $fleetID) {
            $this->KillFleet();
        } else {
            $sql = 'DELETE %%FLEETS%%, %%FLEETS_EVENT%%
                FROM %%FLEETS%%
                INNER JOIN %%FLEETS_EVENT%% ON `fleetID` = `id`
                WHERE `id` = :fleetId;';

            $db->delete($sql, [
                ':fleetId'  => $fleetID,
            ]);
        }

        $sql = 'UPDATE %%LOG_FLEETS%% SET `report_id` = :reportId, `status` = :fleetState WHERE `id` = :fleetId;';
        $db->update($sql, [
            ':reportId'     => $reportID,
            ':fleetId'      => $fleetID,
            ':fleetState'   => FLEET_DESTROYED,
        ]);
    }

    /**
     * Writes the survivors of one fleet: without ships the fleet is killed (the current fleet) or deleted with its event
     * and its log entry is marked destroyed with the report id; otherwise the remaining ships are saved to the fleet and
     * its log together with the report id.
     *
     * @param int|string $fleetID fleet id
     * @return bool true when the fleet was destroyed (the caller removes it from the setup)
     * @throws OutOfRangeException on a negative ship count
     */
    private function saveFleetSurvivors(int|string $fleetID, BattleFleet $fleet, string $reportID): bool
    {
        if ($this->usesNewEconomyCombat()) {
            return $this->saveNewEconomyFleetSurvivors((int) $fleetID, $reportID);
        }

        $db = $this->db;
        $fleetArray = '';
        $totalCount = 0;

        $survivors = array_filter($fleet->units);
        foreach ($survivors as $elementID => $amount) {
            $fleetArray .= $elementID . ',' . floatToString($amount) . ';';
            $totalCount += $amount;
        }

        if ($totalCount == 0) {
            $this->destroyFleet($fleetID, $reportID);

            return true;
        }

        if ($totalCount > 0) {
            $sql = "UPDATE %%FLEETS%% f, %%LOG_FLEETS%% l SET
                f.`ships` = :fleetData,
                f.`ship_amount` = :fleetCount,
                l.`ships` = :fleetData,
                l.`ship_amount` = :fleetCount,
                l.`report_id` = :reportId
                WHERE f.`id` = :fleetId AND l.`id` = :fleetId;";

            $db->update($sql, [
                ':fleetData'    => substr($fleetArray, 0, -1),
                ':fleetCount'   => $totalCount,
                ':fleetId'      => $fleetID,
                ':reportId'     => $reportID,
            ]);

            return false;
        }

        throw new OutOfRangeException("Negative Fleet amount ....");
    }
    private function usesNewEconomyCombat(?array $user = null): bool
    {
        $universe = (int) ($user['universe'] ?? $this->_fleet['universe'] ?? 0);

        return UniverseRuleset::for($universe)->hasNewEconomy();
    }

    private function blueprintCombat(): BlueprintCombatBridge
    {
        return $this->blueprintCombat ??= new BlueprintCombatBridge(new DatabaseUnitInventory($this->db));
    }

    /**
     * Test hook: inject an in-memory inventory so losses can be split without a live DB.
     */
    public function setBlueprintCombatBridge(BlueprintCombatBridge $bridge): void
    {
        $this->blueprintCombat = $bridge;
    }

    /**
     * Deletes lost instance rows and updates fleet ship counts. Does not write
     * temporary ids onto planet element columns. Survivors stay one row each.
     */
    private function applyNewEconomyLosses(BattleSetup $setup, string $reportID): void
    {
        $bridge = $this->blueprintCombat();
        $planetId = (int) ($this->_fleet['end_id'] ?? 0);

        foreach ($setup->fleetAttack as $fleetID => $fleet) {
            $bridge->applyLosses($fleet);
            if ($this->saveFleetSurvivors($fleetID, $fleet, $reportID)) {
                unset($setup->fleetAttack[$fleetID]);
            }
        }

        foreach ($setup->fleetDefend as $fleetID => $fleet) {
            $applied = $bridge->applyLosses($fleet);
            if ($fleetID != 0) {
                if ($this->saveFleetSurvivors($fleetID, $fleet, $reportID)) {
                    unset($setup->fleetDefend[$fleetID]);
                }
                continue;
            }
            $lostTurrets = (int) ($applied['turrets_lost'] ?? 0);
            if ($lostTurrets > 0 && $planetId > 0) {
                $this->db->update(
                    'UPDATE %%PLANETS%% SET `field_current` = GREATEST(0, `field_current` - :lost) WHERE `id` = :id;',
                    [
                        ':lost' => $lostTurrets,
                        ':id' => $planetId,
                    ],
                );
            }
        }
    }
    /**
     * Persist ship_amount from remaining ship_units. The ships string is left empty
     * so temporary combat ids never become a player-visible or landing payload.
     */
    private function saveNewEconomyFleetSurvivors(int $fleetID, string $reportID): bool
    {
        $db = $this->db;
        $totalCount = count($this->blueprintCombat()->inventory()->listInFleet($fleetID));
        if ($totalCount == 0) {
            $this->destroyFleet($fleetID, $reportID);

            return true;
        }

        $sql = "UPDATE %%FLEETS%% f, %%LOG_FLEETS%% l SET
            f.`ships` = :fleetData,
            f.`ship_amount` = :fleetCount,
            l.`ships` = :fleetData,
            l.`ship_amount` = :fleetCount,
            l.`report_id` = :reportId
            WHERE f.`id` = :fleetId AND l.`id` = :fleetId;";
        $db->update($sql, [
            ':fleetData' => '',
            ':fleetCount' => $totalCount,
            ':fleetId' => $fleetID,
            ':reportId' => $reportID,
        ]);

        return false;
    }
}
