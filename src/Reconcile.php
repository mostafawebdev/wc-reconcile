<?php

declare(strict_types=1);

namespace WcReconcile;

/**
 * Matches settlements to orders and sorts every row into a category a person can act
 * on. Nothing here decides what is "close enough" on its own: the tolerance is the
 * caller's, in minor units.
 */
final class Reconcile
{
    public const CATEGORIES = [
        'missing-settlement',
        'missing-order',
        'amount-mismatch',
        'currency-mismatch',
        'duplicate-settlement',
        'refund-exceeds-total',
    ];

    /** @param list<Order> $orders @param list<Settlement> $settlements */
    public function __construct(
        private readonly array $orders,
        private readonly array $settlements,
        private readonly int $tolerance = 0,
        private readonly array $paidStatuses = ['processing', 'completed'],
    ) {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        $byNumber = [];
        foreach ($this->orders as $order) {
            $byNumber[$order->number] = $order;
        }

        $matched = [];
        $problems = [];
        $seenReferences = [];

        foreach ($this->settlements as $settlement) {
            $order = $byNumber[$settlement->reference] ?? null;
            if ($order === null) {
                $problems['missing-order'][] = [
                    'reference' => $settlement->reference,
                    'transaction' => $settlement->transaction,
                    'amount' => Money::format($settlement->net),
                    'line' => $settlement->line,
                ];
                continue;
            }
            if (isset($seenReferences[$settlement->reference])) {
                $problems['duplicate-settlement'][] = [
                    'reference' => $settlement->reference,
                    'transaction' => $settlement->transaction,
                    'amount' => Money::format($settlement->net),
                    'line' => $settlement->line,
                ];
                continue;
            }
            $seenReferences[$settlement->reference] = true;

            if ($settlement->currency !== $order->currency) {
                $problems['currency-mismatch'][] = [
                    'reference' => $order->number,
                    'order' => $order->currency,
                    'settlement' => $settlement->currency,
                ];
                continue;
            }

            if ($settlement->isRefund()) {
                if (abs($settlement->gross) > $order->total) {
                    $problems['refund-exceeds-total'][] = [
                        'reference' => $order->number,
                        'refund' => Money::format(abs($settlement->gross)),
                        'order' => Money::format($order->total),
                    ];
                    continue;
                }
                $matched[$order->number] = ['order' => $order, 'settlement' => $settlement, 'refund' => true];
                continue;
            }

            $difference = $settlement->gross - $order->total;
            if (abs($difference) > $this->tolerance) {
                $problems['amount-mismatch'][] = [
                    'reference' => $order->number,
                    'order' => Money::format($order->total),
                    'settlement' => Money::format($settlement->gross),
                    'difference' => Money::format($difference),
                    'currency' => $order->currency,
                ];
                continue;
            }

            $matched[$order->number] = ['order' => $order, 'settlement' => $settlement, 'refund' => false];
        }

        $ignored = [];
        foreach ($this->orders as $order) {
            if (isset($matched[$order->number]) || $this->hasProblemFor($problems, $order->number)) {
                continue;
            }
            if (!$order->isPaid($this->paidStatuses)) {
                $ignored[] = ['reference' => $order->number, 'status' => $order->status];
                continue;
            }
            $problems['missing-settlement'][] = [
                'reference' => $order->number,
                'total' => Money::format($order->total),
                'currency' => $order->currency,
                'status' => $order->status,
                'date' => $order->date,
                'customer' => $order->customer,
            ];
        }

        return [
            'matched' => $matched,
            'problems' => $problems,
            'ignored' => $ignored,
            'counts' => $this->counts($matched, $problems, $ignored),
        ];
    }

    /** @param array<string, list<array<string, mixed>>> $problems */
    private function hasProblemFor(array $problems, string $number): bool
    {
        foreach ($problems as $rows) {
            foreach ($rows as $row) {
                if (($row['reference'] ?? '') === $number) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $matched
     * @param array<string, list<array<string, mixed>>> $problems
     * @param list<array<string, string>> $ignored
     * @return array<string, int>
     */
    private function counts(array $matched, array $problems, array $ignored): array
    {
        $counts = [
            'orders' => count($this->orders),
            'settlements' => count($this->settlements),
            'matched' => count($matched),
            'ignored' => count($ignored),
        ];
        foreach (self::CATEGORIES as $category) {
            $counts[$category] = count($problems[$category] ?? []);
        }
        $counts['differences'] = array_sum(array_map(
            static fn (string $category): int => count($problems[$category] ?? []),
            self::CATEGORIES,
        ));

        return $counts;
    }
}
