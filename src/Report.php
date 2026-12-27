<?php

declare(strict_types=1);

namespace WcReconcile;

final class Report
{
    /** @param array<string, mixed> $result */
    public function __construct(private readonly array $result)
    {
    }

    public function balanced(): bool
    {
        return $this->result['counts']['differences'] === 0;
    }

    public function exitCode(): int
    {
        return $this->balanced() ? 0 : 1;
    }

    public function toText(): string
    {
        $c = $this->result['counts'];
        $lines = [
            sprintf(
                '%d orders, %d settlements, %d matched, %d ignored by status',
                $c['orders'],
                $c['settlements'],
                $c['matched'],
                $c['ignored'],
            ),
        ];
        if ($this->balanced()) {
            $lines[] = '';
            $lines[] = 'Balanced: every paid order has a settlement and every settlement has an order.';

            return implode(PHP_EOL, $lines) . PHP_EOL;
        }
        $lines[] = sprintf('%d difference(s):', $c['differences']);
        $lines[] = '';
        foreach (Reconcile::CATEGORIES as $category) {
            $rows = $this->result['problems'][$category] ?? [];
            if ($rows === []) {
                continue;
            }
            $lines[] = sprintf('%s (%d)', strtoupper(str_replace('-', ' ', $category)), count($rows));
            foreach ($rows as $row) {
                $lines[] = '  ' . $this->describe($category, $row);
            }
            $lines[] = '';
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    /** @param array<string, mixed> $row */
    private function describe(string $category, array $row): string
    {
        return match ($category) {
            'missing-settlement' => sprintf(
                'order %s: %s %s on %s for %s, status %s, no settlement',
                $row['reference'],
                $row['total'],
                $row['currency'],
                $row['date'] ?: 'an unknown date',
                $row['customer'] ?: 'an unknown customer',
                $row['status'],
            ),
            'missing-order' => sprintf('settlement for order %s (%s) has no order in the export', $row['reference'], $row['amount']),
            'amount-mismatch' => sprintf(
                'order %s: order says %s, settlement says %s, difference %s %s',
                $row['reference'],
                $row['order'],
                $row['settlement'],
                $row['difference'],
                $row['currency'],
            ),
            'currency-mismatch' => sprintf('order %s: order in %s, settlement in %s', $row['reference'], $row['order'], $row['settlement']),
            'duplicate-settlement' => sprintf('order %s: a second settlement (%s) for the same order', $row['reference'], $row['amount']),
            'refund-exceeds-total' => sprintf('order %s: refund %s is larger than the order total %s', $row['reference'], $row['refund'], $row['order']),
            default => json_encode($row) ?: '',
        };
    }

    public function toJson(): string
    {
        return json_encode($this->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }

    public function toMarkdown(): string
    {
        $c = $this->result['counts'];
        $lines = ['# Reconciliation', ''];
        $lines[] = sprintf('| Orders | Settlements | Matched | Ignored | Differences |', );
        $lines[] = '| --- | --- | --- | --- | --- |';
        $lines[] = sprintf('| %d | %d | %d | %d | %d |', $c['orders'], $c['settlements'], $c['matched'], $c['ignored'], $c['differences']);
        if ($this->balanced()) {
            $lines[] = '';
            $lines[] = 'Balanced.';

            return implode(PHP_EOL, $lines) . PHP_EOL;
        }
        foreach (Reconcile::CATEGORIES as $category) {
            $rows = $this->result['problems'][$category] ?? [];
            if ($rows === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = sprintf('## %s (%d)', ucfirst(str_replace('-', ' ', $category)), count($rows));
            foreach ($rows as $row) {
                $lines[] = '- ' . $this->describe($category, $row);
            }
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }
}
