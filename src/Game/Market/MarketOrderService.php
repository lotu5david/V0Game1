<?php

declare(strict_types=1);

namespace App\Game\Market;

use App\Game\Economy\SoftCurrencyAccount;

/**
 * Create / cancel / expire / take market orders (design 6).
 * Balances go through MarketWallet; classic fleet rows are not written here.
 */
final class MarketOrderService
{
    private WorldSupplySnapshotService $snapshots;

    public function __construct(
        private MarketStore $store,
        private MarketWallet $wallet,
        private ListingFeeCalculator $fees = new ListingFeeCalculator(),
        private SupplyRatioPolicy $supply = new SupplyRatioPolicy(),
        private TradeSettlement $settlement = new TradeSettlement(),
        private PeerVolumeLimit $volume = new PeerVolumeLimit(),
        private EmailVerificationGate $gate = new EmailVerificationGate(),
        private CommandPoolBookkeeping $pool = new CommandPoolBookkeeping(),
        private SoftCurrencyAccount $softAccount = new SoftCurrencyAccount(),
        ?WorldSupplySnapshotService $snapshots = null,
    ) {
        $this->snapshots = $snapshots ?? new WorldSupplySnapshotService($store);
    }

    /**
     * @return array{ok: bool, order?: array<string, mixed>, fee?: int, reason?: string}
     */
    public function createOrder(
        int $universe,
        int $userId,
        ?int $planetId,
        string $offerRes,
        int $offerAmount,
        string $wantRes,
        int $wantAmount,
        int $durationHours,
        \DateTimeImmutable $now,
    ): array {
        $email = $this->wallet->emailVerifiedAt($userId);
        $w = $this->gate->assertCanWrite($email);
        if (!$w['ok']) {
            return $w;
        }
        if (MarketAsset::isEnergy($offerRes) || MarketAsset::isEnergy($wantRes)) {
            return ['ok' => false, 'reason' => 'energy_forbidden'];
        }
        if (!MarketAsset::isTradable($offerRes) || !MarketAsset::isTradable($wantRes) || $offerRes === $wantRes) {
            return ['ok' => false, 'reason' => 'invalid_pair'];
        }
        if ($offerAmount < 1 || $wantAmount < 1) {
            return ['ok' => false, 'reason' => 'invalid_amount'];
        }
        $mids = $this->snapshots->currentMids($universe);
        $dev = $this->supply->evaluate($offerRes, $offerAmount, $wantRes, $wantAmount, $mids);
        if (!$dev['ok']) {
            return ['ok' => false, 'reason' => $dev['reason'] ?? 'deviation_rejected', 'd' => $dev['d'] ?? 0.0];
        }
        $quote = $this->fees->quote($offerRes, $offerAmount, $durationHours, $dev['fee_factor']);
        if (!$quote['ok']) {
            return ['ok' => false, 'reason' => $quote['reason'] ?? 'invalid_fee'];
        }
        $fee = (int) $quote['fee'];
        $soft = $this->wallet->softBalance($userId);
        $pay = $this->softAccount->apply($soft, -$fee, SoftCurrencyAccount::REASON_LISTING_FEE);
        if (!$pay['ok']) {
            return ['ok' => false, 'reason' => 'insufficient_emblem'];
        }
        if (!$this->wallet->creditAsset($userId, $offerRes, -$offerAmount)) {
            return ['ok' => false, 'reason' => 'insufficient_offer'];
        }
        $this->wallet->setSoftBalance($userId, $pay['balance']);
        $booked = $this->pool->bookFromListingFee($fee);
        if ($booked > 0) {
            $this->store->addCommandPool($universe, $now->setTimezone(new \DateTimeZone('Asia/Shanghai'))->format('Y-m-d'), $booked);
        }
        $id = $this->store->nextId('order');
        $order = [
            'id' => $id,
            'universe' => $universe,
            'user_id' => $userId,
            'planet_id' => $planetId,
            'offer_res' => $offerRes,
            'offer_amount' => $offerAmount,
            'offer_remain' => $offerAmount,
            'want_res' => $wantRes,
            'want_amount' => $wantAmount,
            'ratio' => $wantAmount / $offerAmount,
            'fee_paid' => $fee,
            'duration_hours' => $durationHours,
            'expires_at' => $now->modify('+' . $durationHours . ' hours'),
            'status' => 'open',
            'created_at' => $now,
        ];
        $this->store->saveOrder($order);

        return ['ok' => true, 'order' => $order, 'fee' => $fee];
    }

