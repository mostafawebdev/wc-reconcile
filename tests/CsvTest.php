<?php

declare(strict_types=1);

namespace WcReconcile\Tests;

use PHPUnit\Framework\TestCase;
use WcReconcile\Csv;
use WcReconcile\Money;

final class CsvTest extends TestCase
{
    public function testParsesHeadersAndRows(): void
    {
        $rows = Csv::parse("a,b\n1,2\n3,4");
        $this->assertSame([['a' => '1', 'b' => '2'], ['a' => '3', 'b' => '4']], $rows);
    }

    public function testDetectsSemicolonAndTab(): void
    {
        $this->assertSame(';', Csv::detect("a;b;c\n1;2;3"));
        $this->assertSame("\t", Csv::detect("a\tb\n1\t2"));
    }

    public function testKeepsQuotedDelimiters(): void
    {
        $rows = Csv::parse("name,total\n\"Doe, Jane\",\"1,240.00\"");
        $this->assertSame('Doe, Jane', $rows[0]['name']);
        $this->assertSame('1,240.00', $rows[0]['total']);
    }

    public function testKeepsNewlinesInsideQuotes(): void
    {
        $rows = Csv::parse("a,b\n\"line one\nline two\",2");
        $this->assertSame("line one\nline two", $rows[0]['a']);
    }

    public function testUnescapesDoubledQuotes(): void
    {
        $rows = Csv::parse("a,b\n\"he said \"\"hi\"\"\",2");
        $this->assertSame('he said "hi"', $rows[0]['a']);
    }

    public function testStripsBomAndSkipsBlankLines(): void
    {
        $rows = Csv::parse("\xEF\xBB\xBFa,b\n1,2\n\n3,4\n");
        $this->assertCount(2, $rows);
        $this->assertArrayHasKey('a', $rows[0]);
    }

    public function testEmptyInputGivesNoRows(): void
    {
        $this->assertSame([], Csv::parse("   \n"));
    }

    public function testReadRejectsAMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        Csv::read('/tmp/definitely-not-here-' . bin2hex(random_bytes(4)) . '.csv');
    }
}

final class MoneyTest extends TestCase
{
    public function testPlainAndDecimalAmounts(): void
    {
        $this->assertSame(124000, Money::toMinor('1240.00'));
        $this->assertSame(31850, Money::toMinor('318.5'));
        $this->assertSame(89, Money::toMinor('0.89'));
    }

    public function testThousandsSeparators(): void
    {
        $this->assertSame(124000, Money::toMinor('1,240.00'));
        $this->assertSame(175025, Money::toMinor('1,750.25'));
    }

    public function testEuropeanDecimalComma(): void
    {
        $this->assertSame(124000, Money::toMinor('1.240,00'));
        $this->assertSame(31850, Money::toMinor('318,50'));
    }

    public function testCurrencySymbolsAndParentheses(): void
    {
        $this->assertSame(42000, Money::toMinor('€420.00'));
        $this->assertSame(-42000, Money::toMinor('(420.00)'));
        $this->assertSame(-1500, Money::toMinor('-15.00'));
    }

    public function testRejectsNonsense(): void
    {
        $this->assertNull(Money::toMinor(''));
        $this->assertNull(Money::toMinor('n/a'));
    }

    public function testFormatsBack(): void
    {
        $this->assertSame('1,240.00', Money::format(124000));
        $this->assertSame('-15.00', Money::format(-1500));
    }
}
