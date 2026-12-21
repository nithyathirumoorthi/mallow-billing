<?php

namespace App\Jobs;

use App\Services\DailyUsageAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AggregateDailyUsageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $usageDate) {}

    public function handle(DailyUsageAggregator $aggregator): void
    {
        $date = CarbonImmutable::parse($this->usageDate)->startOfDay();
        $chunkSize = (int) config('billing.aggregation_chunk_size');
        $afterId = 0;

        do {
            $customerIds = $aggregator->customerIdsForDate($date, $afterId, $chunkSize);

            if ($customerIds === []) {
                break;
            }

            AggregateCustomerDailyUsageJob::dispatch($this->usageDate, $customerIds);
            $afterId = $customerIds[array_key_last($customerIds)];
        } while (count($customerIds) === $chunkSize);
    }
}
