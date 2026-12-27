<?php

declare(strict_types=1);

namespace WcReconcile\Tests;

use PHPUnit\Framework\TestCase;
use WcReconcile\Loader;

final class LoaderTest extends TestCase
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

    public function testReadsOrdersWithAlternativeHeaders(): void
    {
        $path = $this->file("Order ID,Order Total,Order Status,Currency\n1042,\"1,240.00\",Completed,usd\n");
        $orders = Loader::orders($path);
        $this->assertCount(1, $orders);
        $this->assertSame('1042', $orders[0]->number);
        $this->assertSame(124000, $orders[0]->total);
        $this->assertSame('USD', $orders[0]->currency);
        $this->assertSame('completed', $orders[0]->status);
    }

    public function testReadsSettlementsAndDerivesNet(): void
    {
        $path = $this->file("Transaction ID,Order Reference,Gross,Fee,Currency\nax_1,1042,100.00,3.00,USD\n");
        $settlements = Loader::settlements($path);
        $this->assertCount(1, $settlements);
        $this->assertSame(9700, $settlements[0]->net);
        $this->assertSame('1042', $settlements[0]->reference);
    }

    public function testNormalisesHashAndDecimalOrderNumbers(): void
    {
        $this->assertSame('1042', Loader::reference('#1042'));
        $this->assertSame('1042', Loader::reference('1042.00'));
        $this->assertSame('1042', Loader::reference(' 1042 '));
    }

    public function testRejectsAnOrdersFileWithNoNumberColumn(): void
    {
        $path = $this->file("Date,Total\n2026-12-01,10.00\n");
        $this->expectException(\RuntimeException::class);
        Loader::orders($path);
    }

    public function testRejectsASettlementFileWithNoReference(): void
    {
        $path = $this->file("Gross,Fee\n10.00,0.30\n");
        $this->expectException(\RuntimeException::class);
        Loader::settlements($path);
    }
}
