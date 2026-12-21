<?php

namespace App\Models;

use App\Enums\BillingCycle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPlanSegment extends Model
{
    protected $fillable = [
        'subscription_id',
        'plan_id',
        'starts_on',
        'ends_on',
        'plan_name',
        'billing_cycle',
        'base_price',
        'included_usage_units',
        'overage_rate',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'billing_cycle' => BillingCycle::class,
            'base_price' => 'decimal:4',
            'included_usage_units' => 'integer',
            'overage_rate' => 'decimal:6',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
