<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\DailyUsageAggregate;
use App\Models\Merchant;
use App\Models\UsageEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UsageRecorder
{
    /**
     * @return array{event: UsageEvent, created: bool}
     */
    public function record(
        Merchant $merchant,
        Customer $customer,
        string $idempotencyKey,
        int $quantity,
        CarbonImmutable $occurredAt,
    ): array {
        if ($customer->merchant_id !== $merchant->id) {
            throw new InvalidArgumentException('Customer does not belong to this merchant.');
        }

        $subscription = $customer->subscriptions()
            ->where('status', SubscriptionStatus::Active)
            ->first();

        if ($subscription === null) {
            $existing = UsageEvent::query()
                ->where('merchant_id', $merchant->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return ['event' => $existing, 'created' => false];
            }

            throw new InvalidArgumentException('Customer has no active subscription.');
        }

        $usageDate = $occurredAt->timezone($merchant->timezone)->toDateString();

        try {
            $event = DB::transaction(function () use ($merchant, $customer, $subscription, $idempotencyKey, $quantity, $occurredAt, $usageDate) {
                $event = UsageEvent::query()->create([
                    'merchant_id' => $merchant->id,
                    'customer_id' => $customer->id,
                    'subscription_id' => $subscription->id,
                    'idempotency_key' => $idempotencyKey,
                    'quantity' => $quantity,
                    'occurred_at' => $occurredAt,
                    'usage_date' => $usageDate,
                    'created_at' => now(),
                ]);

                $this->incrementDailyAggregate($merchant->id, $customer->id, $usageDate, $quantity);

                return $event;
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $event = UsageEvent::query()
                ->where('merchant_id', $merchant->id)
                ->where('idempotency_key', $idempotencyKey)
                ->firstOrFail();

            return ['event' => $event, 'created' => false];
        }

        return ['event' => $event, 'created' => true];
    }

    private function incrementDailyAggregate(int $merchantId, int $customerId, string $usageDate, int $quantity): void
    {
        $updated = DailyUsageAggregate::query()
            ->where('customer_id', $customerId)
            ->where('usage_date', $usageDate)
            ->update([
                'units' => DB::raw('units + '.$quantity),
                'event_count' => DB::raw('event_count + 1'),
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            return;
        }

        try {
            DailyUsageAggregate::query()->create([
                'merchant_id' => $merchantId,
                'customer_id' => $customerId,
                'usage_date' => $usageDate,
                'units' => $quantity,
                'event_count' => 1,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            DailyUsageAggregate::query()
                ->where('customer_id', $customerId)
                ->where('usage_date', $usageDate)
                ->update([
                    'units' => DB::raw('units + '.$quantity),
                    'event_count' => DB::raw('event_count + 1'),
                    'updated_at' => now(),
                ]);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $code = (string) $exception->getCode();
        $message = $exception->getMessage();

        return $code === '23000' || str_contains($message, 'UNIQUE constraint failed');
    }
}
