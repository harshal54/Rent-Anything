<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OwnerWallet extends Model
{
    protected $fillable = [
        'owner_id',
        'total_earned',
        'total_commission_deducted',
        'pending_balance',
        'available_balance',
        'withdrawn_balance',
    ];

    protected function casts(): array
    {
        return [
            'total_earned' => 'decimal:2',
            'total_commission_deducted' => 'decimal:2',
            'pending_balance' => 'decimal:2',
            'available_balance' => 'decimal:2',
            'withdrawn_balance' => 'decimal:2',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(OwnerWalletTransaction::class, 'wallet_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(OwnerPayout::class, 'wallet_id');
    }
}
