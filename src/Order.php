<?php

declare(strict_types=1);

namespace WcReconcile;

final class Order
{
    public function __construct(
        public readonly string $number,
        public readonly int $total,
        public readonly string $currency,
        public readonly string $status,
        public readonly string $date,
        public readonly string $customer,
    ) {
    }

    public function isPaid(array $paidStatuses): bool
    {
        return in_array(strtolower($this->status), $paidStatuses, true);
    }
}
