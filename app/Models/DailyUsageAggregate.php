<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyUsageAggregate extends Model
{
    protected $fillable = [
        'merchant_id',
        'customer_id',
        'usage_date',
        'units',
        'event_count',
    ];

    protected function casts(): array
    {
        return [
            'usage_date' => 'date:Y-m-d',
            'units' => 'integer',
            'event_count' => 'integer',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
