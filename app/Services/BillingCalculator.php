<?php

namespace App\Services;

use App\Support\BillingResult;
use App\Support\CycleWindow;
use App\Support\PlanSegmentInput;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class BillingCalculator
{
    public function __construct(private readonly BillingCycleResolver $cycles) {}

    /**
     * @param  list<PlanSegmentInput>  $segments
     */
    public function calculate(
        CycleWindow $cycle,
        CarbonImmutable $billableStart,
        CarbonImmutable $billableEnd,
        array $segments,
        int $usageUnits,
    ): BillingResult {
        if ($segments === []) {
            throw new InvalidArgumentException('At least one plan segment is required to bill a cycle.');
        }

        if ($billableEnd->lt($billableStart)) {
            throw new InvalidArgumentException('Billable end cannot be before billable start.');
        }

        $cycleDays = BigDecimal::of($cycle->inclusiveDays());
        $baseAmount = BigDecimal::zero();
        $includedUnits = BigDecimal::zero();
        $lines = [];
        $overageRate = BigDecimal::zero();

        foreach ($segments as $segment) {
            $segmentStart = $segment->startsOn->greaterThan($billableStart) ? $segment->startsOn : $billableStart;
            $segmentEnd = $segment->endsOn ?? $billableEnd;
            if ($segmentEnd->greaterThan($billableEnd)) {
                $segmentEnd = $billableEnd;
            }

            $days = $this->cycles->inclusiveDays($segmentStart, $segmentEnd);
            if ($days === 0) {
                continue;
            }

            $factor = BigDecimal::of($days)->dividedBy($cycleDays, 12, RoundingMode::HalfUp);
            $segmentBase = BigDecimal::of($segment->basePrice)->multipliedBy($factor);
            $segmentIncluded = BigDecimal::of($segment->includedUnits)->multipliedBy($factor);

            $baseAmount = $baseAmount->plus($segmentBase);
            $includedUnits = $includedUnits->plus($segmentIncluded);
            $overageRate = BigDecimal::of($segment->overageRate);

            $lines[] = [
                'type' => 'base',
                'description' => sprintf(
                    '%s base (%d/%d days)',
                    $segment->planName,
                    $days,
                    $cycle->inclusiveDays(),
                ),
                'quantity' => (string) $days,
                'unit_amount' => BigDecimal::of($segment->basePrice)
                    ->dividedBy($cycleDays, 6, RoundingMode::HalfUp)
                    ->__toString(),
                'amount' => $this->money($segmentBase),
                'meta' => [
                    'plan_name' => $segment->planName,
                    'starts_on' => $segmentStart->toDateString(),
                    'ends_on' => $segmentEnd->toDateString(),
                    'included_units' => $this->units($segmentIncluded),
                    'base_price' => $segment->basePrice,
                ],
            ];
        }

        $includedRounded = $this->unitsDecimal($includedUnits);
        $overageUnits = BigDecimal::of($usageUnits)->minus($includedRounded);
        if ($overageUnits->isNegative()) {
            $overageUnits = BigDecimal::zero();
        }

        $overageAmount = $overageUnits->multipliedBy($overageRate);

        if ($overageUnits->isGreaterThan(0)) {
            $lines[] = [
                'type' => 'overage',
                'description' => sprintf('Overage usage (%s units)', $this->units($overageUnits)),
                'quantity' => $this->units($overageUnits),
                'unit_amount' => $overageRate->__toString(),
                'amount' => $this->money($overageAmount),
                'meta' => [
                    'usage_units' => $usageUnits,
                    'included_units' => $this->units($includedRounded),
                    'overage_rate' => $overageRate->__toString(),
                ],
            ];
        }

        $baseRounded = $this->moneyDecimal($baseAmount);
        $overageRounded = $this->moneyDecimal($overageAmount);

        return new BillingResult(
            baseAmount: $this->money($baseRounded),
            overageAmount: $this->money($overageRounded),
            totalAmount: $this->money($baseRounded->plus($overageRounded)),
            usageUnits: $usageUnits,
            includedUnits: $this->units($includedRounded),
            overageUnits: $this->units($overageUnits),
            lines: $lines,
        );
    }

    private function money(BigDecimal $amount): string
    {
        return $this->moneyDecimal($amount)->__toString();
    }

    private function moneyDecimal(BigDecimal $amount): BigDecimal
    {
        return $amount->toScale(4, RoundingMode::HalfUp);
    }

    private function units(BigDecimal $amount): string
    {
        return $this->unitsDecimal($amount)->__toString();
    }

    private function unitsDecimal(BigDecimal $amount): BigDecimal
    {
        return $amount->toScale(4, RoundingMode::HalfUp);
    }
}
