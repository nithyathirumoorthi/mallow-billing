<?php

namespace App\Jobs;

use App\Enums\BillingCycle;
use App\Models\Subscription;
use App\Services\BillingCycleResolver;
use App\Services\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateSubscriptionInvoiceJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>  $subscriptionIds
     */
    public function __construct(
        public readonly string $cycleStart,
        public readonly string $billingCycle,
        public readonly array $subscriptionIds,
    ) {}

    public function handle(BillingCycleResolver $cycles, InvoiceGenerator $invoices): void
    {
        $cycle = $cycles->fullCycleContaining(
            CarbonImmutable::parse($this->cycleStart),
            BillingCycle::from($this->billingCycle),
        );

        Subscription::query()
            ->with('segments')
            ->whereIn('id', $this->subscriptionIds)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($invoices, $cycle) {
                $segmentCycle = $subscription->segments->last()?->billing_cycle;
                if ($segmentCycle !== null && $segmentCycle->value !== $this->billingCycle) {
                    return;
                }

                $invoices->generateForSubscription($subscription, $cycle);
            });
    }
}
