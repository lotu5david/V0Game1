<?php

declare(strict_types=1);

namespace App\Game\Commanders;

final class CommanderAcademyService
{
    private const EXPERIENCE_PER_PERCENT_BOSS_DAMAGE = 10;

    /** @param list<float> $skeletonTierThresholds */
    public function __construct(
        private CommanderStore $store,
        private array $skeletonTierThresholds = [5.0, 8.0, 11.0, 13.5, 15.5],
    ) {
    }

    /** @return array<string, mixed> */
    public function profile(int $userId, int $universeId): array
    {
        return $this->normalize($this->store->load($userId, $universeId));
    }

    /**
     * The prerequisite levels are supplied by the infrastructure/building
     * integration, keeping this module independent of element IDs.
     *
     * @param array{government_center: int, command_center: int, planetary_shipyard: int} $prerequisites
     * @return array{ok: bool, reason: string, level: int, duration: int}
     */
    public function upgradeAcademy(
        int $userId,
        int $universeId,
        int $planetId,
        array $prerequisites,
        CommanderEconomyGateway $economy,
        int $now,
    ): array {
        if (
            $prerequisites['government_center'] < CommanderAcademyRules::REQUIRED_GOVERNMENT_CENTER
            || $prerequisites['command_center'] < CommanderAcademyRules::REQUIRED_COMMAND_CENTER
            || $prerequisites['planetary_shipyard'] < CommanderAcademyRules::REQUIRED_PLANETARY_SHIPYARD
        ) {
            return ['ok' => false, 'reason' => 'prerequisites', 'level' => 0, 'duration' => 0];
        }

        $profile = $this->profile($userId, $universeId);
        $changed = $this->settleAcademies($profile, $now) | $this->settleFallenCommanders($profile, $now);
        $academyIndex = null;
        foreach ($profile['academies'] as $index => $academy) {
            if ((int) $academy['planet_id'] === $planetId) {
                $academyIndex = $index;
                break;
            }
        }
        $level = $academyIndex === null ? 0 : (int) $profile['academies'][$academyIndex]['level'];
        if ($academyIndex !== null && (int) $profile['academies'][$academyIndex]['finishes_at'] > $now) {
            if ($changed) {
                $this->store->save($userId, $universeId, $profile);
            }

            return ['ok' => false, 'reason' => 'build_in_progress', 'level' => $level, 'duration' => 0];
        }
        $cost = CommanderAcademyRules::upgradeCost($level);
        if (!$economy->debitAcademyUpgrade($userId, $planetId, $cost['aslit'], $cost['crlit'], $cost['sem'])) {
            return ['ok' => false, 'reason' => 'insufficient_resources', 'level' => $level, 'duration' => 0];
        }

        $duration = CommanderAcademyRules::upgradeDuration($level);
        if ($academyIndex === null) {
            $profile['academies'][] = [
                'planet_id' => $planetId,
                'level' => 0,
                'pending_level' => 1,
                'finishes_at' => $now + $duration,
            ];
        } else {
            $profile['academies'][$academyIndex]['pending_level'] = $level + 1;
            $profile['academies'][$academyIndex]['finishes_at'] = $now + $duration;
        }
        $this->store->save($userId, $universeId, $profile);

        return [
            'ok' => true,
            'reason' => 'ok',
            'level' => $level + 1,
            'duration' => $duration,
        ];
    }

    /** @return array{ok: bool, reason: string, candidates: list<array<string, mixed>>} */
    public function refreshCandidates(int $userId, int $universeId, int $now): array
    {
        $profile = $this->profile($userId, $universeId);
        $settled = $this->settleAcademies($profile, $now) | $this->settleFallenCommanders($profile, $now);
        if ($settled) {
            $this->store->save($userId, $universeId, $profile);
        }
        if (CommanderAcademyRules::academyRating($profile['academies']) <= 0) {
            return ['ok' => false, 'reason' => 'academy_required', 'candidates' => []];
        }
        if ($profile['last_refresh_at'] > 0 && $now - $profile['last_refresh_at'] < CommanderAcademyRules::REFRESH_INTERVAL) {
            return ['ok' => false, 'reason' => 'refresh_cooldown', 'candidates' => $profile['candidates']];
        }

        $pool = CommanderAcademyRules::recruitPool(CommanderAcademyRules::academyRating($profile['academies']));
        $profile['candidates'] = $this->generateCandidates($pool, $profile['commanders']);
        $profile['last_refresh_at'] = $now;
        $this->store->save($userId, $universeId, $profile);

        return ['ok' => true, 'reason' => 'ok', 'candidates' => $profile['candidates']];
    }

