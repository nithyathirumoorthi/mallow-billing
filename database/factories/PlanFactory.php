<?php

namespace Database\Factories;

use App\Enums\BillingCycle;
use App\Models\Merchant;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'merchant_id' => Merchant::factory(),
            'name' => fake()->unique()->words(2, true),
            'billing_cycle' => BillingCycle::Monthly,
            'base_price' => '31.0000',
            'included_usage_units' => 3100,
            'overage_rate' => '0.010000',
            'is_active' => true,
        ];
    }
}
