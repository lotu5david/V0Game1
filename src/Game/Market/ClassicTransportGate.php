<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Gate for classic Transport missions to another player (design 6.4 / 6.1).
 * Own-planet transports skip the peer volume and email write gate for volume;
 * email gate still applies when shipping to others.
 */
final class ClassicTransportGate
{
    public function __construct(
        private MarketStore $store,
        private PeerVolumeLimit $volume = new PeerVolumeLimit(),
        private EmailVerificationGate $gate = new EmailVerificationGate(),
    ) {}

    /**
     * @param array<string, int> $cargo keys metal/crystal/deut/silica amounts
     * @return array{ok: bool, equivalent?: float, reason?: string}
     */
    public function assertOutgoingToOther(
        int $fromUserId,
        int $toUserId,
        ?string $fromVerifiedAt,
        array $cargo,
        float $prod24From,
        float $prod24To,
        \DateTimeImmutable $now,
    ): array {
        if ($fromUserId === $toUserId) {
            return ['ok' => true, 'equivalent' => 0.0];
        }
        $w = $this->gate->assertCanWrite($fromVerifiedAt);
        if (!$w['ok']) {
            return $w;
        }
        $eq = 0.0;
        foreach ($cargo as $res => $qty) {
            if ((int) $qty < 1) {
                continue;
            }
            $key = $res === 'deuterium' ? MarketAsset::DEUT : (string) $res;
            if (!MarketAsset::isTradable($key) || $key === MarketAsset::SOFT) {
                // soft currency cannot be fleet-carried; ignore / reject energy
                if ($key === MarketAsset::SOFT || MarketAsset::isEnergy($key)) {
                    return ['ok' => false, 'reason' => 'illegal_cargo'];
                }
                continue;
            }
            $eq += MarketEquivalence::amount($key, (int) $qty);
        }
        if ($eq <= 0) {
            return ['ok' => false, 'reason' => 'no_cargo'];
        }
        $used = $this->store->getPairUsed($fromUserId, $toUserId, $now->modify('-24 hours'));
        $check = $this->volume->check($prod24From, $prod24To, $used, $eq);
        if (!$check['ok']) {
            return ['ok' => false, 'reason' => $check['reason'] ?? 'peer_volume_exceeded', 'equivalent' => $eq];
        }

        return ['ok' => true, 'equivalent' => $eq];
    }

    public function record(int $fromUserId, int $toUserId, float $eq, \DateTimeImmutable $now): void
    {
        if ($fromUserId === $toUserId || $eq <= 0) {
            return;
        }
        $this->store->addPairUsed($fromUserId, $toUserId, $eq, $now);
    }
}
