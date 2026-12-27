<?php

declare(strict_types=1);

namespace WcReconcile;

/**
 * A small CSV reader with the two things an export actually needs: delimiter
 * detection and quoted fields that may contain the delimiter or a newline.
 */
final class Csv
{
    /** @return list<array<string, string>> */
    public static function read(string $path, ?string $delimiter = null): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('%s does not exist.', $path));
        }
        return self::parse((string) file_get_contents($path), $delimiter);
    }

    /** @return list<array<string, string>> */
    public static function parse(string $text, ?string $delimiter = null): array
    {
        // Excel writes a BOM; without stripping it the first header is "\u{FEFF}Order Number".
        $trimmed = trim(str_replace("\xEF\xBB\xBF", '', $text));
        if ($trimmed === '') {
            return [];
        }
        $delimiter ??= self::detect($trimmed);
        $rows = [];
        $header = null;
        foreach (self::records($trimmed) as $record) {
            $cells = self::split($record, $delimiter);
            if ($header === null) {
                $header = array_map(static fn (string $h): string => trim($h), $cells);
                continue;
            }
            if (count(array_filter($cells, static fn (string $c): bool => trim($c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $index => $name) {
                $row[$name] = trim($cells[$index] ?? '');
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<string> */
    public static function headers(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('%s does not exist.', $path));
        }
        $text = trim(str_replace("\xEF\xBB\xBF", '', (string) file_get_contents($path)));
        if ($text === '') {
            return [];
        }
        $records = self::records($text);

        return array_map('trim', self::split($records[0], self::detect($text)));
    }

    public static function detect(string $text): string
    {
        $line = strtok($text, "\r\n") ?: '';
        $counts = [];
        foreach ([',', ';', "\t", '|'] as $candidate) {
            $counts[$candidate] = substr_count($line, $candidate);
        }
        arsort($counts);
        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    /** @return list<string> */
    public static function records(string $text): array
    {
        $records = [];
        $current = '';
        $quoted = false;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($char === '"') {
                if ($quoted && ($text[$i + 1] ?? '') === '"') {
                    $current .= '""';
                    $i++;
                    continue;
                }
                $quoted = !$quoted;
                $current .= $char;
                continue;
            }
            if (!$quoted && ($char === "\n" || $char === "\r")) {
                if ($char === "\r" && ($text[$i + 1] ?? '') === "\n") {
                    $i++;
                }
                $records[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if ($current !== '') {
            $records[] = $current;
        }

        return $records;
    }

    /** @return list<string> */
    public static function split(string $record, string $delimiter): array
    {
        $cells = [];
        $field = '';
        $quoted = false;
        $length = strlen($record);
        for ($i = 0; $i < $length; $i++) {
            $char = $record[$i];
            if ($quoted) {
                if ($char === '"' && ($record[$i + 1] ?? '') === '"') {
                    $field .= '"';
                    $i++;
                    continue;
                }
                if ($char === '"') {
                    $quoted = false;
                    continue;
                }
                $field .= $char;
                continue;
            }
            if ($char === '"' && trim($field) === '') {
                $quoted = true;
                $field = '';
                continue;
            }
            if ($char === $delimiter) {
                $cells[] = $field;
                $field = '';
                continue;
            }
            $field .= $char;
        }
        $cells[] = $field;

        return $cells;
    }
}
