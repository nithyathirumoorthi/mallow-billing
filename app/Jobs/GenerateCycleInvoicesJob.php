<?php

namespace App\Jobs;

use App\Enums\BillingCycle;
use App\Services\BillingCycleResolver;
use App\Services\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateCycleInvoicesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $cycleAnchorDate,
        public readonly string $billingCycle = 'monthly',
    ) {}

    public function handle(BillingCycleResolver $cycles, InvoiceGenerator $invoices): void
    {
        $cycle = $cycles->fullCycleContaining(
            CarbonImmutable::parse($this->cycleAnchorDate),
            BillingCycle::from($this->billingCycle),
        );

        $chunkSize = (int) config('billing.invoice_chunk_size');
        $afterId = 0;

        do {
            $subscriptionIds = $invoices->subscriptionIdsForCycle($cycle, $afterId, $chunkSize);

            if ($subscriptionIds === []) {
                break;
            }

            GenerateSubscriptionInvoiceJob::dispatch(
                $cycle->start->toDateString(),
                $this->billingCycle,
                $subscriptionIds,
            );

            $afterId = $subscriptionIds[array_key_last($subscriptionIds)];
        } while (count($subscriptionIds) === $chunkSize);
    }
}
