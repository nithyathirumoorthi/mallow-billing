<?php

namespace App\Services;

use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Support\CycleWindow;
use App\Support\PlanSegmentInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvoiceGenerator
{
    public function __construct(
        private readonly BillingCycleResolver $cycles,
        private readonly BillingCalculator $calculator,
        private readonly DailyUsageAggregator $aggregator,
        private readonly PlanCache $plans,
    ) {}

    public function generateForSubscription(Subscription $subscription, CycleWindow $cycle): ?Invoice
    {
        $existing = Invoice::query()
            ->where('subscription_id', $subscription->id)
            ->where('cycle_start', $cycle->start->toDateString())
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $subscription->loadMissing(['segments', 'customer']);

        $billableStart = CarbonImmutable::parse($subscription->started_on->toDateString());
        if ($billableStart->lt($cycle->start)) {
            $billableStart = $cycle->start;
        }

        $billableEnd = $cycle->end;
        if ($subscription->cancelled_on !== null) {
            $cancelled = CarbonImmutable::parse($subscription->cancelled_on->toDateString());
            if ($cancelled->lt($billableEnd)) {
                $billableEnd = $cancelled;
            }
        }

        if ($billableEnd->lt($billableStart) || $billableStart->gt($cycle->end) || $subscription->started_on->gt($cycle->end)) {
            return null;
        }

        if ($subscription->status === SubscriptionStatus::Cancelled
            && $subscription->cancelled_on !== null
            && CarbonImmutable::parse($subscription->cancelled_on->toDateString())->lt($cycle->start)
        ) {
            return null;
        }

        $segments = $subscription->segments
            ->map(fn ($segment) => new PlanSegmentInput(
                planName: $segment->plan_name,
                startsOn: CarbonImmutable::parse($segment->starts_on->toDateString()),
                endsOn: $segment->ends_on ? CarbonImmutable::parse($segment->ends_on->toDateString()) : null,
                basePrice: (string) $segment->base_price,
                includedUnits: (string) $segment->included_usage_units,
                overageRate: (string) $segment->overage_rate,
            ))
            ->values()
            ->all();

        $usage = $this->aggregator->usageForCustomerBetween(
            $subscription->customer_id,
            $billableStart,
            $billableEnd,
        );

        $result = $this->calculator->calculate($cycle, $billableStart, $billableEnd, $segments, $usage);

        $invoice = DB::transaction(function () use ($subscription, $cycle, $billableStart, $billableEnd, $result) {
            $invoice = Invoice::query()->create([
                'merchant_id' => $subscription->merchant_id,
                'customer_id' => $subscription->customer_id,
                'subscription_id' => $subscription->id,
                'period_start' => $billableStart->toDateString(),
                'period_end' => $billableEnd->toDateString(),
                'cycle_start' => $cycle->start->toDateString(),
                'cycle_end' => $cycle->end->toDateString(),
                'status' => InvoiceStatus::Issued,
                'currency' => config('billing.currency'),
                'base_amount' => $result->baseAmount,
                'overage_amount' => $result->overageAmount,
                'total_amount' => $result->totalAmount,
                'usage_units' => $result->usageUnits,
                'included_units' => $result->includedUnits,
                'overage_units' => $result->overageUnits,
                'issued_at' => now(),
            ]);

            foreach ($result->lines as $line) {
                $invoice->lineItems()->create([
                    'type' => InvoiceLineType::from($line['type']),
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_amount' => $line['unit_amount'],
                    'amount' => $line['amount'],
                    'meta' => $line['meta'],
                ]);
            }

            return $invoice->load('lineItems');
        });

        $this->plans->forgetMerchantDashboard($subscription->merchant_id);

        return $invoice;
    }

    /**
     * @return list<int>
     */
    public function subscriptionIdsForCycle(CycleWindow $cycle, int $afterId, int $limit): array
    {
        return Subscription::query()
            ->where('id', '>', $afterId)
            ->where('started_on', '<=', $cycle->end->toDateString())
            ->where(function ($query) use ($cycle) {
                $query->whereNull('cancelled_on')
                    ->orWhere('cancelled_on', '>=', $cycle->start->toDateString());
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
