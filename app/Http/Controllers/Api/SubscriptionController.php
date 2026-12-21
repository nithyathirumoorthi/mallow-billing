<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SubscriptionController extends Controller
{
    public function store(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'started_on' => ['sometimes', 'date'],
        ]);

        $customer = Customer::query()->findOrFail($data['customer_id']);
        $plan = Plan::query()->findOrFail($data['plan_id']);

        if ($customer->merchant_id !== $merchant->id || $plan->merchant_id !== $merchant->id) {
            return response()->json(['message' => 'Customer or plan does not belong to this merchant.'], 422);
        }

        try {
            $subscription = $subscriptions->subscribe(
                $customer,
                $plan,
                CarbonImmutable::parse($data['started_on'] ?? now()->toDateString()),
            );
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($subscription, 201);
    }

    public function changePlan(Request $request, Subscription $subscription, SubscriptionService $subscriptions): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        if ($subscription->merchant_id !== $merchant->id) {
            return response()->json(['message' => 'Subscription does not belong to this merchant.'], 404);
        }

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'effective_on' => ['sometimes', 'date'],
        ]);

        $plan = Plan::query()->findOrFail($data['plan_id']);

        try {
            $subscription = $subscriptions->changePlan(
                $subscription,
                $plan,
                CarbonImmutable::parse($data['effective_on'] ?? now()->toDateString()),
            );
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($subscription);
    }
}
