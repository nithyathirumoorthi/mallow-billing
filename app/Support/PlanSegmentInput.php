<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class PlanSegmentInput
{
    public function __construct(
        public readonly string $planName,
        public readonly CarbonImmutable $startsOn,
        public readonly ?CarbonImmutable $endsOn,
        public readonly string $basePrice,
        public readonly string $includedUnits,
        public readonly string $overageRate,
    ) {}
}
