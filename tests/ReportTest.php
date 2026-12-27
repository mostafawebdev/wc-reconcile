<?php

declare(strict_types=1);

namespace WcReconcile\Tests;

use PHPUnit\Framework\TestCase;
use WcReconcile\Cli;
use WcReconcile\Order;
use WcReconcile\Reconcile;
use WcReconcile\Report;
use WcReconcile\Settlement;

final class ReportTest extends TestCase
{
    private function report(array $orders, array $settlements): Report
    {
        return new Report((new Reconcile($orders, $settlements))->run());
    }

    private function order(string $number, int $total): Order
    {
        return new Order($number, $total, 'USD', 'completed', '2026-12-01', 'Customer');
    }

    private function settlement(string $reference, int $gross): Settlement
    {
        return new Settlement($reference, 'txn_' . $reference, $gross, 0, $gross, 'USD', 'payment', 2);
    }

    public function testBalancedReportSaysSoAndExitsZero(): void
    {
        $report = $this->report([$this->order('1', 1000)], [$this->settlement('1', 1000)]);
        $this->assertTrue($report->balanced());
        $this->assertSame(0, $report->exitCode());
        $this->assertStringContainsString('Balanced', $report->toText());
    }

    public function testDifferenceReportExitsOne(): void
    {
        $report = $this->report([$this->order('1', 1000)], []);
        $this->assertSame(1, $report->exitCode());
        $this->assertStringContainsString('MISSING SETTLEMENT', $report->toText());
        $this->assertStringContainsString('order 1', $report->toText());
    }

    public function testJsonCarriesCountsAndProblems(): void
    {
        $json = json_decode($this->report([$this->order('1', 1000)], [$this->settlement('1', 900)])->toJson(), true);
        $this->assertSame(1, $json['counts']['amount-mismatch']);
        $this->assertSame('1', $json['problems']['amount-mismatch'][0]['reference']);
    }

    public function testMarkdownHasTheTable(): void
    {
        $md = $this->report([$this->order('1', 1000)], [])->toMarkdown();
        $this->assertStringContainsString('| Orders | Settlements |', $md);
        $this->assertStringContainsString('## Missing settlement (1)', $md);
    }
}

final class CliTest extends TestCase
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

    public function testParsesOptions(): void
    {
        $options = Cli::parse(['--orders=a.csv', '--settlements=b.csv', '--tolerance=5', '--format=json']);
        $this->assertSame('a.csv', $options['orders']);
        $this->assertSame('b.csv', $options['settlements']);
        $this->assertSame('5', $options['tolerance']);
        $this->assertSame('json', $options['format']);
    }

    public function testMissingArgumentsExitTwo(): void
    {
        ob_start();
        $code = Cli::main(['wc-reconcile', '--orders=only.csv']);
        ob_end_clean();
        $this->assertSame(2, $code);
    }

    public function testBalancedFilesExitZero(): void
    {
        $orders = $this->file("Order Number,Order Total,Status,Currency\n1,10.00,completed,USD\n");
        $settlements = $this->file("Order Reference,Gross,Currency\n1,10.00,USD\n");
        ob_start();
        $code = Cli::main(['wc-reconcile', "--orders=$orders", "--settlements=$settlements"]);
        ob_end_clean();
        $this->assertSame(0, $code);
    }

    public function testDifferencesExitOne(): void
    {
        $orders = $this->file("Order Number,Order Total,Status,Currency\n1,10.00,completed,USD\n2,20.00,completed,USD\n");
        $settlements = $this->file("Order Reference,Gross,Currency\n1,10.00,USD\n");
        ob_start();
        $code = Cli::main(['wc-reconcile', "--orders=$orders", "--settlements=$settlements"]);
        $output = (string) ob_get_clean();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('MISSING SETTLEMENT', $output);
    }

    public function testAMissingFileExitsTwo(): void
    {
        ob_start();
        $code = Cli::main(['wc-reconcile', '--orders=/tmp/nope-orders.csv', '--settlements=/tmp/nope-s.csv']);
        ob_end_clean();
        $this->assertSame(2, $code);
    }

    public function testUsageMentionsExitCodes(): void
    {
        $this->assertStringContainsString('Exit codes', Cli::usage());
    }
}
