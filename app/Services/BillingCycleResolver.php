<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Support\CycleWindow;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class BillingCycleResolver
{
    public function fullCycleContaining(CarbonInterface $date, BillingCycle $cycle): CycleWindow
    {
        $day = CarbonImmutable::parse($date->toDateString());

        return match ($cycle) {
            BillingCycle::Monthly => new CycleWindow($day->startOfMonth(), $day->endOfMonth()->startOfDay()),
            BillingCycle::Yearly => new CycleWindow($day->startOfYear(), $day->endOfYear()->startOfDay()),
        };
    }

    public function previousCycle(CarbonInterface $date, BillingCycle $cycle): CycleWindow
    {
        $day = CarbonImmutable::parse($date->toDateString());

        $anchor = match ($cycle) {
            BillingCycle::Monthly => $day->startOfMonth()->subDay(),
            BillingCycle::Yearly => $day->startOfYear()->subDay(),
        };

        return $this->fullCycleContaining($anchor, $cycle);
    }

    public function inclusiveDays(CarbonInterface $start, CarbonInterface $end): int
    {
        $from = CarbonImmutable::parse($start->toDateString());
        $to = CarbonImmutable::parse($end->toDateString());

        if ($to->lt($from)) {
            return 0;
        }

        return $from->diffInDays($to) + 1;
    }
}
