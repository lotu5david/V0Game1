<?php

declare(strict_types=1);

namespace App\Game\Market;

use App\Game\Economy\SoftCurrencyAccount;

/**
 * Emblem transfers (design 6.5): send cap 20000 / 24h, receive 30000 / 24h,
 * fee ceil(2%) min 1 charged separately (send 100 -> fee 2, peer gets 100).
 */
final class SoftCurrencyTransferService
{
    public const SEND_CAP = 20000;
    public const RECEIVE_CAP = 30000;

    public function __construct(
        private MarketStore $store,
        private SoftCurrencyAccount $account = new SoftCurrencyAccount(),
        private EmailVerificationGate $gate = new EmailVerificationGate(),
    ) {}

    public function feeFor(int $amount): int
    {
        return max(1, (int) ceil($amount * 0.02));
    }

    /**
     * @return array{ok: bool, amount?: int, fee?: int, from_balance?: int, to_balance?: int, reason?: string}
     */
    public function transfer(
        int $universe,
        int $fromId,
        int $toId,
        int $amount,
        int $fromBalance,
        int $toBalance,
        ?string $fromVerifiedAt,
        ?string $toVerifiedAt,
        \DateTimeImmutable $now,
    ): array {
        if ($amount < 1 || $fromId === $toId) {
            return ['ok' => false, 'reason' => 'invalid_amount'];
        }
        $w = $this->gate->assertCanWrite($fromVerifiedAt);
        if (!$w['ok']) {
            return $w;
        }
        if (!$this->gate->isVerified($toVerifiedAt)) {
            return ['ok' => false, 'reason' => 'recipient_unverified'];
        }
        $since = $now->modify('-24 hours');
        $sent = 0;
        foreach ($this->store->transfersSince($fromId, 'from', $since) as $t) {
            $sent += (int) $t['amount'];
        }
        $recv = 0;
        foreach ($this->store->transfersSince($toId, 'to', $since) as $t) {
            $recv += (int) $t['amount'];
        }
        if ($sent + $amount > self::SEND_CAP) {
            return ['ok' => false, 'reason' => 'send_cap'];
        }
        if ($recv + $amount > self::RECEIVE_CAP) {
            return ['ok' => false, 'reason' => 'receive_cap'];
        }
        $fee = $this->feeFor($amount);
        if ($fromBalance < $amount + $fee) {
            return ['ok' => false, 'reason' => 'insufficient'];
        }
        $debitAmt = $this->account->apply($fromBalance, -$amount, SoftCurrencyAccount::REASON_TRANSFER_OUT);
        $debitFee = $this->account->apply($debitAmt['balance'], -$fee, SoftCurrencyAccount::REASON_TRANSFER_TAX);
        if (!$debitAmt['ok'] || !$debitFee['ok']) {
            return ['ok' => false, 'reason' => 'insufficient'];
        }
        $credit = $this->account->apply($toBalance, $amount, SoftCurrencyAccount::REASON_TRANSFER_IN);
        $this->store->saveTransfer([
            'id' => $this->store->nextId('transfer'),
            'universe' => $universe,
            'from_id' => $fromId,
            'to_id' => $toId,
            'amount' => $amount,
            'fee' => $fee,
            'created_at' => $now,
        ]);

        return [
            'ok' => true,
            'amount' => $amount,
            'fee' => $fee,
            'from_balance' => $debitFee['balance'],
            'to_balance' => $credit['balance'],
        ];
    }
}
