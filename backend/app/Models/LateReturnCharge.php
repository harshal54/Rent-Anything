<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LateReturnCharge extends Model
{
    protected $fillable = [
        'booking_id',
        'scheduled_return_at',
        'calculated_at',
        'overdue_hours',
        'billable_late_days',
        'rate_per_day',
        'calculated_amount',
        'commission_rate',
        'commission_amount',
        'owner_amount',
        'status',
        'payment_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_return_at' => 'datetime',
            'calculated_at' => 'datetime',
            'rate_per_day' => 'decimal:2',
            'calculated_amount' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'owner_amount' => 'decimal:2',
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
