<?php

namespace App\Models;

use App\Enums\InvoiceLineType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLineItem extends Model
{
    protected $fillable = [
        'invoice_id',
        'type',
        'description',
        'quantity',
        'unit_amount',
        'amount',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceLineType::class,
            'quantity' => 'decimal:4',
            'unit_amount' => 'decimal:6',
            'amount' => 'decimal:4',
            'meta' => 'array',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
