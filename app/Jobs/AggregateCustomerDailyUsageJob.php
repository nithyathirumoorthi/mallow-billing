<?php

namespace App\Jobs;

use App\Services\DailyUsageAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AggregateCustomerDailyUsageJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>  $customerIds
     */
    public function __construct(
        public readonly string $usageDate,
        public readonly array $customerIds,
    ) {}

    public function handle(DailyUsageAggregator $aggregator): void
    {
        $aggregator->reconcileCustomers(
            CarbonImmutable::parse($this->usageDate)->startOfDay(),
            $this->customerIds,
        );
    }
}
