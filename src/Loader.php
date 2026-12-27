<?php

declare(strict_types=1);

namespace WcReconcile;

/** Turns the two CSV files into orders and settlements, or says why it cannot. */
final class Loader
{
    /** @return list<Order> */
    public static function orders(string $path): array
    {
        $headers = Csv::headers($path);
        if (Columns::missingField($headers, Columns::ORDERS, 'number')) {
            throw new \RuntimeException('The orders file has no order number column.');
        }
        if (Columns::missingField($headers, Columns::ORDERS, 'total')) {
            throw new \RuntimeException('The orders file has no total column.');
        }
        $rows = Csv::read($path);
        $orders = [];
        foreach ($rows as $row) {
            $fields = Columns::apply($row, Columns::ORDERS);
            if ($fields === null || ($fields['number'] ?? '') === '') {
                continue;
            }
            $total = Money::toMinor((string) $fields['total']);
            $orders[] = new Order(
                self::reference((string) $fields['number']),
                $total ?? 0,
                strtoupper(trim((string) ($fields['currency'] ?? ''))) ?: 'USD',
                strtolower(trim((string) ($fields['status'] ?? ''))),
                trim((string) ($fields['date'] ?? '')),
                trim((string) ($fields['customer'] ?? '')),
            );
        }

        return $orders;
    }

    /** @return list<Settlement> */
    public static function settlements(string $path): array
    {
        $headers = Csv::headers($path);
        if (Columns::missingField($headers, Columns::SETTLEMENTS, 'reference')) {
            throw new \RuntimeException('The settlement file has no order reference column.');
        }
        $rows = Csv::read($path);
        $settlements = [];
        $line = 1;
        foreach ($rows as $row) {
            $line++;
            $fields = Columns::apply($row, Columns::SETTLEMENTS);
            if ($fields === null) {
                continue;
            }
            $gross = Money::toMinor((string) ($fields['gross'] ?? '')) ?? 0;
            $fee = Money::toMinor((string) ($fields['fee'] ?? '')) ?? 0;
            $net = Money::toMinor((string) ($fields['net'] ?? ''));
            $settlements[] = new Settlement(
                self::reference((string) ($fields['reference'] ?? '')),
                trim((string) ($fields['transaction'] ?? '')),
                $gross,
                $fee,
                $net ?? $gross - $fee,
                strtoupper(trim((string) ($fields['currency'] ?? ''))) ?: 'USD',
                trim((string) ($fields['type'] ?? 'payment')),
                $line,
            );
        }

        return $settlements;
    }

    // WooCommerce exports order numbers as "1042", "1042.00" or "#1042" depending on
    // the plugin; the gateway may write any of them too.
    public static function reference(string $value): string
    {
        $trimmed = trim($value);
        $trimmed = ltrim($trimmed, '#');
        if (preg_match('/^(\d+)\.0+$/', $trimmed, $match)) {
            $trimmed = $match[1];
        }

        return $trimmed;
    }
}
