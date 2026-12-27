<?php

declare(strict_types=1);

namespace WcReconcile;

/**
 * The command. Exit codes are part of the contract: 0 balanced, 1 differences found,
 * 2 the run could not happen, so a nightly job can tell a mismatch from a crash.
 */
final class Cli
{
    public const VERSION = '1.0.0';

    /** @param list<string> $argv */
    public static function main(array $argv): int
    {
        $options = self::parse(array_slice($argv, 1));
        if (isset($options['help'])) {
            echo self::usage();

            return 0;
        }
        if (isset($options['version'])) {
            echo self::VERSION . PHP_EOL;

            return 0;
        }
        if (!isset($options['orders']) || !isset($options['settlements'])) {
            fwrite(STDERR, 'Both --orders and --settlements are required.' . PHP_EOL . PHP_EOL . self::usage());

            return 2;
        }

        try {
            $orders = Loader::orders((string) $options['orders']);
            $settlements = Loader::settlements((string) $options['settlements']);
        } catch (\RuntimeException $error) {
            fwrite(STDERR, $error->getMessage() . PHP_EOL);

            return 2;
        }

        $tolerance = (int) ($options['tolerance'] ?? 0);
        $paid = isset($options['paid-statuses'])
            ? array_map('trim', explode(',', strtolower((string) $options['paid-statuses'])))
            : ['processing', 'completed'];

        $result = (new Reconcile($orders, $settlements, $tolerance, $paid))->run();
        $report = new Report($result);

        $format = $options['format'] ?? 'text';
        echo match ($format) {
            'json' => $report->toJson(),
            'markdown', 'md' => $report->toMarkdown(),
            default => $report->toText(),
        };

        return $report->exitCode();
    }

    /**
     * @param list<string> $args
     * @return array<string, string|true>
     */
    public static function parse(array $args): array
    {
        $options = [];
        foreach ($args as $arg) {
            if ($arg === '--help' || $arg === '-h') {
                $options['help'] = true;
                continue;
            }
            if ($arg === '--version' || $arg === '-V') {
                $options['version'] = true;
                continue;
            }
            if (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $match)) {
                $options[$match[1]] = $match[2];
                continue;
            }
            if (str_starts_with($arg, '-')) {
                $options['unknown'] = $arg;
            }
        }

        return $options;
    }

    public static function usage(): string
    {
        return <<<TXT
        wc-reconcile {self::VERSION}

        Reconcile a WooCommerce order export against a payment gateway settlement file.

        Usage:
          wc-reconcile --orders=orders.csv --settlements=settlements.csv [options]

        Options:
          --tolerance=<minor units>   Allow this much difference in cents (default 0)
          --paid-statuses=<list>      Order statuses that should have a settlement
                                      (default: processing,completed; on-hold is treated as unpaid)
          --format=text|json|markdown Output format (default text)
          -h, --help                  Show this help
          -V, --version               Show the version

        Exit codes:
          0  balanced
          1  differences found
          2  the run could not happen

        TXT;
    }
}
