<?php

namespace Tests\Unit;

use App\Services\BillingCalculator;
use App\Services\BillingCycleResolver;
use App\Support\CycleWindow;
use App\Support\PlanSegmentInput;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class BillingCalculatorTest extends TestCase
{
    private BillingCalculator $calculator;

    private CycleWindow $january;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new BillingCalculator(new BillingCycleResolver);
        $this->january = new CycleWindow(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
        );
    }

    public function test_full_cycle_under_allowance_charges_base_only(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
            [$this->segment('Starter', '2026-01-01', null, '31.0000', '3100', '0.010000')],
            2000,
        );

        $this->assertSame('31.0000', $result->baseAmount);
        $this->assertSame('0.0000', $result->overageAmount);
        $this->assertSame('31.0000', $result->totalAmount);
        $this->assertSame('3100.0000', $result->includedUnits);
        $this->assertSame('0.0000', $result->overageUnits);
    }

    public function test_full_cycle_overage_is_billed_per_unit(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
            [$this->segment('Starter', '2026-01-01', null, '31.0000', '3100', '0.010000')],
            3600,
        );

        $this->assertSame('500.0000', $result->overageUnits);
        $this->assertSame('5.0000', $result->overageAmount);
        $this->assertSame('36.0000', $result->totalAmount);
    }

    public function test_usage_exactly_at_allowance_has_zero_overage(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
            [$this->segment('Starter', '2026-01-01', null, '31.0000', '3100', '0.010000')],
            3100,
        );

        $this->assertSame('0.0000', $result->overageUnits);
        $this->assertSame('31.0000', $result->totalAmount);
    }

    public function test_zero_usage_still_charges_prorated_base(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-16'),
            CarbonImmutable::parse('2026-01-31'),
            [$this->segment('Starter', '2026-01-16', null, '31.0000', '3100', '0.010000')],
            0,
        );

        $this->assertSame('16.0000', $result->baseAmount);
        $this->assertSame('1600.0000', $result->includedUnits);
        $this->assertSame('16.0000', $result->totalAmount);
    }

    public function test_mid_cycle_start_prorates_base_and_included_units(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-16'),
            CarbonImmutable::parse('2026-01-31'),
            [$this->segment('Starter', '2026-01-16', null, '31.0000', '3100', '0.010000')],
            1700,
        );

        $this->assertSame('16.0000', $result->baseAmount);
        $this->assertSame('1600.0000', $result->includedUnits);
        $this->assertSame('100.0000', $result->overageUnits);
        $this->assertSame('1.0000', $result->overageAmount);
        $this->assertSame('17.0000', $result->totalAmount);
    }

    public function test_plan_change_prorates_each_segment_and_pools_allowance(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-16'),
            CarbonImmutable::parse('2026-01-31'),
            [
                $this->segment('Starter', '2026-01-16', '2026-01-19', '31.0000', '3100', '0.010000'),
                $this->segment('Growth', '2026-01-20', null, '62.0000', '6200', '0.020000'),
            ],
            3000,
        );

        $this->assertSame('28.0000', $result->baseAmount);
        $this->assertSame('2800.0000', $result->includedUnits);
        $this->assertSame('200.0000', $result->overageUnits);
        $this->assertSame('4.0000', $result->overageAmount);
        $this->assertSame('32.0000', $result->totalAmount);
        $this->assertCount(3, $result->lines);
    }

    public function test_subscription_on_last_day_of_cycle_is_one_day_proration(): void
    {
        $result = $this->calculator->calculate(
            $this->january,
            CarbonImmutable::parse('2026-01-31'),
            CarbonImmutable::parse('2026-01-31'),
            [$this->segment('Starter', '2026-01-31', null, '31.0000', '3100', '0.010000')],
            150,
        );

        $this->assertSame('1.0000', $result->baseAmount);
        $this->assertSame('100.0000', $result->includedUnits);
        $this->assertSame('50.0000', $result->overageUnits);
        $this->assertSame('0.5000', $result->overageAmount);
    }

    private function segment(
        string $name,
        string $start,
        ?string $end,
        string $base,
        string $included,
        string $overage,
    ): PlanSegmentInput {
        return new PlanSegmentInput(
            planName: $name,
            startsOn: CarbonImmutable::parse($start),
            endsOn: $end ? CarbonImmutable::parse($end) : null,
            basePrice: $base,
            includedUnits: $included,
            overageRate: $overage,
        );
    }
}
