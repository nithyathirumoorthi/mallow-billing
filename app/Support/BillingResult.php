<?php

namespace App\Support;

final class BillingResult
{
    /**
     * @param  list<array{type: string, description: string, quantity: string, unit_amount: string, amount: string, meta: array<string, mixed>}>  $lines
     */
    public function __construct(
        public readonly string $baseAmount,
        public readonly string $overageAmount,
        public readonly string $totalAmount,
        public readonly int $usageUnits,
        public readonly string $includedUnits,
        public readonly string $overageUnits,
        public readonly array $lines,
    ) {}
}
