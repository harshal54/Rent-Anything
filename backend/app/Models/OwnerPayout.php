<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OwnerPayout extends Model
{
    protected $fillable = [
        'payout_reference',
        'owner_id',
        'wallet_id',
        'amount',
        'bank_snapshot_json',
        'razorpay_payout_id',
        'payout_mode',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'failure_reason',
        'gateway_response_json',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'bank_snapshot_json' => 'array',
            'gateway_response_json' => 'array',
            'reviewed_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(OwnerWallet::class, 'wallet_id');
    }
}
