<?php

declare(strict_types=1);

namespace WcReconcile\Tests;

use PHPUnit\Framework\TestCase;
use WcReconcile\Csv;
use WcReconcile\Loader;
use WcReconcile\Money;
use WcReconcile\Order;
use WcReconcile\Reconcile;
use WcReconcile\Report;
use WcReconcile\Settlement;

final class DetailsTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function file(string $contents): string
    {
        $path = sys_get_temp_dir() . '/wcr-' . bin2hex(random_bytes(5)) . '.csv';
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    public function testSemicolonExportIsReadCorrectly(): void
    {
        $path = $this->file("Order Number;Order Total;Status;Currency\n7;99,50;completed;EUR\n");
        $orders = Loader::orders($path);
        $this->assertSame('7', $orders[0]->number);
        $this->assertSame(9950, $orders[0]->total);
        $this->assertSame('EUR', $orders[0]->currency);
    }

    public function testExplicitNetColumnWinsOverGrossMinusFee(): void
    {
        $path = $this->file("Order Reference,Gross,Fee,Net,Currency\n7,100.00,3.00,95.00,USD\n");
        $settlements = Loader::settlements($path);
        $this->assertSame(9500, $settlements[0]->net);
    }

    public function testRoundingIsHalfUpInMinorUnits(): void
    {
        $this->assertSame(101, Money::toMinor('1.005'));
        $this->assertSame(0, Money::toMinor('0'));
    }

    public function testEveryCategoryHasAReadableSentence(): void
    {
        $orders = [
            new Order('1', 10000, 'USD', 'completed', '2026-12-01', 'Nadia'),
            new Order('2', 5000, 'USD', 'completed', '2026-12-02', 'Samir'),
            new Order('3', 2000, 'USD', 'completed', '2026-12-03', 'Layla'),
        ];
        $settlements = [
            new Settlement('1', 'txn1', 9000, 0, 9000, 'USD', 'payment', 2),
            new Settlement('2', 'txn2', 5000, 0, 5000, 'EUR', 'payment', 3),
            new Settlement('3', 'txn3', -3000, 0, -3000, 'USD', 'refund', 4),
            new Settlement('404', 'txn4', 100, 0, 100, 'USD', 'payment', 5),
        ];
        $text = (new Report((new Reconcile($orders, $settlements))->run()))->toText();
        $this->assertStringContainsString('order says 100.00, settlement says 90.00', $text);
        $this->assertStringContainsString('order in USD, settlement in EUR', $text);
        $this->assertStringContainsString('refund 30.00 is larger than the order total 20.00', $text);
        $this->assertStringContainsString('settlement for order 404', $text);
    }

    public function testDuplicateSentenceNamesTheSecondSettlement(): void
    {
        $orders = [new Order('1', 1000, 'USD', 'completed', '2026-12-01', 'A')];
        $settlements = [
            new Settlement('1', 'a', 1000, 0, 1000, 'USD', 'payment', 2),
            new Settlement('1', 'b', 1000, 0, 1000, 'USD', 'payment', 3),
        ];
        $text = (new Report((new Reconcile($orders, $settlements))->run()))->toText();
        $this->assertStringContainsString('a second settlement', $text);
    }

    public function testDuplicateRowsInTheOrdersFileAreCountedSeparately(): void
    {
        $path = $this->file("Order Number,Order Total,Status\n5,10.00,completed\n5,10.00,completed\n");
        $this->assertCount(2, Loader::orders($path));
    }

    public function testCsvDetectPrefersTheDelimiterThatAppearsMost(): void
    {
        $this->assertSame(';', Csv::detect('a;b;c;d,e'));
    }

    public function testEmptySettlementFileIsNotACrash(): void
    {
        $path = $this->file("Order Reference,Gross,Currency\n");
        $this->assertSame([], Loader::settlements($path));
    }
}
