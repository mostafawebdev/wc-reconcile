<?php

declare(strict_types=1);

namespace WcReconcile;

/**
 * Money as integer minor units. Floats lose cents the moment you sum a few thousand
 * rows, and a reconciliation that is off by one cent is worse than no reconciliation.
 */
final class Money
{
    public static function toMinor(string $value, int $decimals = 2): ?int
    {
        $text = trim($value);
        if ($text === '') {
            return null;
        }
        // Exports carry thousands separators, currency symbols and parentheses for
        // negatives depending on the gateway.
        $negative = false;
        if (preg_match('/^\((.*)\)$/', $text, $match)) {
            $negative = true;
            $text = $match[1];
        }
        $text = preg_replace('/[^0-9.,\-+]/', '', $text) ?? '';
        if ($text === '' || !preg_match('/^[-+]?[\d.,]+$/', $text)) {
            return null;
        }
        // "1.234,56" is a European export; "1,234.56" is not. Whichever separator comes
        // last is the decimal one.
        $lastComma = strrpos($text, ',');
        $lastDot = strrpos($text, '.');
        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $text = str_replace('.', '', $text);
                $text = str_replace(',', '.', $text);
            } else {
                $text = str_replace(',', '', $text);
            }
        } elseif ($lastComma !== false) {
            $text = strlen(substr($text, $lastComma + 1)) === $decimals
                ? str_replace(',', '.', $text)
                : str_replace(',', '', $text);
        }
        // Integer maths from the string: (float) '1.005' * 100 is 100.49999999999999,
        // which rounds to 100 and quietly loses a cent.
        $sign = 1;
        if ($negative || str_starts_with($text, '-')) {
            $sign = -1;
        }
        $text = ltrim($text, '+-');
        $parts = explode('.', $text, 2);
        $whole = preg_replace('/\D/', '', $parts[0]) ?? '0';
        $fraction = preg_replace('/\D/', '', $parts[1] ?? '') ?? '';
        $kept = substr(str_pad($fraction, $decimals, '0'), 0, $decimals);
        $roundUp = strlen($fraction) > $decimals && (int) $fraction[$decimals] >= 5 ? 1 : 0;
        $minor = ((int) ($whole === '' ? '0' : $whole)) * (10 ** $decimals) + (int) $kept + $roundUp;

        return $sign * $minor;
    }

    public static function format(int $minor, int $decimals = 2): string
    {
        return number_format($minor / (10 ** $decimals), $decimals, '.', ',');
    }
}
