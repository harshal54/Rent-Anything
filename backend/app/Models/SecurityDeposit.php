<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityDeposit extends Model
{
    protected $fillable = [
        'booking_id',
        'payment_id',
        'held_amount',
        'deducted_amount',
        'refunded_amount',
        'status',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'held_amount' => 'decimal:2',
            'deducted_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
