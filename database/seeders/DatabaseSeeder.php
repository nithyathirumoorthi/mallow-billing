<?php

namespace Database\Seeders;

use App\Enums\BillingCycle;
use App\Models\Customer;
use App\Models\DailyUsageAggregate;
use App\Models\Merchant;
use App\Models\Plan;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $token = 'mallow_demo_token_acme';

        $merchant = Merchant::query()->create([
            'name' => 'Acme Metering',
            'api_token_hash' => Merchant::hashToken($token),
            'timezone' => 'UTC',
        ]);

        $starter = Plan::query()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Starter',
            'billing_cycle' => BillingCycle::Monthly,
            'base_price' => '49.0000',
            'included_usage_units' => 10000,
            'overage_rate' => '0.005000',
            'is_active' => true,
        ]);

        $growth = Plan::query()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Growth',
            'billing_cycle' => BillingCycle::Monthly,
            'base_price' => '149.0000',
            'included_usage_units' => 50000,
            'overage_rate' => '0.003000',
            'is_active' => true,
        ]);

        $subscriptions = app(SubscriptionService::class);
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $monthStart = $today->startOfMonth();
        $previousMonthStart = $monthStart->subMonth();

        $profiles = [
            ['Northwind API', 'northwind@example.test', $growth, 4200, 3800],
            ['Globex Mobile', 'globex@example.test', $growth, 3100, 2900],
            ['Initech Batch', 'initech@example.test', $starter, 1800, 900],
            ['Umbrella Labs', 'umbrella@example.test', $starter, 700, 1600],
            ['Soylent Cloud', 'soylent@example.test', $starter, 400, 1200],
            ['Hooli Search', 'hooli@example.test', $starter, 250, 800],
            ['Stark Analytics', 'stark@example.test', $growth, 900, 200],
        ];

        foreach ($profiles as [$name, $email, $plan, $currentDaily, $previousDaily]) {
            $customer = Customer::query()->create([
                'merchant_id' => $merchant->id,
                'name' => $name,
                'email' => $email,
            ]);

            $startedOn = $previousMonthStart->addDays(3);
            $subscriptions->subscribe($customer, $plan, $startedOn);

            for ($day = $previousMonthStart; $day->lte($previousMonthStart->endOfMonth()->startOfDay()); $day = $day->addDay()) {
                DailyUsageAggregate::query()->create([
                    'merchant_id' => $merchant->id,
                    'customer_id' => $customer->id,
                    'usage_date' => $day->toDateString(),
                    'units' => (int) round($previousDaily * (0.82 + (($day->day % 6) * 0.06))),
                    'event_count' => max(1, (int) floor($previousDaily / 10)),
                ]);
            }

            for ($day = $monthStart; $day->lte($today); $day = $day->addDay()) {
                DailyUsageAggregate::query()->create([
                    'merchant_id' => $merchant->id,
                    'customer_id' => $customer->id,
                    'usage_date' => $day->toDateString(),
                    'units' => (int) round($currentDaily * (0.82 + (($day->day % 6) * 0.06))),
                    'event_count' => max(1, (int) floor($currentDaily / 10)),
                ]);
            }
        }

        $this->command?->info("Demo merchant API token: {$token}");
    }
}
