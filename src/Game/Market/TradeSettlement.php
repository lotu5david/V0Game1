<?php

declare(strict_types=1);

namespace App\Game\Market;

/** Tax and fulfill-mode math for a single fill (design 6.4). */
final class TradeSettlement
{
    public const TAX_RATE = 0.02;
    public const SELF_SHIP_MAX_SECONDS = 36 * 3600;

    public function __construct(private ProxyShipQuote $proxy = new ProxyShipQuote()) {}

    public function taxOnReceipt(int $grossReceipt): int
    {
        return (int) floor($grossReceipt * self::TAX_RATE);
    }

    /**
     * @return array{ok: bool, reason?: string}
     */
    public function assertSelfShipFlight(int $classicFlightSeconds): array
    {
        if ($classicFlightSeconds < 1) {
            return ['ok' => false, 'reason' => 'invalid_flight'];
        }
        if ($classicFlightSeconds > self::SELF_SHIP_MAX_SECONDS) {
            return ['ok' => false, 'reason' => 'self_ship_too_far'];
        }

        return ['ok' => true];
    }

    /**
     * Compute settlement numbers for a fill. Does not mutate balances.
     *
     * @return array{
     *   ok: bool,
     *   tax_amount: int,
     *   tax_res: string,
     *   buyer_receives: int,
     *   seller_receives_want: int,
     *   proxy_cut_amount: int,
     *   proxy_fee_emblem: int,
     *   escrow_status: string,
     *   arrive_at: ?\DateTimeImmutable,
     *   escrow_deadline: ?\DateTimeImmutable,
     *   reason?: string
     * }
     */
    public function quoteFill(
        string $offerRes,
        int $offerFill,
        int $wantFill,
        string $mode,
        \DateTimeImmutable $now,
        int $classicFlightSeconds = 0,
    ): array {
        if ($offerFill < 1 || $wantFill < 1) {
            return $this->fail('invalid_fill');
        }
        if (!in_array($mode, ['instant', 'self_ship', 'proxy_ship'], true)) {
            return $this->fail('invalid_mode');
        }

        $proxyCut = 0;
        $proxyFee = 0;
        $arriveAt = null;
        $deadline = null;
        $escrow = 'released';
        $grossToBuyer = $offerFill;

        if ($mode === 'self_ship') {
            $ok = $this->assertSelfShipFlight($classicFlightSeconds);
            if (!$ok['ok']) {
                return $this->fail($ok['reason'] ?? 'self_ship_too_far');
            }
            $escrow = 'holding';
            $deadline = $now->modify('+' . self::SELF_SHIP_MAX_SECONDS . ' seconds');
            // tax applied only on arrival
            return [
                'ok' => true,
                'tax_amount' => 0,
                'tax_res' => $offerRes,
                'buyer_receives' => 0,
                'seller_receives_want' => 0,
                'proxy_cut_amount' => 0,
                'proxy_fee_emblem' => 0,
                'escrow_status' => $escrow,
                'arrive_at' => null,
                'escrow_deadline' => $deadline,
                'pending_offer' => $offerFill,
                'pending_want' => $wantFill,
            ];
        }

        if ($mode === 'proxy_ship') {
            $proxyCut = $this->proxy->cutAmount($offerFill);
            $proxyFee = $this->proxy->emblemFee($offerRes, $offerFill);
            $grossToBuyer = $offerFill - $proxyCut;
            $escrow = 'holding';
            $arriveAt = $this->proxy->arriveAt($now);
        }

        $tax = $this->taxOnReceipt($grossToBuyer);
        $buyerGets = $grossToBuyer - $tax;

        return [
            'ok' => true,
            'tax_amount' => $tax,
            'tax_res' => $offerRes,
            'buyer_receives' => $buyerGets,
            'seller_receives_want' => $wantFill,
            'proxy_cut_amount' => $proxyCut,
            'proxy_fee_emblem' => $proxyFee,
            'escrow_status' => $escrow,
            'arrive_at' => $arriveAt,
            'escrow_deadline' => $deadline,
        ];
    }

    /**
     * Apply tax when a self-ship arrives successfully.
     *
     * @return array{tax_amount: int, buyer_receives: int, seller_receives_want: int, tax_res: string}
     */
    public function releaseSelfShip(string $offerRes, int $offerFill, int $wantFill): array
    {
        $tax = $this->taxOnReceipt($offerFill);
        return [
            'tax_amount' => $tax,
            'buyer_receives' => $offerFill - $tax,
            'seller_receives_want' => $wantFill,
            'tax_res' => $offerRes,
        ];
    }

    /**
     * Release proxy holding at arrive_at (cut already quoted at accept).
     *
     * @return array{tax_amount: int, buyer_receives: int, seller_receives_want: int, tax_res: string}
     */
    public function releaseProxyShip(string $offerRes, int $offerFill, int $wantFill, int $proxyCut): array
    {
        $gross = $offerFill - $proxyCut;
        $tax = $this->taxOnReceipt($gross);
        return [
            'tax_amount' => $tax,
            'buyer_receives' => $gross - $tax,
            'seller_receives_want' => $wantFill,
            'tax_res' => $offerRes,
        ];
    }

    /** @return array{ok: bool, tax_amount: int, tax_res: string, buyer_receives: int, seller_receives_want: int, proxy_cut_amount: int, proxy_fee_emblem: int, escrow_status: string, arrive_at: ?\DateTimeImmutable, escrow_deadline: ?\DateTimeImmutable, reason: string} */
    private function fail(string $reason): array
    {
        return [
            'ok' => false,
            'tax_amount' => 0,
            'tax_res' => '',
            'buyer_receives' => 0,
            'seller_receives_want' => 0,
            'proxy_cut_amount' => 0,
            'proxy_fee_emblem' => 0,
            'escrow_status' => 'holding',
            'arrive_at' => null,
            'escrow_deadline' => null,
            'reason' => $reason,
        ];
    }
}
