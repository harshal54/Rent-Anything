<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'owner_id',
        'category_id',
        'subcategory_id',
        'title',
        'slug',
        'description',
        'specifications_json',
        'price_per_day',
        'price_per_hour',
        'security_deposit',
        'late_fee_per_day',
        'quantity',
        'min_rental_hours',
        'max_rental_days',
        'location_address',
        'city',
        'state',
        'latitude',
        'longitude',
        'pickup_instructions',
        'return_instructions',
        'status',
        'rejection_reason',
        'avg_rating',
        'total_reviews',
    ];

    protected function casts(): array
    {
        return [
            'specifications_json' => 'array',
            'price_per_day' => 'decimal:2',
            'price_per_hour' => 'decimal:2',
            'security_deposit' => 'decimal:2',
            'late_fee_per_day' => 'decimal:2',
            'avg_rating' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'status' => ProductStatus::class,
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(ProductAvailability::class);
    }

    public function blockedDates(): HasMany
    {
        return $this->hasMany(ProductBlockedDate::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
