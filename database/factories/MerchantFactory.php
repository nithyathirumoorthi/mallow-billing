<?php

namespace Database\Factories;

use App\Models\Merchant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Merchant>
 */
class MerchantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'api_token_hash' => Merchant::hashToken(fake()->unique()->sha256()),
            'timezone' => 'UTC',
        ];
    }

    public function withToken(string $token): static
    {
        return $this->state(fn () => [
            'api_token_hash' => Merchant::hashToken($token),
        ]);
    }
}
