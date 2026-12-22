<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuyerProfile extends Model
{
    protected $fillable = [
        'user_id',
        'default_address',
        'city',
        'state',
        'country',
        'postal_code',
        'saved_addresses_json',
    ];

    protected function casts(): array
    {
        return [
            'saved_addresses_json' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
