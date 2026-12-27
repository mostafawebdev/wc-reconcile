<?php

declare(strict_types=1);

namespace WcReconcile;

final class Settlement
{
    public function __construct(
        public readonly string $reference,
        public readonly string $transaction,
        public readonly int $gross,
        public readonly int $fee,
        public readonly int $net,
        public readonly string $currency,
        public readonly string $type,
        public readonly int $line,
    ) {
    }

    public function isRefund(): bool
    {
        return str_contains(strtolower($this->type), 'refund') || $this->gross < 0;
    }
}