    /** @return array{ok: bool, reason: string, commander?: array<string, mixed>, cost?: int} */
    public function recruit(
        int $userId,
        int $universeId,
        string $candidateId,
        ?CommanderEconomyGateway $economy,
    ): array {
        $profile = $this->profile($userId, $universeId);
        if ($this->activeCommanderCount($profile['commanders']) >= CommanderAcademyRules::MAX_COMMANDERS) {
            return ['ok' => false, 'reason' => 'roster_full'];
        }
        $candidateIndex = null;
        foreach ($profile['candidates'] as $index => $candidate) {
            if (hash_equals((string) $candidate['id'], $candidateId)) {
                $candidateIndex = $index;
                break;
            }
        }
        if ($candidateIndex === null) {
            return ['ok' => false, 'reason' => 'candidate_missing'];
        }
        if ($economy === null) {
            return ['ok' => false, 'reason' => 'geld_integration_required'];
        }

        $candidate = $profile['candidates'][$candidateIndex];
        $level = max(1, (int) ($candidate['level'] ?? 1));
        $cost = CommanderAcademyRules::recruitCost($candidate['stats'], $level);
        if (!$economy->debitGeld($userId, $cost)) {
            return ['ok' => false, 'reason' => 'insufficient_geld', 'cost' => $cost];
        }

        $commander = null;
        if (!empty($candidate['returning_commander_id'])) {
            foreach ($profile['commanders'] as $index => $existing) {
                if ($existing['id'] === $candidate['returning_commander_id'] && $existing['status'] === 'dismissed') {
                    $profile['commanders'][$index]['status'] = 'active';
                    $profile['commanders'][$index]['mission_at'] = 0;
                    $commander = $profile['commanders'][$index];
                    break;
                }
            }
        }
        if ($commander === null) {
            $commander = [
                'id' => self::id(),
                'name' => (string) $candidate['name'],
                'level' => $level,
                'xp' => (int) ($candidate['xp'] ?? 0),
                'stats' => $candidate['stats'],
                'skeleton_tier' => (int) $candidate['skeleton_tier'],
                'skeleton_bonus' => (float) $candidate['skeleton_bonus'],
                'status' => 'active',
                'mission_at' => 0,
                'rest_until' => 0,
                'fallen_until' => 0,
            ];
            $profile['commanders'][] = $commander;
        }
        array_splice($profile['candidates'], $candidateIndex, 1);
        $this->store->save($userId, $universeId, $profile);

        return ['ok' => true, 'reason' => 'ok', 'commander' => $commander, 'cost' => $cost];
    }

    /** @return array{ok: bool, reason: string} */
    public function dismiss(int $userId, int $universeId, string $commanderId): array
    {
        $profile = $this->profile($userId, $universeId);
        foreach ($profile['commanders'] as &$commander) {
            if ($commander['id'] !== $commanderId || $commander['status'] === 'dismissed') {
                continue;
            }
            if ($commander['status'] === 'mission' || (int) $commander['mission_at'] > 0) {
                return ['ok' => false, 'reason' => 'commander_on_mission'];
            }
            $commander['status'] = 'dismissed';
            unset($commander);
            $this->store->save($userId, $universeId, $profile);

            return ['ok' => true, 'reason' => 'ok'];
        }
        unset($commander);

        return ['ok' => false, 'reason' => 'commander_missing'];
    }

    /** Reserve a rested commander before an external boss/flight integration launches. */
    public function bookForMission(int $userId, int $universeId, string $commanderId, int $now): bool
    {
        $profile = $this->profile($userId, $universeId);
        $settled = $this->settleFallenCommanders($profile, $now);
        foreach ($profile['commanders'] as &$commander) {
            if ($commander['id'] !== $commanderId || !$this->isAvailable($commander, $now)) {
                continue;
            }
            $commander['status'] = 'mission';
            $commander['mission_at'] = $now;
            unset($commander);
            $this->store->save($userId, $universeId, $profile);

            return true;
        }
        unset($commander);
        if ($settled) {
            $this->store->save($userId, $universeId, $profile);
        }

        return false;
    }

