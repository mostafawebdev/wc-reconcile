<?php

declare(strict_types=1);

namespace WcReconcile;

/**
 * Exports name the same field differently every time. Rather than asking the user to
 * rename columns, each field lists the headers it accepts and the first match wins.
 */
final class Columns
{
    public const ORDERS = [
        'number' => ['order number', 'order id', 'id', 'order', 'number'],
        'total' => ['order total', 'total', 'grand total', 'amount', 'total amount'],
        'currency' => ['currency', 'order currency', 'currency code'],
        'status' => ['status', 'order status', 'state'],
        'date' => ['date', 'order date', 'created at', 'date created'],
        'customer' => ['customer', 'billing name', 'customer name', 'email', 'billing email'],
    ];

    public const SETTLEMENTS = [
        'reference' => ['order reference', 'order number', 'order id', 'reference', 'merchant reference', 'invoice', 'description'],
        'transaction' => ['transaction id', 'transaction', 'id', 'charge id', 'payment id', 'txn'],
        'gross' => ['gross', 'amount', 'gross amount', 'total', 'gross total'],
        'fee' => ['fee', 'fees', 'processing fee', 'gateway fee'],
        'net' => ['net', 'net amount', 'settled', 'payout'],
        'currency' => ['currency', 'currency code'],
        'type' => ['type', 'kind', 'transaction type', 'event'],
        'status' => ['status', 'state'],
    ];

    /**
     * @param array<string, string> $row
     * @param array<string, list<string>> $map
     * @return array<string, string>|null
     */
    public static function apply(array $row, array $map): ?array
    {
        $normalised = [];
        foreach ($row as $key => $value) {
            $normalised[self::normalise($key)] = $value;
        }
        $out = [];
        foreach ($map as $field => $candidates) {
            $out[$field] = null;
            foreach ($candidates as $candidate) {
                if (isset($normalised[$candidate]) && $normalised[$candidate] !== '') {
                    $out[$field] = $normalised[$candidate];
                    break;
                }
            }
        }

        return $out;
    }

    public static function normalise(string $key): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($key)) ?? '');
    }

    /**
     * Ask the header row, not the first data row: a file with headers and no rows is
     * empty, not broken.
     *
     * @param list<string> $headers
     */
    public static function missingField(array $headers, array $map, string $field): bool
    {
        $normalised = array_map(self::normalise(...), $headers);
        foreach ($map[$field] ?? [] as $candidate) {
            if (in_array($candidate, $normalised, true)) {
                return false;
            }
        }

        return true;
    }
}
