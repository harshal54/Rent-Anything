<?php

namespace App\Models;

use App\Enums\KycStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OwnerProfile extends Model
{
    protected $fillable = [
        'user_id',
        'business_name',
        'address_line',
        'city',
        'state',
        'country',
        'postal_code',
        'bank_account_name',
        'bank_account_number_enc',
        'bank_ifsc',
        'upi_id',
        'razorpay_contact_id',
        'razorpay_fund_account_id',
        'kyc_status',
        'onboarding_fee_paid',
        'can_list_products',
        'approved_at',
    ];

    protected $hidden = ['bank_account_number_enc'];

    protected function casts(): array
    {
        return [
            'bank_account_number_enc' => 'encrypted',
            'kyc_status' => KycStatus::class,
            'onboarding_fee_paid' => 'boolean',
            'can_list_products' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
