<?php

namespace App\Http\Controllers\Api;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Plan;
use App\Services\PlanCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function store(Request $request, PlanCache $cache): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'base_price' => ['required', 'numeric', 'min:0'],
            'included_usage_units' => ['required', 'integer', 'min:0'],
            'overage_rate' => ['required', 'numeric', 'min:0'],
        ]);

        $plan = $merchant->plans()->create($data + ['is_active' => true]);
        $cache->forget($plan->id);

        return response()->json($plan, 201);
    }

    public function update(Request $request, Plan $plan, PlanCache $cache): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        if ($plan->merchant_id !== $merchant->id) {
            return response()->json(['message' => 'Plan does not belong to this merchant.'], 404);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'billing_cycle' => ['sometimes', Rule::enum(BillingCycle::class)],
            'base_price' => ['sometimes', 'numeric', 'min:0'],
            'included_usage_units' => ['sometimes', 'integer', 'min:0'],
            'overage_rate' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $plan->update($data);
        $cache->forget($plan->id);

        return response()->json($plan->fresh());
    }
}
