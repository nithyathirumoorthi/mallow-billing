<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPlanSegment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionService
{
    public function __construct(private readonly PlanCache $plans) {}

    public function subscribe(Customer $customer, Plan $plan, CarbonImmutable $startedOn): Subscription
    {
        if ($customer->merchant_id !== $plan->merchant_id) {
            throw new InvalidArgumentException('Plan does not belong to the customer merchant.');
        }

        if ($customer->subscriptions()->where('status', SubscriptionStatus::Active)->exists()) {
            throw new InvalidArgumentException('Customer already has an active subscription.');
        }

        return DB::transaction(function () use ($customer, $plan, $startedOn) {
            $subscription = Subscription::query()->create([
                'merchant_id' => $customer->merchant_id,
                'customer_id' => $customer->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'started_on' => $startedOn->toDateString(),
            ]);

            $this->openSegment($subscription, $plan, $startedOn);

            return $subscription->fresh(['segments', 'plan']);
        });
    }

    public function changePlan(Subscription $subscription, Plan $plan, CarbonImmutable $effectiveOn): Subscription
    {
        if ($subscription->status !== SubscriptionStatus::Active) {
            throw new InvalidArgumentException('Only active subscriptions can change plans.');
        }

        if ($subscription->merchant_id !== $plan->merchant_id) {
            throw new InvalidArgumentException('Plan does not belong to the subscription merchant.');
        }

        if ($effectiveOn->lt($subscription->started_on)) {
            throw new InvalidArgumentException('Plan change cannot precede the subscription start date.');
        }

        return DB::transaction(function () use ($subscription, $plan, $effectiveOn) {
            $current = $subscription->segments()->whereNull('ends_on')->lockForUpdate()->first();

            if ($current === null) {
                throw new InvalidArgumentException('Active subscription is missing an open plan segment.');
            }

            if ($current->plan_id === $plan->id) {
                return $subscription->fresh(['segments', 'plan']);
            }

            if ($effectiveOn->lt($current->starts_on)) {
                throw new InvalidArgumentException('Plan change cannot precede the current segment start.');
            }

            if ($effectiveOn->equalTo($current->starts_on)) {
                $current->fill($this->snapshot($plan) + [
                    'plan_id' => $plan->id,
                ])->save();
            } else {
                $current->update([
                    'ends_on' => $effectiveOn->subDay()->toDateString(),
                ]);
                $this->openSegment($subscription, $plan, $effectiveOn);
            }

            $subscription->update(['plan_id' => $plan->id]);
            $this->plans->forgetMerchantDashboard($subscription->merchant_id);

            return $subscription->fresh(['segments', 'plan']);
        });
    }

    private function openSegment(Subscription $subscription, Plan $plan, CarbonImmutable $startsOn): SubscriptionPlanSegment
    {
        return $subscription->segments()->create($this->snapshot($plan) + [
            'plan_id' => $plan->id,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Plan $plan): array
    {
        $cached = $this->plans->get($plan->id) ?? $plan;

        return [
            'plan_name' => $cached->name,
            'billing_cycle' => $cached->billing_cycle,
            'base_price' => $cached->base_price,
            'included_usage_units' => $cached->included_usage_units,
            'overage_rate' => $cached->overage_rate,
        ];
    }
}
