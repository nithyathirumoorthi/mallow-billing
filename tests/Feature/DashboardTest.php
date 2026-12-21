<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DailyUsageAggregate;
use App\Models\Merchant;
use App\Models\Plan;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_top_customers_projected_overage_and_churn_risk(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-10 12:00:00', 'UTC'));

        $merchant = Merchant::factory()->withToken('merchant-token')->create(['timezone' => 'UTC']);
        $plan = Plan::factory()->create([
            'merchant_id' => $merchant->id,
            'base_price' => '31.0000',
            'included_usage_units' => 100,
            'overage_rate' => '1.000000',
        ]);

        $heavy = $this->customerWithUsage($merchant, $plan, 'Heavy', 80, 80);
        $this->customerWithUsage($merchant, $plan, 'Steady', 20, 20);
        $dropped = $this->customerWithUsage($merchant, $plan, 'Dropped', 10, 40);

        $response = $this->withToken('merchant-token')->getJson('/merchants/'.$merchant->id.'/dashboard');

        $response->assertOk()
            ->assertJsonPath('top_customers_by_usage.0.customer_id', $heavy->id)
            ->assertJsonPath('top_customers_by_usage.0.usage_units', 800)
            ->assertJsonPath('active_plan.name', $plan->name)
            ->assertJsonStructure([
                'current_cycle_usage' => ['used_units', 'included_units'],
                'daily_usage_trend',
                'system_status',
            ]);

        $overage = collect($response->json('projected_overage_revenue.customers'))
            ->firstWhere('customer_id', $heavy->id);
        $this->assertNotNull($overage);
        $this->assertGreaterThan(0, (float) $response->json('projected_overage_revenue.amount'));

        $riskIds = collect($response->json('churn_risk_customers'))->pluck('customer_id');
        $this->assertTrue($riskIds->contains($dropped->id));
        $this->assertFalse($riskIds->contains($heavy->id));

        CarbonImmutable::setTestNow();
    }

    public function test_dashboard_html_renders_the_three_panels(): void
    {
        $merchant = Merchant::factory()->withToken('merchant-token')->create();

        $this->get('/merchants/'.$merchant->id.'/dashboard?token=merchant-token')
            ->assertOk()
            ->assertSee('Current cycle usage')
            ->assertSee('Projected overage revenue')
            ->assertSee('Active plan')
            ->assertSee('Top 5 customers by usage this cycle')
            ->assertSee('Churn risk')
            ->assertSee('Daily usage trend')
            ->assertSee('System status');
    }

    public function test_dashboard_requires_the_merchant_token(): void
    {
        $merchant = Merchant::factory()->withToken('merchant-token')->create();

        $this->getJson('/merchants/'.$merchant->id.'/dashboard')->assertUnauthorized();
    }

    private function customerWithUsage(
        Merchant $merchant,
        Plan $plan,
        string $name,
        int $currentDaily,
        int $previousDaily,
    ): Customer {
        $customer = Customer::factory()->create([
            'merchant_id' => $merchant->id,
            'name' => $name,
        ]);

        app(SubscriptionService::class)->subscribe($customer, $plan, CarbonImmutable::parse('2026-02-01'));

        for ($day = 1; $day <= 10; $day++) {
            DailyUsageAggregate::query()->create([
                'merchant_id' => $merchant->id,
                'customer_id' => $customer->id,
                'usage_date' => sprintf('2026-03-%02d', $day),
                'units' => $currentDaily,
                'event_count' => 1,
            ]);
            DailyUsageAggregate::query()->create([
                'merchant_id' => $merchant->id,
                'customer_id' => $customer->id,
                'usage_date' => sprintf('2026-02-%02d', $day),
                'units' => $previousDaily,
                'event_count' => 1,
            ]);
        }

        return $customer;
    }
}
