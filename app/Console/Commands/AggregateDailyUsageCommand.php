<?php

namespace App\Console\Commands;

use App\Jobs\AggregateDailyUsageJob;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class AggregateDailyUsageCommand extends Command
{
    protected $signature = 'billing:aggregate-daily {date? : Usage date (Y-m-d). Defaults to yesterday.}';

    protected $description = 'Queue chunked reconciliation of daily usage aggregates from usage events';

    public function handle(): int
    {
        $date = $this->argument('date')
            ? CarbonImmutable::parse($this->argument('date'))->toDateString()
            : CarbonImmutable::yesterday()->toDateString();

        AggregateDailyUsageJob::dispatch($date);
        $this->info("Queued daily usage aggregation for {$date}.");

        return self::SUCCESS;
    }
}
