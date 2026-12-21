<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DailyUsageAggregate;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\UsageEvent;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsageRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_endpoint_records_an_event_and_increments_the_daily_aggregate(): void
    {
        [$merchant, $customer] = $this->subscribedCustomer();

        $response = $this->withToken('merchant-token')
            ->postJson('/usage', [
                'customer_id' => $customer->id,
                'quantity' => 7,
                'idempotency_key' => 'evt-1',
                'occurred_at' => '2026-01-10T12:00:00Z',
            ]);

        $response->assertCreated()
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('quantity', 7);

        $this->assertDatabaseCount('usage_events', 1);
        $this->assertSame(7, (int) DailyUsageAggregate::query()->where('customer_id', $customer->id)->value('units'));
        $this->assertSame($merchant->id, UsageEvent::query()->first()->merchant_id);
    }

    public function test_retried_request_with_the_same_idempotency_key_does_not_double_count(): void
    {
        [, $customer] = $this->subscribedCustomer();

        $payload = [
            'customer_id' => $customer->id,
            'quantity' => 4,
            'idempotency_key' => 'retry-key',
        ];

        $this->withToken('merchant-token')->postJson('/usage', $payload)->assertCreated();
        $this->withToken('merchant-token')->postJson('/usage', $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('usage_events', 1);
        $this->assertSame(4, (int) DailyUsageAggregate::query()->where('customer_id', $customer->id)->value('units'));
    }

    public function test_idempotency_key_header_is_accepted(): void
    {
        [, $customer] = $this->subscribedCustomer();

        $this->withToken('merchant-token')
            ->withHeader('Idempotency-Key', 'header-key')
            ->postJson('/usage', ['customer_id' => $customer->id, 'quantity' => 1])
            ->assertCreated();

        $this->assertDatabaseHas('usage_events', ['idempotency_key' => 'header-key']);
    }

    public function test_usage_endpoint_is_rate_limited(): void
    {
        config(['billing.usage_rate_limit_per_minute' => 2]);
        [, $customer] = $this->subscribedCustomer();

        $this->withToken('merchant-token')->postJson('/usage', [
            'customer_id' => $customer->id,
            'idempotency_key' => 'rl-1',
        ])->assertCreated();

        $this->withToken('merchant-token')->postJson('/usage', [
            'customer_id' => $customer->id,
            'idempotency_key' => 'rl-2',
        ])->assertCreated();

        $this->withToken('merchant-token')->postJson('/usage', [
            'customer_id' => $customer->id,
            'idempotency_key' => 'rl-3',
        ])->assertStatus(429);
    }

    /**
     * @return array{0: Merchant, 1: Customer}
     */
    private function subscribedCustomer(): array
    {
        $merchant = Merchant::factory()->withToken('merchant-token')->create();
        $plan = Plan::factory()->create(['merchant_id' => $merchant->id]);
        $customer = Customer::factory()->create(['merchant_id' => $merchant->id]);

        app(SubscriptionService::class)->subscribe($customer, $plan, CarbonImmutable::parse('2026-01-01'));

        return [$merchant, $customer];
    }
}
