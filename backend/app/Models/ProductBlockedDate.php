<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBlockedDate extends Model
{
    protected $fillable = ['product_id', 'blocked_start_at', 'blocked_end_at', 'blocked_quantity', 'reason'];

    protected function casts(): array
    {
        return [
            'blocked_start_at' => 'datetime',
            'blocked_end_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
