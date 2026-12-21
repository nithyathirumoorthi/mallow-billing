<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUsageRequest;
use App\Models\Customer;
use App\Models\Merchant;
use App\Services\UsageRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class UsageController extends Controller
{
    public function store(StoreUsageRequest $request, UsageRecorder $recorder): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');
        $customer = Customer::query()->findOrFail($request->integer('customer_id'));

        try {
            $result = $recorder->record(
                merchant: $merchant,
                customer: $customer,
                idempotencyKey: $request->string('idempotency_key')->toString(),
                quantity: $request->integer('quantity', 1),
                occurredAt: CarbonImmutable::parse($request->input('occurred_at', now()->toIso8601String())),
            );
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $event = $result['event'];

        return response()->json([
            'id' => $event->id,
            'customer_id' => $event->customer_id,
            'quantity' => $event->quantity,
            'occurred_at' => $event->occurred_at?->toIso8601String(),
            'usage_date' => $event->usage_date?->toDateString(),
            'idempotency_key' => $event->idempotency_key,
            'duplicate' => ! $result['created'],
        ], $result['created'] ? 201 : 200);
    }
}
