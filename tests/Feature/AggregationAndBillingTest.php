<?php

namespace Tests\Feature;

use App\Jobs\AggregateDailyUsageJob;
use App\Jobs\GenerateCycleInvoicesJob;
use App\Models\Customer;
use App\Models\DailyUsageAggregate;
use App\Models\Invoice;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\UsageEvent;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AggregationAndBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_aggregation_reconciles_event_totals(): void
    {
        [$merchant, $customer, $subscription] = $this->subscribedCustomer();

        UsageEvent::query()->create([
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'idempotency_key' => 'a',
            'quantity' => 10,
            'occurred_at' => '2026-01-05 10:00:00',
            'usage_date' => '2026-01-05',
            'created_at' => now(),
        ]);
        UsageEvent::query()->create([
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'idempotency_key' => 'b',
            'quantity' => 15,
            'occurred_at' => '2026-01-05 11:00:00',
            'usage_date' => '2026-01-05',
            'created_at' => now(),
        ]);

        DailyUsageAggregate::query()->create([
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'usage_date' => '2026-01-05',
            'units' => 999,
            'event_count' => 99,
        ]);

        AggregateDailyUsageJob::dispatchSync('2026-01-05');

        $aggregate = DailyUsageAggregate::query()->where('customer_id', $customer->id)->first();
        $this->assertSame(25, $aggregate->units);
        $this->assertSame(2, $aggregate->event_count);
    }

    public function test_invoice_generation_applies_proration_and_overage(): void
    {
        [$merchant, $customer] = $this->subscribedCustomer(startedOn: '2026-01-16');

        DailyUsageAggregate::query()->create([
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'usage_date' => '2026-01-20',
            'units' => 1700,
            'event_count' => 10,
        ]);

        GenerateCycleInvoicesJob::dispatchSync('2026-01-01', 'monthly');

        $invoice = Invoice::query()->first();
        $this->assertNotNull($invoice);
        $this->assertSame('2026-01-16', $invoice->period_start->toDateString());
        $this->assertSame('16.0000', $invoice->base_amount);
        $this->assertSame('1600.0000', $invoice->included_units);
        $this->assertSame('100.0000', $invoice->overage_units);
        $this->assertSame('1.0000', $invoice->overage_amount);
        $this->assertSame('17.0000', $invoice->total_amount);
    }

    public function test_invoice_generation_is_idempotent_for_the_same_cycle(): void
    {
        $this->subscribedCustomer();

        GenerateCycleInvoicesJob::dispatchSync('2026-01-01', 'monthly');
        GenerateCycleInvoicesJob::dispatchSync('2026-01-01', 'monthly');

        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_plan_change_is_reflected_on_the_cycle_invoice(): void
    {
        $merchant = Merchant::factory()->create();
        $starter = Plan::factory()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Starter',
            'base_price' => '31.0000',
            'included_usage_units' => 3100,
            'overage_rate' => '0.010000',
        ]);
        $growth = Plan::factory()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Growth',
            'base_price' => '62.0000',
            'included_usage_units' => 6200,
            'overage_rate' => '0.020000',
        ]);
        $customer = Customer::factory()->create(['merchant_id' => $merchant->id]);
        $service = app(SubscriptionService::class);
        $subscription = $service->subscribe($customer, $starter, CarbonImmutable::parse('2026-01-16'));
        $service->changePlan($subscription, $growth, CarbonImmutable::parse('2026-01-20'));

        DailyUsageAggregate::query()->create([
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'usage_date' => '2026-01-22',
            'units' => 3000,
            'event_count' => 3,
        ]);

        GenerateCycleInvoicesJob::dispatchSync('2026-01-01', 'monthly');

        $invoice = Invoice::query()->first();
        $this->assertSame('28.0000', $invoice->base_amount);
        $this->assertSame('2800.0000', $invoice->included_units);
        $this->assertSame('4.0000', $invoice->overage_amount);
        $this->assertSame('32.0000', $invoice->total_amount);
        $this->assertCount(3, $invoice->lineItems);
    }

    /**
     * @return array{0: Merchant, 1: Customer, 2: \App\Models\Subscription}
     */
    private function subscribedCustomer(string $startedOn = '2026-01-01'): array
    {
        $merchant = Merchant::factory()->create();
        $plan = Plan::factory()->create([
            'merchant_id' => $merchant->id,
            'base_price' => '31.0000',
            'included_usage_units' => 3100,
            'overage_rate' => '0.010000',
        ]);
        $customer = Customer::factory()->create(['merchant_id' => $merchant->id]);
        $subscription = app(SubscriptionService::class)->subscribe(
            $customer,
            $plan,
            CarbonImmutable::parse($startedOn),
        );

        return [$merchant, $customer, $subscription];
    }
}
