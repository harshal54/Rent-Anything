<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalReturn extends Model
{
    protected $fillable = [
        'booking_id',
        'handover_confirmed_at',
        'handover_by',
        'return_confirmed_at',
        'return_confirmed_by',
        'condition_status',
        'damage_notes',
        'damage_photos_json',
        'additional_damage_charge',
    ];

    protected function casts(): array
    {
        return [
            'handover_confirmed_at' => 'datetime',
            'return_confirmed_at' => 'datetime',
            'damage_photos_json' => 'array',
            'additional_damage_charge' => 'decimal:2',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
