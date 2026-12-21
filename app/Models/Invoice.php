<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'merchant_id',
        'customer_id',
        'subscription_id',
        'period_start',
        'period_end',
        'cycle_start',
        'cycle_end',
        'status',
        'currency',
        'base_amount',
        'overage_amount',
        'total_amount',
        'usage_units',
        'included_units',
        'overage_units',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'cycle_start' => 'date:Y-m-d',
            'cycle_end' => 'date:Y-m-d',
            'status' => InvoiceStatus::class,
            'base_amount' => 'decimal:4',
            'overage_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'usage_units' => 'integer',
            'included_units' => 'decimal:4',
            'overage_units' => 'decimal:4',
            'issued_at' => 'datetime',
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

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(InvoiceLineItem::class);
    }
}
