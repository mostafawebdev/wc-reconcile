<?php

declare(strict_types=1);

namespace WcReconcile\Tests;

use PHPUnit\Framework\TestCase;
use WcReconcile\Order;
use WcReconcile\Reconcile;
use WcReconcile\Settlement;

final class ReconcileTest extends TestCase
{
    private function order(string $number, int $total, string $status = 'completed', string $currency = 'USD'): Order
    {
        return new Order($number, $total, $currency, $status, '2026-12-01', 'Test Customer');
    }

    private function settlement(string $reference, int $gross, int $fee = 0, string $type = 'payment', string $currency = 'USD', int $line = 2): Settlement
    {
        return new Settlement($reference, 'txn_' . $reference, $gross, $fee, $gross - $fee, $currency, $type, $line);
    }

    public function testBalancedBooksReportNothing(): void
    {
        $result = (new Reconcile(
            [$this->order('1', 10000), $this->order('2', 2500)],
            [$this->settlement('1', 10000), $this->settlement('2', 2500)],
        ))->run();
        $this->assertSame(0, $result['counts']['differences']);
        $this->assertSame(2, $result['counts']['matched']);
    }

    public function testPaidOrderWithNoSettlement(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], []))->run();
        $this->assertSame(1, $result['counts']['missing-settlement']);
    }

    public function testUnpaidStatusIsIgnoredRatherThanMissing(): void
    {
        $result = (new Reconcile([$this->order('1', 10000, 'cancelled')], []))->run();
        $this->assertSame(0, $result['counts']['missing-settlement']);
        $this->assertSame(1, $result['counts']['ignored']);
    }

    public function testOnHoldIsUnpaidByDefault(): void
    {
        $result = (new Reconcile([$this->order('1', 10000, 'on-hold')], []))->run();
        $this->assertSame(0, $result['counts']['missing-settlement']);
        $this->assertSame(1, $result['counts']['ignored']);
    }

    public function testSettlementWithNoOrder(): void
    {
        $result = (new Reconcile([], [$this->settlement('999', 5000)]))->run();
        $this->assertSame(1, $result['counts']['missing-order']);
    }

    public function testAmountMismatchRecordsTheDifference(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], [$this->settlement('1', 9000)]))->run();
        $this->assertSame(1, $result['counts']['amount-mismatch']);
        $this->assertSame('-10.00', $result['problems']['amount-mismatch'][0]['difference']);
    }

    public function testToleranceAbsorbsRounding(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], [$this->settlement('1', 9999)], 1))->run();
        $this->assertSame(0, $result['counts']['differences']);
    }

    public function testCurrencyMismatch(): void
    {
        $result = (new Reconcile([$this->order('1', 10000, 'completed', 'USD')], [$this->settlement('1', 10000, 0, 'payment', 'EUR')]))->run();
        $this->assertSame(1, $result['counts']['currency-mismatch']);
    }

    public function testSecondSettlementForTheSameOrderIsADuplicate(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], [$this->settlement('1', 10000), $this->settlement('1', 10000, 0, 'payment', 'USD', 3)]))->run();
        $this->assertSame(1, $result['counts']['duplicate-settlement']);
        $this->assertSame(1, $result['counts']['matched']);
    }

    public function testRefundLargerThanTheOrder(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], [$this->settlement('1', -12000, 0, 'refund')]))->run();
        $this->assertSame(1, $result['counts']['refund-exceeds-total']);
    }

    public function testRefundWithinTheOrderCountsAsMatched(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], [$this->settlement('1', -4000, 0, 'refund')]))->run();
        $this->assertSame(0, $result['counts']['differences']);
        $this->assertTrue($result['matched']['1']['refund']);
    }

    public function testAnOrderWithAMismatchIsNotAlsoReportedMissing(): void
    {
        $result = (new Reconcile([$this->order('1', 10000)], [$this->settlement('1', 9000)]))->run();
        $this->assertSame(0, $result['counts']['missing-settlement']);
    }

    public function testCustomPaidStatuses(): void
    {
        $result = (new Reconcile([$this->order('1', 10000, 'on-hold')], [], 0, ['on-hold']))->run();
        $this->assertSame(1, $result['counts']['missing-settlement']);
    }
}
