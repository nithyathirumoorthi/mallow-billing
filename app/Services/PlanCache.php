<?php

namespace App\Services;

use App\Models\Plan;
use Illuminate\Support\Facades\Cache;

class PlanCache
{
    public function get(int $planId): ?Plan
    {
        $ttl = (int) config('billing.plan_cache_ttl_seconds');

        return Cache::remember($this->key($planId), $ttl, function () use ($planId) {
            return Plan::query()->find($planId);
        });
    }

    public function forget(int $planId): void
    {
        Cache::forget($this->key($planId));
    }

    public function forgetMerchantDashboard(int $merchantId): void
    {
        Cache::forget($this->dashboardKey($merchantId));
    }

    public function dashboardKey(int $merchantId): string
    {
        return "merchant:{$merchantId}:dashboard";
    }

    private function key(int $planId): string
    {
        return "plan:{$planId}";
    }
}
