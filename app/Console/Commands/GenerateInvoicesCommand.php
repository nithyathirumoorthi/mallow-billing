<?php

namespace App\Console\Commands;

use App\Jobs\GenerateCycleInvoicesJob;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GenerateInvoicesCommand extends Command
{
    protected $signature = 'billing:generate-invoices
                            {date? : Any date inside the cycle to invoice. Defaults to last month.}
                            {--cycle=monthly : monthly or yearly}';

    protected $description = 'Queue chunked invoice generation for a completed billing cycle';

    public function handle(): int
    {
        $date = $this->argument('date')
            ? CarbonImmutable::parse($this->argument('date'))->toDateString()
            : CarbonImmutable::now()->startOfMonth()->subDay()->toDateString();

        $cycle = (string) $this->option('cycle');

        GenerateCycleInvoicesJob::dispatch($date, $cycle);
        $this->info("Queued {$cycle} invoice generation for cycle containing {$date}.");

        return self::SUCCESS;
    }
}
