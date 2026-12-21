<?php

namespace App\Services;

use App\Models\DailyUsageAggregate;
use App\Models\UsageEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DailyUsageAggregator
{
    /**
     * @return list<int>
     */
    public function customerIdsForDate(CarbonImmutable $date, int $afterCustomerId, int $limit): array
    {
        return UsageEvent::query()
            ->where('usage_date', $date->toDateString())
            ->where('customer_id', '>', $afterCustomerId)
            ->select('customer_id')
            ->distinct()
            ->orderBy('customer_id')
            ->limit($limit)
            ->pluck('customer_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Recompute daily aggregates from usage events. Events remain the source of truth.
     *
     * @param  list<int>  $customerIds
     */
    public function reconcileCustomers(CarbonImmutable $date, array $customerIds): int
    {
        if ($customerIds === []) {
            return 0;
        }

        $rows = UsageEvent::query()
            ->where('usage_date', $date->toDateString())
            ->whereIn('customer_id', $customerIds)
            ->selectRaw('merchant_id, customer_id, SUM(quantity) as units, COUNT(*) as event_count')
            ->groupBy('merchant_id', 'customer_id')
            ->get();

        $now = now();
        $payload = $rows->map(fn ($row) => [
            'merchant_id' => $row->merchant_id,
            'customer_id' => $row->customer_id,
            'usage_date' => $date->toDateString(),
            'units' => (int) $row->units,
            'event_count' => (int) $row->event_count,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        if ($payload !== []) {
            DailyUsageAggregate::query()->upsert(
                $payload,
                ['customer_id', 'usage_date'],
                ['units', 'event_count', 'merchant_id', 'updated_at'],
            );
        }

        $this->zeroMissingCustomers($date, $customerIds, $rows);

        return count($payload);
    }

    public function usageForCustomerBetween(int $customerId, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (int) DailyUsageAggregate::query()
            ->where('customer_id', $customerId)
            ->whereBetween('usage_date', [$start->toDateString(), $end->toDateString()])
            ->sum('units');
    }

    /**
     * @param  list<int>  $customerIds
     * @param  Collection<int, object>  $rows
     */
    private function zeroMissingCustomers(CarbonImmutable $date, array $customerIds, Collection $rows): void
    {
        $present = $rows->pluck('customer_id')->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff($customerIds, $present));

        if ($missing === []) {
            return;
        }

        DailyUsageAggregate::query()
            ->where('usage_date', $date->toDateString())
            ->whereIn('customer_id', $missing)
            ->update([
                'units' => 0,
                'event_count' => 0,
                'updated_at' => now(),
            ]);
    }
}
