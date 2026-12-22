<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'booking_reference',
        'product_id',
        'buyer_id',
        'owner_id',
        'quantity',
        'start_at',
        'end_at',
        'actual_return_at',
        'billing_unit',
        'billed_units',
        'unit_price_snapshot',
        'rental_amount',
        'security_deposit_amount',
        'commission_rate_snapshot',
        'commission_amount',
        'owner_earning_amount',
        'late_fee_rate_snapshot',
        'late_fee_total',
        'damage_charge_total',
        'total_payable',
        'status',
        'cancellation_reason',
        'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'actual_return_at' => 'datetime',
            'unit_price_snapshot' => 'decimal:2',
            'rental_amount' => 'decimal:2',
            'security_deposit_amount' => 'decimal:2',
            'commission_rate_snapshot' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'owner_earning_amount' => 'decimal:2',
            'late_fee_rate_snapshot' => 'decimal:2',
            'late_fee_total' => 'decimal:2',
            'damage_charge_total' => 'decimal:2',
            'total_payable' => 'decimal:2',
            'status' => BookingStatus::class,
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('created_at');
    }

    public function rentalReturn(): HasOne
    {
        return $this->hasOne(RentalReturn::class);
    }

    public function lateReturnCharges(): HasMany
    {
        return $this->hasMany(LateReturnCharge::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function securityDeposit(): HasOne
    {
        return $this->hasOne(SecurityDeposit::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }
}
