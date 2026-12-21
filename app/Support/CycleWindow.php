<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class CycleWindow
{
    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public function inclusiveDays(): int
    {
        return $this->start->diffInDays($this->end) + 1;
    }

    public function contains(CarbonImmutable $date): bool
    {
        return $date->betweenIncluded($this->start, $this->end);
    }
}
