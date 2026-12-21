<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\DailyUsageAggregate;
use App\Models\Merchant;
use App\Models\Subscription;
use App\Support\PlanSegmentInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        private readonly BillingCycleResolver $cycles,
        private readonly BillingCalculator $calculator,
        private readonly PlanCache $plans,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forMerchant(Merchant $merchant, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now($merchant->timezone)->startOfDay();
        $ttl = (int) config('billing.dashboard_cache_ttl_seconds');

        $key = $this->plans->dashboardKey($merchant->id);
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['as_of'] ?? null) === $asOf->toDateString()) {
            return $cached;
        }

        $payload = $this->build($merchant, $asOf);
        Cache::put($key, $payload, $ttl);

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Merchant $merchant, CarbonImmutable $asOf): array
    {
        $monthStart = $asOf->startOfMonth();
        $monthEnd = $asOf->endOfMonth()->startOfDay();
        $cycle = $this->projectedOverage($merchant, $asOf);

        return [
            'merchant' => [
                'id' => $merchant->id,
                'name' => $merchant->name,
            ],
            'as_of' => $asOf->toDateString(),
            'period' => [
                'month_start' => $monthStart->toDateString(),
                'month_end' => $monthEnd->toDateString(),
            ],
            'current_cycle_usage' => $cycle['current_cycle_usage'],
            'active_plan' => $this->activePlan($merchant->id),
            'top_customers_by_usage' => $this->topCustomers($merchant->id, $monthStart, $asOf, $cycle['allowance_by_customer']),
            'projected_overage_revenue' => [
                'currency' => $cycle['currency'],
                'amount' => $cycle['amount'],
                'customers' => $cycle['customers'],
            ],
            'churn_risk_customers' => $this->churnRisk($merchant->id, $asOf),
            'daily_usage_trend' => $this->dailyUsageTrend($merchant->id, $asOf),
            'system_status' => $this->systemStatus(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topCustomers(int $merchantId, CarbonImmutable $start, CarbonImmutable $end, array $allowanceByCustomer): array
    {
        return DailyUsageAggregate::query()
            ->select([
                'daily_usage_aggregates.customer_id',
                'customers.name',
                'customers.email',
                DB::raw('SUM(daily_usage_aggregates.units) as usage_units'),
            ])
            ->join('customers', 'customers.id', '=', 'daily_usage_aggregates.customer_id')
            ->where('daily_usage_aggregates.merchant_id', $merchantId)
            ->whereBetween('daily_usage_aggregates.usage_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('daily_usage_aggregates.customer_id', 'customers.name', 'customers.email')
            ->orderByDesc('usage_units')
            ->limit(5)
            ->get()
            ->map(function ($row) use ($allowanceByCustomer) {
                $usage = (int) $row->usage_units;
                $allowance = (float) ($allowanceByCustomer[(int) $row->customer_id] ?? 0);

                return [
                    'customer_id' => (int) $row->customer_id,
                    'name' => $row->name,
                    'email' => $row->email,
                    'usage_units' => $usage,
                    'allowance_units' => $allowance,
                    'allowance_percent' => $allowance > 0 ? round(($usage / $allowance) * 100, 1) : null,
                ];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function projectedOverage(Merchant $merchant, CarbonImmutable $asOf): array
    {
        $subscriptions = Subscription::query()
            ->with(['segments', 'customer'])
            ->where('merchant_id', $merchant->id)
            ->where('status', SubscriptionStatus::Active)
            ->get();

        $usageRows = collect();
        if ($subscriptions->isNotEmpty()) {
            $rangeStart = $subscriptions
                ->map(function (Subscription $subscription) use ($asOf) {
                    $cycleType = $subscription->segments->last()?->billing_cycle ?? BillingCycle::Monthly;
                    $cycle = $this->cycles->fullCycleContaining($asOf, $cycleType);
                    $started = CarbonImmutable::parse($subscription->started_on->toDateString());

                    return ($started->greaterThan($cycle->start) ? $started : $cycle->start)->toDateString();
                })
                ->min();

            $usageRows = DailyUsageAggregate::query()
                ->where('merchant_id', $merchant->id)
                ->whereBetween('usage_date', [$rangeStart, $asOf->toDateString()])
                ->get(['customer_id', 'usage_date', 'units'])
                ->groupBy('customer_id');
        }

        $total = '0.0000';
        $breakdown = [];
        $cycleUsed = 0;
        $cycleIncluded = 0.0;
        $allowanceByCustomer = [];

        foreach ($subscriptions as $subscription) {
            $cycleType = $subscription->segments->last()?->billing_cycle ?? BillingCycle::Monthly;
            $cycle = $this->cycles->fullCycleContaining($asOf, $cycleType);

            $billableStart = CarbonImmutable::parse($subscription->started_on->toDateString());
            if ($billableStart->lt($cycle->start)) {
                $billableStart = $cycle->start;
            }

            $elapsedEnd = $asOf->lt($cycle->end) ? $asOf : $cycle->end;
            if ($elapsedEnd->lt($billableStart)) {
                continue;
            }

            $usageToDate = (int) ($usageRows->get($subscription->customer_id) ?? collect())
                ->filter(function ($row) use ($billableStart, $elapsedEnd) {
                    $date = CarbonImmutable::parse($row->usage_date)->toDateString();

                    return $date >= $billableStart->toDateString() && $date <= $elapsedEnd->toDateString();
                })
                ->sum('units');

            $elapsedDays = max(1, $this->cycles->inclusiveDays($billableStart, $elapsedEnd));
            $cycleDaysRemainingWindow = $this->cycles->inclusiveDays($billableStart, $cycle->end);
            $projectedUsage = (int) round($usageToDate / $elapsedDays * $cycleDaysRemainingWindow);

            $segments = $subscription->segments->map(fn ($segment) => new PlanSegmentInput(
                planName: $segment->plan_name,
                startsOn: CarbonImmutable::parse($segment->starts_on->toDateString()),
                endsOn: $segment->ends_on ? CarbonImmutable::parse($segment->ends_on->toDateString()) : null,
                basePrice: (string) $segment->base_price,
                includedUnits: (string) $segment->included_usage_units,
                overageRate: (string) $segment->overage_rate,
            ))->all();

            $projection = $this->calculator->calculate(
                $cycle,
                $billableStart,
                $cycle->end,
                $segments,
                $projectedUsage,
            );

            $total = bcadd($total, $projection->overageAmount, 4);
            $cycleUsed += $usageToDate;
            $cycleIncluded += (float) $projection->includedUnits;
            $allowanceByCustomer[$subscription->customer_id] = (float) $projection->includedUnits;

            if (bccomp($projection->overageAmount, '0', 4) === 1) {
                $breakdown[] = [
                    'customer_id' => $subscription->customer_id,
                    'name' => $subscription->customer->name,
                    'usage_to_date' => $usageToDate,
                    'projected_usage' => $projectedUsage,
                    'included_units' => $projection->includedUnits,
                    'projected_overage_units' => $projection->overageUnits,
                    'projected_overage_amount' => $projection->overageAmount,
                ];
            }
        }

        return [
            'currency' => config('billing.currency'),
            'amount' => $total,
            'customers' => $breakdown,
            'allowance_by_customer' => $allowanceByCustomer,
            'current_cycle_usage' => [
                'used_units' => $cycleUsed,
                'included_units' => round($cycleIncluded, 4),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function activePlan(int $merchantId): ?array
    {
        $row = Subscription::query()
            ->select([
                'plans.id',
                'plans.name',
                'plans.billing_cycle',
                DB::raw('COUNT(*) as subscription_count'),
            ])
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->where('subscriptions.merchant_id', $merchantId)
            ->where('subscriptions.status', SubscriptionStatus::Active)
            ->groupBy('plans.id', 'plans.name', 'plans.billing_cycle')
            ->orderByDesc('subscription_count')
            ->first();

        if ($row === null) {
            return null;
        }

        $planCount = Subscription::query()
            ->where('merchant_id', $merchantId)
            ->where('status', SubscriptionStatus::Active)
            ->distinct()
            ->count('plan_id');

        return [
            'id' => (int) $row->id,
            'name' => $row->name,
            'billing_cycle' => $row->billing_cycle,
            'subscription_count' => (int) $row->subscription_count,
            'other_plan_count' => max(0, $planCount - 1),
        ];
    }

    /**
     * @return list<array{date: string, units: int}>
     */
    private function dailyUsageTrend(int $merchantId, CarbonImmutable $asOf): array
    {
        $start = $asOf->subDays(29);
        $totals = DailyUsageAggregate::query()
            ->where('merchant_id', $merchantId)
            ->whereBetween('usage_date', [$start->toDateString(), $asOf->toDateString()])
            ->selectRaw('usage_date, SUM(units) as units')
            ->groupBy('usage_date')
            ->get()
            ->mapWithKeys(fn ($row) => [
                CarbonImmutable::parse($row->usage_date)->toDateString() => (int) $row->units,
            ]);

        $trend = [];
        for ($day = $start; $day->lte($asOf); $day = $day->addDay()) {
            $key = $day->toDateString();
            $trend[] = [
                'date' => $key,
                'units' => (int) ($totals[$key] ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * @return array<string, mixed>
     */
    private function systemStatus(): array
    {
        return [
            'plan_cache_store' => config('cache.default'),
            'plan_cache_ttl_seconds' => (int) config('billing.plan_cache_ttl_seconds'),
            'aggregation_chunk_size' => (int) config('billing.aggregation_chunk_size'),
            'usage_rate_limit_per_minute' => (int) config('billing.usage_rate_limit_per_minute'),
        ];
    }

    /**
     * Compare month-to-date usage with the same day-range in the previous month.
     *
     * @return list<array<string, mixed>>
     */
    private function churnRisk(int $merchantId, CarbonImmutable $asOf): array
    {
        $currentStart = $asOf->startOfMonth();
        $previousStart = $currentStart->subMonth();
        $day = $asOf->day;
        $previousEndDay = min($day, $previousStart->daysInMonth);
        $previousEnd = $previousStart->day($previousEndDay);

        $current = $this->usageByCustomer($merchantId, $currentStart, $asOf);
        $previous = $this->usageByCustomer($merchantId, $previousStart, $previousEnd);
        $customers = Customer::query()
            ->whereIn('id', array_keys($previous))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $risk = [];

        foreach ($previous as $customerId => $previousUnits) {
            if ($previousUnits <= 0) {
                continue;
            }

            $currentUnits = $current[$customerId] ?? 0;
            if ($currentUnits < ($previousUnits * 0.5)) {
                $customer = $customers->get($customerId);
                $risk[] = [
                    'customer_id' => (int) $customerId,
                    'name' => $customer?->name,
                    'email' => $customer?->email,
                    'previous_period_units' => $previousUnits,
                    'current_period_units' => $currentUnits,
                    'drop_percent' => round((1 - ($currentUnits / $previousUnits)) * 100, 2),
                ];
            }
        }

        usort($risk, fn ($a, $b) => $b['drop_percent'] <=> $a['drop_percent']);

        return $risk;
    }

    /**
     * @return array<int, int>
     */
    private function usageByCustomer(int $merchantId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return DailyUsageAggregate::query()
            ->where('merchant_id', $merchantId)
            ->whereBetween('usage_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('customer_id, SUM(units) as units')
            ->groupBy('customer_id')
            ->pluck('units', 'customer_id')
            ->map(fn ($units) => (int) $units)
            ->all();
    }
}