    /**
     * @return array{ok: bool, reason: string}
     * A lost fleet triggers the 48-hour fall; boss kills rest for six hours,
     * other battles for 24 hours.
     */
    public function finishMission(
        int $userId,
        int $universeId,
        string $commanderId,
        int $now,
        bool $fleetDestroyed,
        bool $bossDefeated,
        int $cloningVatsLevel = 0,
        int $experience = 0,
    ): array {
        $profile = $this->profile($userId, $universeId);
        foreach ($profile['commanders'] as &$commander) {
            if ($commander['id'] !== $commanderId || $commander['status'] !== 'mission') {
                continue;
            }
            $commander['mission_at'] = 0;
            if ($fleetDestroyed) {
                $fallSeconds = (int) round(48 * 3600 * max(0.0, 1 - max(0, $cloningVatsLevel) / 100));
                $commander['status'] = 'fallen';
                $commander['fallen_until'] = $now + $fallSeconds;
            } else {
                $commander['status'] = 'active';
                $commander['rest_until'] = $now + ($bossDefeated ? 6 : 24) * 3600;
            }
            $this->addExperience($commander, max(0, $experience));
            unset($commander);
            $this->store->save($userId, $universeId, $profile);

            return ['ok' => true, 'reason' => 'ok'];
        }
        unset($commander);

        return ['ok' => false, 'reason' => 'commander_not_on_mission'];
    }

    public function awardBossDamageExperience(int $damage, int $maximumHull): int
    {
        return $maximumHull <= 0 ? 0 : max(0, (int) floor($damage / $maximumHull * 100 * self::EXPERIENCE_PER_PERCENT_BOSS_DAMAGE));
    }

    public function awardExcursionExperience(float $flightHours, bool $success, bool $wonRaidBattle): int
    {
        $hours = min(2.0, max(0.0, $flightHours));
        $experience = (int) floor($hours * ($success ? 20 : 8));
        if ($success && $wonRaidBattle) {
            $experience += (int) floor(30 * min(1.0, max(0.0, $flightHours)));
        }

        return $experience;
    }

    /** @return array<string, mixed> */
    public function snapshot(int $userId, int $universeId, int $now): array
    {
        $profile = $this->profile($userId, $universeId);
        if ($this->settleAcademies($profile, $now) | $this->settleFallenCommanders($profile, $now)) {
            $this->store->save($userId, $universeId, $profile);
        }
        $rating = CommanderAcademyRules::academyRating($profile['academies']);
        $profile['academy_rating'] = $rating;
        $profile['recruit_pool'] = CommanderAcademyRules::recruitPool($rating);
        $profile['roster_limit'] = CommanderAcademyRules::MAX_COMMANDERS;
        $profile['roster_count'] = $this->activeCommanderCount($profile['commanders']);
        $profile['refresh_available_at'] = $profile['last_refresh_at'] > 0
            ? $profile['last_refresh_at'] + CommanderAcademyRules::REFRESH_INTERVAL
            : 0;
        foreach ($profile['commanders'] as &$commander) {
            $commander['available'] = $this->isAvailable($commander, $now);
            $commander['effective_stats'] = [];
            $multiplier = CommanderAcademyRules::levelMultiplier((int) $commander['level']);
            foreach ($commander['stats'] as $key => $value) {
                $commander['effective_stats'][$key] = (float) $value * $multiplier;
            }
            $commander['effective_skeleton_bonus'] = (float) $commander['skeleton_bonus'] * $multiplier;
            $commander['xp_for_next_level'] = CommanderAcademyRules::experienceForNextLevel((int) $commander['level']);
        }
        unset($commander);
        foreach ($profile['candidates'] as &$candidate) {
            $candidate['recruit_cost'] = CommanderAcademyRules::recruitCost(
                $candidate['stats'],
                (int) ($candidate['level'] ?? 1),
            );
        }
        unset($candidate);
        foreach ($profile['academies'] as &$academy) {
            $academy['pending_level'] = (int) $academy['pending_level'];
            $academy['finishes_at'] = (int) $academy['finishes_at'];
        }
        unset($academy);

        return $profile;
    }

    /** @param array<string, mixed> $commander */
    private function addExperience(array &$commander, int $experience): void
    {
        if ((int) $commander['level'] >= CommanderAcademyRules::MAX_LEVEL) {
            $commander['xp'] = 0;
            return;
        }
        $xp = max(0, (int) $commander['xp']) + $experience;
        while ((int) $commander['level'] < CommanderAcademyRules::MAX_LEVEL) {
            $needed = CommanderAcademyRules::experienceForNextLevel((int) $commander['level']);
            if ($xp < $needed) {
                break;
            }
            $xp -= $needed;
            ++$commander['level'];
        }
        $commander['xp'] = (int) $commander['level'] === CommanderAcademyRules::MAX_LEVEL ? 0 : $xp;
    }

    /** @param array<string, mixed> $commander */
    private function isAvailable(array $commander, int $now): bool
    {
        return $commander['status'] === 'active'
            && (int) $commander['mission_at'] === 0
            && (int) $commander['rest_until'] <= $now
            && (int) $commander['fallen_until'] <= $now;
    }