    /**
     * @return array{ok: bool, order?: array<string, mixed>, refunded?: int, reason?: string}
     */
    public function cancelOrder(int $orderId, int $userId, \DateTimeImmutable $now): array
    {
        $order = $this->store->getOrder($orderId);
        if ($order === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        if ((int) $order['user_id'] !== $userId) {
            return ['ok' => false, 'reason' => 'not_owner'];
        }
        if (!in_array($order['status'], ['open', 'partial'], true)) {
            return ['ok' => false, 'reason' => 'not_open'];
        }
        $remain = (int) $order['offer_remain'];
        if ($remain > 0) {
            $this->wallet->creditAsset($userId, (string) $order['offer_res'], $remain);
        }
        $order['offer_remain'] = 0;
        $order['status'] = 'cancelled';
        $this->store->saveOrder($order);

        return ['ok' => true, 'order' => $order, 'refunded' => $remain];
    }

    /**
     * @return array{ok: bool, order?: array<string, mixed>, refunded?: int, reason?: string}
     */
    public function expireOrder(int $orderId, \DateTimeImmutable $now): array
    {
        $order = $this->store->getOrder($orderId);
        if ($order === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        if (!in_array($order['status'], ['open', 'partial'], true)) {
            return ['ok' => false, 'reason' => 'not_open'];
        }
        if ($now < $order['expires_at']) {
            return ['ok' => false, 'reason' => 'not_expired'];
        }
        $remain = (int) $order['offer_remain'];
        if ($remain > 0) {
            $this->wallet->creditAsset((int) $order['user_id'], (string) $order['offer_res'], $remain);
        }
        $order['offer_remain'] = 0;
        $order['status'] = 'expired';
        $this->store->saveOrder($order);

        return ['ok' => true, 'order' => $order, 'refunded' => $remain];
    }

    /**
     * Take (partial) fill.
     *
     * @return array{ok: bool, trade?: array<string, mixed>, settlement?: array<string, mixed>, reason?: string}
     */
    public function takeOrder(
        int $orderId,
        int $takerId,
        int $offerFill,
        string $mode,
        \DateTimeImmutable $now,
        int $classicFlightSeconds = 0,
    ): array {
        $order = $this->store->getOrder($orderId);
        if ($order === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        if (!in_array($order['status'], ['open', 'partial'], true)) {
            return ['ok' => false, 'reason' => 'not_open'];
        }
        $makerId = (int) $order['user_id'];
        if ($makerId === $takerId) {
            return ['ok' => false, 'reason' => 'self_trade'];
        }
        $email = $this->wallet->emailVerifiedAt($takerId);
        $w = $this->gate->assertCanWrite($email);
        if (!$w['ok']) {
            return $w;
        }
        if ($offerFill < 1 || $offerFill > (int) $order['offer_remain']) {
            return ['ok' => false, 'reason' => 'invalid_fill'];
        }
        $wantFill = (int) floor($offerFill * (float) $order['ratio']);
        if ($wantFill < 1) {
            // ensure at least proportional ceil for tiny fills
            $wantFill = (int) max(1, (int) ceil($offerFill * (float) $order['ratio']));
        }
        // Keep exact proportion for full fill
        if ($offerFill === (int) $order['offer_amount']) {
            $wantFill = (int) $order['want_amount'];
        } elseif ($offerFill === (int) $order['offer_remain']) {
            // last partial: use remaining want = round ratio * original remain tracking
            $filledOffer = (int) $order['offer_amount'] - (int) $order['offer_remain'];
            $filledWant = (int) round($filledOffer * (float) $order['ratio']);
            $wantFill = (int) $order['want_amount'] - $filledWant;
            if ($wantFill < 1) {
                $wantFill = 1;
            }
        }

        $eq = MarketEquivalence::amount((string) $order['offer_res'], $offerFill);
        $used = $this->store->getPairUsed($makerId, $takerId, $now->modify('-24 hours'));
        $vol = $this->volume->check(
            $this->wallet->prod24Equivalent($makerId),
            $this->wallet->prod24Equivalent($takerId),
            $used,
            $eq,
        );
        if (!$vol['ok']) {
            return ['ok' => false, 'reason' => $vol['reason'] ?? 'peer_volume_exceeded'];
        }

        $quote = $this->settlement->quoteFill(
            (string) $order['offer_res'],
            $offerFill,
            $wantFill,
            $mode,
            $now,
            $classicFlightSeconds,
        );
        if (!$quote['ok']) {
            return ['ok' => false, 'reason' => $quote['reason'] ?? 'settlement_rejected'];
        }

        // Taker must pay want asset now (escrow for self_ship / immediate for instant)
        if (!$this->wallet->creditAsset($takerId, (string) $order['want_res'], -$wantFill)) {
            return ['ok' => false, 'reason' => 'insufficient_want'];
        }

        if ($mode === 'proxy_ship') {
            $fee = (int) $quote['proxy_fee_emblem'];
            $soft = $this->wallet->softBalance($takerId);
            $pay = $this->softAccount->apply($soft, -$fee, SoftCurrencyAccount::REASON_PROXY_FEE);
            if (!$pay['ok']) {
                // rollback want
                $this->wallet->creditAsset($takerId, (string) $order['want_res'], $wantFill);
                return ['ok' => false, 'reason' => 'insufficient_proxy_fee'];
            }
            $this->wallet->setSoftBalance($takerId, $pay['balance']);
        }

        if ($mode === 'instant') {
            $this->wallet->creditAsset($takerId, (string) $order['offer_res'], (int) $quote['buyer_receives']);
            $this->wallet->creditAsset($makerId, (string) $order['want_res'], (int) $quote['seller_receives_want']);
        } elseif ($mode === 'proxy_ship') {
            // maker gets want immediately; offer held until arrive
            $this->wallet->creditAsset($makerId, (string) $order['want_res'], $wantFill);
        }
        // self_ship: both sides held — offer already in order escrow; want locked from taker above

        $order['offer_remain'] = (int) $order['offer_remain'] - $offerFill;
        $order['status'] = $order['offer_remain'] === 0 ? 'filled' : 'partial';
        $this->store->saveOrder($order);

        $tradeId = $this->store->nextId('trade');
        $trade = [
            'id' => $tradeId,
            'universe' => (int) $order['universe'],
            'order_id' => $orderId,
            'maker_id' => $makerId,
            'taker_id' => $takerId,
            'offer_amount' => $offerFill,
            'want_amount' => $wantFill,
            'tax_amount' => (int) $quote['tax_amount'],
            'tax_res' => (string) ($quote['tax_res'] ?: $order['offer_res']),
            'fulfill_mode' => $mode,
            'escrow_status' => (string) $quote['escrow_status'],
            'escrow_deadline' => $quote['escrow_deadline'],
            'proxy_fee_emblem' => (int) $quote['proxy_fee_emblem'],
            'proxy_cut_amount' => (int) $quote['proxy_cut_amount'],
            'arrive_at' => $quote['arrive_at'],
            'created_at' => $now,
            'offer_res' => (string) $order['offer_res'],
            'want_res' => (string) $order['want_res'],
        ];
        $this->store->saveTrade($trade);
        $this->store->addPairUsed($makerId, $takerId, $eq, $now);

        return ['ok' => true, 'trade' => $trade, 'settlement' => $quote, 'order' => $order];
    }

    /**
     * @return array{ok: bool, trade?: array<string, mixed>, reason?: string}
     */
    public function releaseTrade(int $tradeId, \DateTimeImmutable $now, bool $success = true): array
    {
        $trade = $this->store->getTrade($tradeId);
        if ($trade === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        if (($trade['escrow_status'] ?? '') !== 'holding') {
            return ['ok' => false, 'reason' => 'not_holding'];
        }
        $mode = (string) $trade['fulfill_mode'];
        $makerId = (int) $trade['maker_id'];
        $takerId = (int) $trade['taker_id'];
        $offerFill = (int) $trade['offer_amount'];
        $wantFill = (int) $trade['want_amount'];
        $offerRes = (string) $trade['offer_res'];
        $wantRes = (string) $trade['want_res'];

        if (!$success) {
            // timeout / fail: refund both sides; listing fee stays with maker (already paid)
            $this->wallet->creditAsset($makerId, $offerRes, $offerFill);
            $this->wallet->creditAsset($takerId, $wantRes, $wantFill);
            $trade['escrow_status'] = 'refunded';
            $trade['tax_amount'] = 0;
            $this->store->saveTrade($trade);
            return ['ok' => true, 'trade' => $trade];
        }

        if ($mode === 'self_ship') {
            if ($trade['escrow_deadline'] !== null && $now > $trade['escrow_deadline']) {
                return $this->releaseTrade($tradeId, $now, false);
            }
            $rel = $this->settlement->releaseSelfShip($offerRes, $offerFill, $wantFill);
            $this->wallet->creditAsset($takerId, $offerRes, (int) $rel['buyer_receives']);
            $this->wallet->creditAsset($makerId, $wantRes, (int) $rel['seller_receives_want']);
            $trade['tax_amount'] = (int) $rel['tax_amount'];
            $trade['escrow_status'] = 'released';
            $this->store->saveTrade($trade);
            return ['ok' => true, 'trade' => $trade, 'settlement' => $rel];
        }

        if ($mode === 'proxy_ship') {
            if ($trade['arrive_at'] !== null && $now < $trade['arrive_at']) {
                return ['ok' => false, 'reason' => 'not_arrived'];
            }
            $rel = $this->settlement->releaseProxyShip($offerRes, $offerFill, $wantFill, (int) $trade['proxy_cut_amount']);
            $this->wallet->creditAsset($takerId, $offerRes, (int) $rel['buyer_receives']);
            // maker already received want at accept
            $trade['tax_amount'] = (int) $rel['tax_amount'];
            $trade['escrow_status'] = 'released';
            $this->store->saveTrade($trade);
            return ['ok' => true, 'trade' => $trade, 'settlement' => $rel];
        }

        return ['ok' => false, 'reason' => 'invalid_mode'];
    }
}