    /** @param array<string, mixed> $profile */
    private function settleAcademies(array &$profile, int $now): bool
    {
        $changed = false;
        foreach ($profile['academies'] as &$academy) {
            if ((int) $academy['pending_level'] > 0 && (int) $academy['finishes_at'] <= $now) {
                $academy['level'] = (int) $academy['pending_level'];
                $academy['pending_level'] = 0;
                $academy['finishes_at'] = 0;
                $changed = true;
            }
        }
        unset($academy);

        return $changed;
    }

    /** @param array<string, mixed> $profile */
    private function settleFallenCommanders(array &$profile, int $now): bool
    {
        $changed = false;
        foreach ($profile['commanders'] as &$commander) {
            if ($commander['status'] === 'fallen' && (int) $commander['fallen_until'] <= $now) {
                $commander['status'] = 'active';
                $commander['fallen_until'] = 0;
                $changed = true;
            }
        }
        unset($commander);

        return $changed;
    }

    /** @param list<array<string, mixed>> $commanders */
    private function activeCommanderCount(array $commanders): int
    {
        return count(array_filter($commanders, static fn (array $row): bool => $row['status'] !== 'dismissed'));
    }

    /**
     * @param list<array<string, mixed>> $commanders
     * @return list<array<string, mixed>>
     */
    private function generateCandidates(float $pool, array $commanders): array
    {
        $candidates = [];
        $dismissed = array_values(array_filter($commanders, static fn (array $row): bool => $row['status'] === 'dismissed'));
        $returningId = $dismissed !== [] && random_int(1, 100) <= 5
            ? $dismissed[array_rand($dismissed)]['id']
            : null;
        $highestTier = CommanderAcademyRules::highestDocumentedSkeletonTier($pool, $this->skeletonTierThresholds);
        for ($i = 0; $i < 3; ++$i) {
            if ($i === 0 && $returningId !== null) {
                foreach ($dismissed as $commander) {
                    if ($commander['id'] === $returningId) {
                        $candidates[] = [
                            'id' => self::id(),
                            'name' => (string) $commander['name'],
                            'level' => (int) $commander['level'],
                            'xp' => (int) $commander['xp'],
                            'stats' => $commander['stats'],
                            'skeleton_tier' => (int) $commander['skeleton_tier'],
                            'skeleton_bonus' => (float) $commander['skeleton_bonus'],
                            'returning_commander_id' => $returningId,
                        ];
                        break;
                    }
                }
                continue;
            }
            $weights = [];
            for ($stat = 0; $stat < 4; ++$stat) {
                $weights[] = random_int(1, 10000);
            }
            $weightTotal = array_sum($weights);
            $stats = [];
            foreach (['p_dmg', 'e_dmg', 'hull', 'shield'] as $index => $key) {
                $stats[$key] = round($pool * $weights[$index] / $weightTotal, 4);
            }
            $skeletonBase = $pool * 0.75;
            $candidates[] = [
                'id' => self::id(),
                'name' => 'Commander ' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
                'level' => 1,
                'xp' => 0,
                'stats' => $stats,
                'skeleton_tier' => random_int(0, $highestTier),
                'skeleton_bonus' => round($skeletonBase * (0.5 + random_int(0, 10000) / 10000), 4),
                'returning_commander_id' => null,
            ];
        }

        return $candidates;
    }

    /** @param array<string, mixed> $profile
     * @return array{academies: list<array{planet_id: int, level: int, pending_level: int, finishes_at: int}>, candidates: list<array<string, mixed>>, commanders: list<array<string, mixed>>, last_refresh_at: int}
     */
    private function normalize(array $profile): array
    {
        $academies = array_values(is_array($profile['academies'] ?? null) ? $profile['academies'] : []);
        foreach ($academies as &$academy) {
            $academy = [
                'planet_id' => (int) ($academy['planet_id'] ?? 0),
                'level' => (int) ($academy['level'] ?? 0),
                'pending_level' => (int) ($academy['pending_level'] ?? 0),
                'finishes_at' => (int) ($academy['finishes_at'] ?? 0),
            ];
        }
        unset($academy);

        return [
            'academies' => $academies,
            'candidates' => array_values(is_array($profile['candidates'] ?? null) ? $profile['candidates'] : []),
            'commanders' => array_values(is_array($profile['commanders'] ?? null) ? $profile['commanders'] : []),
            'last_refresh_at' => max(0, (int) ($profile['last_refresh_at'] ?? 0)),
        ];
    }

    private static function id(): string
    {
        return bin2hex(random_bytes(16));
    }
}
